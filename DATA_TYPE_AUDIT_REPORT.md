# Data Type Audit Report — DairyPro

**तारीख:** 2026-10-14
**व्याप्ती:** संपूर्ण प्रकल्प — Environment Variables, Config Files, Application Code, Database Schema, API Request/Response, Mobile App (Android), Web Frontend आणि Tests
**आधार:** प्रत्यक्ष PostgreSQL डेटाबेस, लाइव्ह Laravel runtime (tinker/diagnostic scripts), कोड वाचन, २९७ tests ची संपूर्ण धाव

---

## सारांश (Executive Summary)

प्राथमिक तपासणीत निदर्शनास आणलेली समस्या (`OLA_MAPS_TIMEOUT=30` / `OLA_MAPS_CACHE_MINUTES=60` ही **string** म्हणून वागतात) **पडताळून घेतली आहे**. त्याशिवाय संपूर्ण प्रकल्पात १२ स्वतंत्र Data Type समस्या आढळल्या — त्यातील ५ गंभीर (Critical), ५ मध्यम (Medium) आणि २ कमी (Low) प्राधान्याच्या आहेत.

सर्वात गंभीर निष्कर्ष:

1. **`SystemSetting::setTypedValue()`** (line 111) — `'boolean' => $value ? 'true' : 'false'` — PHP मधे `"false"`, `"no"`, `"off"` हे **truthy strings** आहेत. त्यामुळे `bulkUpdate` API द्वारे string `"false"` पाठवल्यास सेटिंग **उलटी होऊन `true`** साठवली जाते (प्रत्यक्ष पडताळणी: input `'false'` → stored `'true'`).
2. **CounterSale/Invoice API Resources** — मॉडेलमध्ये नसलेले attribute (जसे `quantity`, `subtotal`, `sale_number`, `balance_due`, `invoice_date`, `delivered_at`) serialization मधे वापरले आहेत. त्यामुळे API प्रत्युत्तरांमध्ये `0.0`/`null` चुकीची मूल्ये जातात (प्रत्यक्ष पडताळणी: `quantity: 0.0`, `subtotal: 0.0`).
3. **OLA Maps config** — `config/services.php` मधे `timeout`/`cache_minutes` वर `(int)` cast नाही; env var set असल्यास ती **string** राहते. OlaMapService `(int)` cast करून वाचतो त्यामुळे सध्या अपघात टळतो, पण config चा type contract चुकीचा आहे.
4. **`ola_maps_timeout` आणि `ola_maps_base_url`** च्या DB rows **अस्तित्वात नाहीत** (migration मधे seeded नाहीत) — त्यामुळे ही सेटिंग्ज Admin UI द्वारे बदलता येत नाहीत (update API 404 देतो).
5. **Tests ची दरी** — SystemSetting/OlaMaps typed-value behavior किंवा Resources च्या चुकीच्या fields ची कोणतीही test नाही. २९७ tests पास होतात पण यापैकी कोणतीही ही बग पकडत नाही.

---

## पद्धत (Methodology)

| स्तर | काय तपासले | पुरावा |
|---|---|---|
| Environment Variables | `.env.example`, `.env.testing`, `config/*.php` मधील प्रत्येक `env()` वापर | Live runtime: `config('services.ola_maps.timeout')` = `string '30'` |
| Config Files | सर्व १५ config files | Cast तुलना (`session.lifetime` मधे `(int)` आहे, `services.ola_maps` मधे नाही) |
| DB Schema | ५९ migrations + लाइव्ह `information_schema` column dump | Column types vs Model casts तुलना |
| Application Code | ४२ Models, २७ Controllers, २२ Resources, Services | प्रत्यक्ष serialization (resolve) + `setValue` round-trip |
| API Request/Response | Controllers चे validation rules, Resources चे output | Live `DeliveryResource::resolve()` dump |
| Mobile/Web | `DairyProApp` (Kotlin/Gson), `frontend` (TypeScript) | `Delivery.kt` मधे `packageQuantity: Int` vs API `1.0` |
| Tests | ३८ Feature + १ Unit test files | संपूर्ण suite चालवली: **297 passed (1000 assertions)** |

---

## तपशीलवार समस्या (Findings)

---

### 🔴 F-01 — SystemSetting boolean value उलटी साठवली जाते (CRITICAL)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Models/SystemSetting.php:99-113` (`setTypedValue()`), trigger: `app/Http/Controllers/Api/SystemSettingController.php` `bulkUpdate()` (~line 190-260, value type validation नाही) |
| **सध्याची स्थिती** | `'boolean' => $value ? 'true' : 'false',` — PHP मधे non-empty string truthy असते |
| **अपेक्षित स्थिती** | `"false"`, `"no"`, `"off"`, `"0"` या सर्व inputs साठी stored value `'false'` आणि typed value `false` |
| **आढळलेली चूक** | प्रत्यक्ष round-trip पडताळणी (diagnostic script): |
| | input `'false'` → stored `'true'` → typed `true` ❌ |
| | input `'0'` → stored `'false'` → typed `false` ✅ |
| | input `'no'` → stored `'true'` → typed `true` ❌ |
| | input `bool false` → stored `'false'` → typed `false` ✅ |
| **संभाव्य परिणाम** | `bulkUpdate` endpoint (जो value type validate करत नाही) द्वारे admin ने Ola Maps बंद केले तरी `ola_maps_enabled` **उलटी `true`** होऊ शकते → `OlaMapService::isEnabled()` चुकीचा `true` देईल → route optimization API चालू होईल. ही configuration-level race/security समस्या आहे |
| **योग्य उपाय** | `setTypedValue()` मधे boolean normalization: |
| | ```php
| | 'boolean' => $value ? 'true' : 'false',
| | ```
| | → बदला:
| | ```php
| | 'boolean' => $value === 'false' || $value === '0' || $value === 'no' || $value === 'off' || $value === false || $value === 0
| |     ? 'false'
| |     : 'true',
| | ```
| | किंवा सोपे: `filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value` नंतर `? 'true' : 'false'`. तसेच `bulkUpdate()` मधे `SystemSettingController::validateSettingValue()` प्रमाणे प्रत्येक key साठी type-आधारित validation लावा |
| **डेटा/DB परिणाम** | विद्यमान चुकीची साठवलेली rows (जर कोणती उलटी गेली असेल) सुधारण्यासाठी data-fix migration किंवा one-off query; नवीन स्टोअरेज नेहमी `'true'`/`'false'` या canonical strings मधे |
| **परीक्षण पद्धत** | Unit test: `setValue(key, 'false', ..., 'boolean')` नंतर `getValue(key)` === `false`; तसेच `'no'`, `'off'`, `'0'`, `true`, `false` सर्व cases |
| **प्राधान्यक्रम** | **P0 — त्वरित दुरुस्ती** (configuration inversion, बाह्य API चालू होण्याचा धोका) |

---

### 🔴 F-02 — CounterSaleItemResource: चुकीचे field names → quantity/subtotal नेहमी 0.0 (CRITICAL)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Resources/CounterSaleItemResource.php:14-19`; consumer: `app/Http/Controllers/Api/POSController.php:121` (`CounterSaleResource::collection` → items) |
| **सध्याची स्थिती** | ```php
| return [
|     'id' => $this->id,
|     'product_variant' => new ProductVariantResource($this->whenLoaded('productVariant')),
|     'quantity' => (float) $this->quantity,   // मॉडेलमध्ये नाही → null → 0.0
|     'unit_price' => (float) $this->unit_price,
|     'subtotal' => (float) $this->subtotal,   // मॉडेलमध्ये नाही → null → 0.0
| ];
| ``` |
| **अपेक्षित स्थिती** | मॉडेलमधील वास्तविक fields: `package_quantity` (integer), `unit_price`, `total_amount`; frontend `CounterSaleItem` type `quantity`/`total_amount` वापरतो |
| **आढळलेली चूक** | `CounterSaleItem` मॉडेलमध्ये `quantity`/`subtotal` attribute **अस्तित्वातच नाही** (फक्त `package_quantity`/`total_amount`). प्रत्यक्ष resolve: `quantity: 0.0`, `package_quantity` key absent, `subtotal: 0.0`, `total_amount` key absent |
| **संभाव्य परिणाम** | POS listing (`GET /pos/sales`) मधील **प्रत्येक line item ची quantity आणि subtotal 0.0** दाखवली जाईल; `total_amount` field गहाळ असल्याने frontend वर ₹0 दिसेल. Android `ReceiptItem` ला `package_quantity` न मिळाल्यास Gson deserialize failure |
| **योग्य उपाय** | ```php
| return [
|     'id' => $this->id,
|     'product_variant' => new ProductVariantResource($this->whenLoaded('productVariant')),
|     'quantity' => $this->package_quantity,          // int
|     'package_quantity' => $this->package_quantity,  // int
|     'unit_price' => (float) $this->unit_price,
|     'subtotal' => (float) $this->total_amount,      // total_amount → subtotal
|     'total_amount' => (float) $this->total_amount,
| ];
| ``` |
| **डेटा/DB परिणाम** | कोणतेही schema बदल नाही; फक्त response contract दुरुस्त |
| **परीक्षण पद्धत** | Feature test: counter sale तयार करून `GET /api/pos/sales` मधील item `quantity === package_quantity` आणि `subtotal === total_amount` असल्याची तपासणी |
| **प्राधान्यक्रम** | **P0** (POS चा मुख्य data flow चुकीचा) |

---

### 🔴 F-03 — CounterSaleResource: गहाळ/चुकीचे fields (CRITICAL)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Resources/CounterSaleResource.php:13-33` |
| **सध्याची स्थिती** | `sale_number`, `subtotal`, `prepaid_amount_used`, `cash_received` — यापैकी कोणतेही attribute मॉडेल/DB मधे नाही (counter_sales table मधे फक्त `total_amount`, `payment_method`, `payment_status`) |
| **अपेक्षित स्थिती** | `sale_date`, `total_amount`, `payment_method`, `payment_status`, items |
| **आढळलेली चूक** | प्रत्यक्ष resolve: `sale_number: null`, `subtotal: 0.0`, `prepaid_amount_used: 0.0` |
| **संभाव्य परिणाम** | POS list header मधे sale number नाही, subtotal 0 दिसतो; `cash_received` हा `when(isset(...))` मुळे कधीच output होत नाही |
| **योग्य उपाय** | `sale_number` काढा किंवा sale चा अर्थपूर्ण ID (जसे `id` चे पहिले ८ अक्षर) द्या; `subtotal` → `total_amount`; `prepaid_amount_used` मॉडेलमध्ये वास्तविक column जोडायचा असल्यास migration आणि POSService मधे populate करा, अन्यथा काढा |
| **परीक्षण पद्धत** | Feature test: sale तयार करून resource response मधील key presence/values |
| **प्राधान्यक्रम** | **P0** |

---

### 🔴 F-04 — InvoiceResource: subtotal/balance_due/invoice_date नेहमी 0.0/null (CRITICAL)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Resources/InvoiceResource.php:20-30`; consumers: `InvoiceController.php:268,684`, `PaymentController.php:420` |
| **सध्याची स्थिती** | `'invoice_date' => $this->invoice_date` (मॉडेलमध्ये नाही → null), `'subtotal' => (float) $this->subtotal` (नाही → 0.0), `'balance_due' => (float) $this->balance_due` (नाही → 0.0) |
| **अपेक्षित स्थिती** | Invoice मॉडेलमधील fields: `billing_period_start/end`, `total_amount`, `tax_amount`, `gst_rate`, `paid_amount`, `balance` |
| **आढळलेली चूक** | प्रत्यक्ष resolve (in-memory invoice, total 350, paid 100): `subtotal: 0.0`, `balance_due: 0.0`, `invoice_date: null`; `balance` field output मधेच नाही |
| **संभाव्य परिणाम** | Invoice list/detail API मधे **थकीत रक्कम (balance_due) नेहमी 0** — वापरकर्त्याला खोटी "सर्व पैसे भरले" माहिती दिसेल; पेमेंट रेकॉर्ड करताना UI चुकीचा मार्गदर्शक असेल |
| **योग्य उपाय** | ```php
| 'invoice_date' => $this->billing_period_end,        // किंवा issued_at
| 'subtotal' => (float) ($this->total_amount - $this->tax_amount),
| 'balance_due' => (float) $this->balance,
| 'balance' => (float) $this->balance,
| 'paid_amount' => (float) $this->paid_amount,
| ``` |
| **परीक्षण पद्धत** | Feature test: GST सह invoice तयार करून `GET /api/invoices/{id}` मधे `subtotal + tax_amount === total_amount` आणि `balance_due === balance` तपासा |
| **प्राधान्यक्रम** | **P0** (आर्थिक display चुकीचा) |

---

### 🔴 F-05 — InvoiceItemResource: subtotal गहाळ/चुकीचे (HIGH)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Resources/InvoiceItemResource.php:15-20` |
| **सध्याची स्थिती** | `'subtotal' => (float) $this->subtotal` — मॉडेलमध्ये `amount` आहे, `subtotal` नाही → नेहमी 0.0 |
| **अपेक्षित स्थिती** | `amount` (किंवा `subtotal`) + `tax_amount`, `gst_rate`, `hsn_code` दाखवणे |
| **आढळलेली चूक** | प्रत्यक्ष resolve: `subtotal: 0.0` (amount=100 असताना) |
| **संभाव्य परिणाम** | Invoice detail मधील प्रत्येक line item ची रक्कम 0 दिसते; GST माहिती output मधेच नाही |
| **योग्य उपाय** | ```php
| 'subtotal' => (float) $this->amount,
| 'tax_amount' => $this->tax_amount !== null ? (float) $this->tax_amount : null,
| 'gst_rate' => $this->gst_rate !== null ? (float) $this->gst_rate : null,
| 'hsn_code' => $this->hsn_code,
| ``` |
| **परीक्षण पद्धत** | Feature test: invoice item च्या `amount` सोबत resource `subtotal` compare |
| **प्राधान्यक्रम** | **P1** |

---

### 🟠 F-06 — config/services.php: OLA Maps numeric env vars cast नाही (HIGH — मूळ आढळलेली समस्या)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `config/services.php:50-56` |
| **सध्याची स्थिती** | ```php
| 'timeout' => env('OLA_MAPS_TIMEOUT', 30),        // → string '30'
| 'cache_minutes' => env('OLA_MAPS_CACHE_MINUTES', 60), // → string '60'
| 'enable_cache' => env('OLA_MAPS_ENABLE_CACHE', true), // → boolean true (env() boolean convert करतो)
| ``` |
| **अपेक्षित स्थिती** | ```php
| 'timeout' => (int) env('OLA_MAPS_TIMEOUT', 30),
| 'cache_minutes' => (int) env('OLA_MAPS_CACHE_MINUTES', 60),
| 'enable_cache' => (bool) env('OLA_MAPS_ENABLE_CACHE', true),
| ``` |
| **आढळलेली चूक** | Laravel चा `env()` फक्त boolean-like strings convert करतो, **numeric convert करत नाही**. प्रत्यक्ष runtime: `config('services.ola_maps.timeout')` = `string '30'`, `cache_minutes` = `string '60'` |
| **संभाव्य परिणाम** | सध्या `OlaMapService` constructor मधे `(int)` cast आहे (lines 36-37) त्यामुळे अपघात टळतो; पण config वाचणारा कोणताही दुसरा consumer (भविष्यातील कोड, `Http::timeout(config(...))` इ.) सरळ string वापरेल. `enable_cache` हा key **कोणीही वापरत नाही** (dead config) — `isEnabled()` DB मधील `ola_maps_enabled` वाचतो |
| **योग्य उपाय** | वरील casts लावा; `enable_cache` एकतर खरा वापरा (DB सेटिंगच्या खालोखाल precedence सह) किंवा काढून टाका |
| **परीक्षण पद्धत** | Unit test: `config('services.ola_maps.timeout')` हा `int` असल्याची तपासणी (env var set करून); `OlaMapService::$timeout === 30` (int) |
| **प्राधान्यक्रम** | **P1** — हीच user ने निदर्शनास आणलेली मूळ समस्या |

---

### 🟠 F-07 — ola_maps_timeout / ola_maps_base_url DB rows गहाळ (HIGH)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `database/migrations/2025_10_16_000048_create_system_settings_table.php` (फक्त ६ settings seeded); consumer: `app/Services/OlaMapService.php:52-53,58-61` |
| **सध्याची स्थिती** | `ola_maps_cache_minutes` आणि `ola_maps_enabled` rows आहेत; `ola_maps_timeout`, `ola_maps_base_url` rows **नाहीत** (प्रत्यक्ष DB तपासणी: `row_exists=NO`) |
| **अपेक्षित स्थिती** | सर्व configurable settings साठी DB rows असाव्यात (Admin UI द्वारे बदलता यावे) |
| **आढळलेली चूक** | `SystemSetting::getValue('ola_maps_timeout')` → `null` → config fallback (string '30'); `SystemSettingController::update()` ला row न मिळाल्याने `404 Setting not found` |
| **संभाव्य परिणाम** | timeout/base_url **Admin UI द्वारे बदलता येत नाहीत**; timeout नेहमी config (env) वर अवलंबून |
| **योग्य उपाय** | नवीन migration जोडा: `ola_maps_timeout` (setting_type `number`, value `'30'`), `ola_maps_base_url` (setting_type `string`, value API URL) — विद्यमान DB rows साठी seeder update |
| **परीक्षण पद्धत** | `php artisan migrate` नंतर `SystemSetting::getValue('ola_maps_timeout') === 30` (int); update API 200 |
| **प्राधान्यक्रम** | **P1** |

---

### 🟠 F-08 — DeliveryResource: integer fields float म्हणून serialized (MEDIUM)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Resources/DeliveryResource.php:44-46`; consumer: `DeliveryController.php:196` |
| **सध्याची स्थिती** | `'quantity' => (float) $this->package_quantity`, `'package_quantity' => (float) $this->package_quantity`, `'delivered_package_count' => (float) $this->delivered_package_count` |
| **अपेक्षित स्थिती** | DB columns `integer` आहेत; API मधे integers असावेत (`package_quantity: 2`, `delivered_package_count: 1`) |
| **आढळलेली चूक** | प्रत्यक्ष live dump: `package_quantity: 1.0`, `delivered_package_count: 0.0` (double) |
| **संभाव्य परिणाम** | Web frontend (JS number) सहन करतो; पण `Delivery.kt` (Android) `packageQuantity: Int` — Gson ला `1.0` int म्हणून parse करताना `JsonSyntaxException` येऊ शकतो (सध्या mobile `mobileDeliveryPayload` वापरतो त्यामुळे crash टळतो, पण हा resource कोणीही भविष्यात वापरला तर धोका). JSON contract मध्ये int/float विसंगती |
| **योग्य उपाय** | ```php
| 'quantity' => $this->package_quantity,                  // int
| 'package_quantity' => $this->package_quantity,          // int
| 'delivered_package_count' => $this->delivered_package_count, // int|null
| ``` |
| **परीक्षण पद्धत** | Feature test: `assertJsonPath('data.0.package_quantity', 1)` आणि type `assertIsInt` |
| **प्राधान्यक्रम** | **P2** |

---

### 🟠 F-09 — DeliveryResource: `delivered_at` गहाळ (model मधे `completed_at` आहे) (MEDIUM)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Resources/DeliveryResource.php:52` |
| **सध्याची स्थिती** | `'delivered_at' => $this->delivered_at?->toIso8601String()` — `delivered_at` attribute नाही → नेहमी `null` |
| **अपेक्षित स्थिती** | `completed_at` (model/DB मधील वास्तविक field) |
| **आढळलेली चूक** | live dump: `delivered_at: null`; `completed_at` key output मधेच नाही |
| **संभाव्य परिणाम** | Web delivery detail मधे delivery completion time नाही |
| **योग्य उपाय** | `'delivered_at' => $this->completed_at?->toIso8601String()` (किंवा दोन्ही keys द्या) |
| **परीक्षण पद्धत** | Feature test: delivered delivery मधे `delivered_at === completed_at` |
| **प्राधान्यक्रम** | **P2** |

---

### 🟡 F-10 — MobileController::syncBatch: `delivered_quantity` numeric vs DB integer (MEDIUM)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Http/Controllers/Api/MobileController.php:197` (`syncBatch`), तुलना: `updateDeliveryStatus()` line 69 `integer|min:1` |
| **सध्याची स्थिती** | `'updates.*.delivered_quantity' => 'sometimes|numeric|min:0.001'` — decimal स्वीकारते; नंतर `(int) $update['delivered_quantity']` truncate करतो (line 262) |
| **अपेक्षित स्थिती** | `integer|min:0|max:package_quantity` — दुसऱ्या endpoint प्रमाणे सुसंगत |
| **आढळलेली चूक** | Validation `numeric|min:0.001` decimal परवानगी देतो पण DB column `delivered_package_count` **integer** आहे; 1.5 → 1 (truncate), 2.9 → 2 (silent data loss) |
| **संभाव्य परिणाम** | ऑफलाइन batch sync मधे चुकीची delivered quantity बिलिंगवर परिणाम करते (`getActualDeliveredAmount()`); `min:0.001` हे integer quantity साठी अर्थहीन आहे |
| **योग्य उपाय** | `'updates.*.delivered_quantity' => 'sometimes|integer|min:0'` + per-item `max` (आधी delivery वाचून) |
| **परीक्षण पद्धत** | Feature test: `delivered_quantity: 1.5` → 422; `delivered_quantity: 2` → stored `2` (int) |
| **प्राधान्यक्रम** | **P2** |

---

### 🟡 F-11 — SystemSetting 'number' type round-trip float होतो; setValue type inference साठी 'string' (LOW)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `app/Models/SystemSetting.php:85-86` (`getTypedValue`), `:177-187` (`setValue` inference) |
| **सध्याची स्थिती** | `'number'` → `(float) $rawValue` — int 60 साठवले तरी typed `60.0` (double); `is_numeric('false')` false → `'false'` string साठ `setting_type 'string'` मिळतो → `getTypedValue()` string `'false'` परत करतो (truthy) |
| **अपेक्षित स्थिती** | number type int/float योग्य ठेवेल; boolean-like strings `'boolean'` type म्हणून ओळखले जावेत |
| **आढळलेली चूक** | प्रत्यक्ष round-trip: `int 60` → stored `'60'` → typed `double 60.0`; input `'false'` (no type) → `setting_type 'string'` |
| **संभाव्य परिणाम** | `ola_maps_cache_minutes` API response मधे `60.0` दिसतो; `isEnabled()` च्या `$enabled &&` लॉजिकमध्ये string `'false'` truthy झाल्यास integration चुकीने चालू होऊ शकते (जर कोणी setValue ने boolean setting तयार केली) |
| **योग्य उपाय** | `getTypedValue()` number case मधे `is_float($rawValue) || str_contains($rawValue, '.')` तपासून int परत करा; `setValue()` inference मधे `in_array(strtolower($value), ['true','false','1','0','yes','no','on','off'])` असल्यास `'boolean'` type निवडा |
| **परीक्षण पद्धत** | Unit test: `setValue(60)` → `getValue() === 60` (int); `setValue('false')` (no type) → typed `false` |
| **प्राधान्यक्रम** | **P3** |

---

### 🟡 F-12 — CORS config: `allowed_origins = ['']` (LOW)

| बाब | तपशील |
|---|---|
| **ठिकाण** | `config/cors.php:24` |
| **सध्याची स्थिती** | `explode(',', env('CORS_ALLOWED_ORIGINS', ''))` — env set नसल्यास `['']` (empty-string origin) |
| **अपेक्षित स्थिती** | `[]` (कोणतेही origin नाही) किंवा स्पष्ट सूची |
| **आढळलेली चूक** | प्रत्यक्ष runtime: `cors.allowed_origins = array [ '']` |
| **संभाव्य परिणाम** | `Origin: null` किंवा empty-origin requests ला परवानगी मिळू शकते — CORS security मध्ये छिद्र |
| **योग्य उपाय** | ```php
| 'allowed_origins' => array_filter(explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))),
| ``` |
| **परीक्षण पद्धत** | Unit test: env नसताना `config('cors.allowed_origins') === []` |
| **प्राधान्यक्रम** | **P3** |

---

## सुसंगत ठिकाणे (पडताळणी — बग नाही)

खालील ठिकाणे तपासली आणि **योग्य** आढळली:

| ठिकाण | स्थिती |
|---|---|
| `app/Models/Invoice.php`, `InvoiceItem.php`, `ProductVariant.php`, `ProductPrice.php`, `Delivery.php`, `CounterSale(Item).php`, `Payment.php`, `StockMovement.php`, `CustomerLedger.php`, `SupplierLedger.php`, `PurchaseOrder(Item).php`, `GoodsReceipt(Item).php`, `Business.php` — decimal/int casts | Migrations मधील column types शी सुसंगत (decimal(10,2), integer, boolean) |
| `app/Models/Delivery.php` GPS `decimal:8` | DB `decimal(10,8)/(11,8)` — सुसंगत |
| `config/session.php:37` `(int) env('SESSION_LIFETIME', 120)` | योग्य cast |
| `config/app.php:44` `(bool) env('APP_DEBUG', false)` | योग्य cast |
| `config/queue.php` `(int) env('DB_QUEUE_RETRY_AFTER', 90)` | योग्य cast |
| `app/Services/Billing/PriceCalculatorService.php` | `(float)` मार्गे decimal→float रूपांतरण योग्य |
| `app/Services/Accounting/InvoiceGeneratorService.php` `calculateItemTax()` (line 305-322) | `round($amount * $gstRate / 100, 2)` — GST गणना योग्य |
| Controllers चे numeric validations (`integer`, `numeric|min:0.01`, `between:-90,90` इ.) | बहुतांश DB columns शी सुसंगत |
| `app/Services/Sales/POSService.php` receipt_data | Android `ReceiptItem` contract (`package_quantity`, `unit_price`, `total_amount`) शी सुसंगत |

---

## Tests — स्थिती आणि दरी

- **297 tests पास (1000 assertions)** — संपूर्ण suite `php artisan test` ने चालवली, exit code 0. (टीप: `pg_dump` ची warning येते, ती उपयुक्त नाही, suite चालू राहते.)
- **आढळलेली दरी (gap):**
  - `SystemSetting` typed-value/boolean round-trip ची **एकही test नाही** (F-01, F-11 अनावृत राहतात).
  - Resources च्या चुकीच्या fields (`sale_number`, `subtotal`, `balance_due`, `delivered_at`) वर **कोणतीही assertion नाही** (F-02..F-05, F-08, F-09).
  - Ola Maps config typing (`config('services.ola_maps.timeout')` हा int असावा) ची test नाही (F-06).
  - Mobile batch sync च्या decimal-quantity चा case नाही (F-10).
- **सुचवलेल्या नवीन tests:** प्रत्येक finding च्या "परीक्षण पद्धत" विभागात वरीलप्रमाणे दिल्या आहेत.

---

## एकत्रित कृती योजना (Suggested Fix Order)

| क्रम | Finding | प्राधान्य | प्रयत्न (approx) |
|---|---|---|---|
| 1 | F-01 boolean inversion (`setTypedValue` + `bulkUpdate` validation) | P0 | १ तास |
| 2 | F-02/F-03 POS Resources दुरुस्ती | P0 | १-२ तास |
| 3 | F-04/F-05 Invoice Resources दुरुस्ती | P0/P1 | १-२ तास |
| 4 | F-06 config casts | P1 | १५ मिनिटे |
| 5 | F-07 नवीन migration (timeout/base_url rows) | P1 | ३० मिनिटे |
| 6 | F-08/F-09 Delivery Resource | P2 | ३० मिनिटे |
| 7 | F-10 Mobile batch validation | P2 | ३० मिनिटे |
| 8 | F-11 SystemSetting number/int + inference | P3 | १ तास |
| 9 | F-12 CORS | P3 | १० मिनिटे |

सर्व दुरुस्तीनंतर: `php artisan test` + संबंधित नवीन tests + e2e (Playwright) धाव.

---

## तपासता आले नाही (Limitations)

- **Production DB** मधील प्रत्यक्ष सर्व rows ची संपूर्ण तपासणी केली नाही — सध्या वापरातील dev PostgreSQL (`dairy_pro`) मधील `system_settings` आणि मुख्य financial tables ची पडताळणी केली आहे. उर्वरित tables च्या रो डेटावरील type विसंगतींसाठी नमुना तपासणी उपयोगी ठरेल.
- Android app चे **Gson deserialize runtime** चा प्रत्यक्ष emulator test केला नाही (केवळ कोड contract तुलना).
- CORS/queue/redis सारख्या पर्यावरणावर अवलंबून असलेल्या गोष्टींचे प्रत्यक्ष network behavior तपासले नाही.
- `pg_dump` binary PATH मधे नाही — काही tests मधे warning येते (suite पास होतो).

---

*अहवाल तयार करताना कोणतेही स्त्रोत-कोड बदल केलेले नाहीत; सर्व निष्कर्ष प्रत्यक्ष runtime पडताळणीवर आधारित आहेत.*
