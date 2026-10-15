# व्यवसाय माहिती (Business Information) — सखोल परीक्षण आणि गॅप विश्लेषण

> **Date:** 2026-10-13  
> **Scope:** DairyPro multi-tenant dairy management platform  
> **Status:** Analysis complete — implementation pending user approval  

---

## 1. सारांश (Executive Summary)

DairyPro मध्ये **Business Information** ची व्यवस्थापन सुविधा अत्यंत मर्यादित आहे. GSTIN, bank details, UPI, logo, signature, PAN, MSME, billing address इत्यादी महत्त्वाच्या माहितीसाठी कोणतेही dedicated UI/UX नाही. सध्याची GSTIN handling `businesses.settings` JSON column मध्ये raw key-value म्हणून साठवली जाते आणि invoice generation/PDF template मध्ये वापरली जाते. पण user-facing interface, validation, आणि audit trail यांचा अभाव आहे.

**Critical finding:** GSTIN handling काम करते, पण ती undocumented, manually editable via database/direct JSON update, आणि error-prone आहे. Business owner ला स्वतःच्या व्यवसायाची GSTIN, bank, logo, signature, terms, footer यांचे व्यवस्थापन करता येत नाही.

---

## 2. सध्याची स्थिती (Current State)

### 2.1 Database Layer

**Table:** `businesses`  
**Relevant columns:**

```text
business_name          string(255)    — Required
business_code          string(50)     — Auto-generated, unique
contact_person         string(255)    — Required
email                  string(255)    — Optional
phone                  string(20)     — Optional
address                text           — Optional (plain text)
business_type          string(255)    — Enum: dairy, milk_delivery, food_beverage, other
subscription_plan      string(255)    — basic/standard/premium/enterprise
subscription_status  string(255)    — trial/active/suspended/cancelled
settings               json           — Key-value bucket (gstin, gst_rate, upi, bank, tagline)
is_active              boolean        — Default true
created_at/updated_at  timestamps
```

**Observation:** `settings` JSON column flexible आहे, पण typed, validated, documented नाही. कोणतेही business-scoped setting database-level constraint/validation नाही.

### 2.2 Backend (Laravel)

**Model:** `App\Models\Business`

- `$fillable` does **NOT** include `settings` updates explicitly (mass assignment possible through `settings` key if controller allows).
- `settings` cast as `array`.
- No helper methods like `getSetting($key)`, `setSetting($key, $value)`, `hasGstin()`, `getGstin()`.
- No dedicated `BusinessProfile` or `BusinessSetting` model.

**Controller:** `App\Http\Controllers\Api\PortalBusinessController`

| Endpoint | Method | Can update settings? |
|---|---|---|
| `POST /api/v1/portal/businesses` | Store | ❌ No — settings field not accepted |
| `PUT /api/v1/portal/businesses/{id}` | Update | ❌ No — settings field not accepted |
| `GET /api/v1/portal/businesses/{id}` | Show | ✅ Returns settings as part of model |

**Validation rules in `update()`:**  
`business_name, contact_person, email, phone, address, business_type, subscription_plan, subscription_status, is_active` — **settings not validated or persisted.**

### 2.3 Invoice Generation & GSTIN

**File:** `app/Services/Accounting/InvoiceGeneratorService.php:132–147`

```php
$business = $customer->business;
$settings = $business?->settings ?? [];
$gstin = $settings['gstin'] ?? null;
$gstRatePercent = isset($settings['gst_rate']) ? floatval($settings['gst_rate']) : 0.0;

if (! empty($gstin) && $gstRatePercent > 0) {
    $taxAmount = round($subtotal * $gstRatePercent / 100, 2);
    $gstRate = $gstRatePercent;
    $totalAmount = round($subtotal + $taxAmount, 2);
}
```

**Behavior:**
- GST tax applicable only if `gstin` AND `gst_rate` both non-empty/positive.
- If GSTIN missing → tax-free invoice (correct for unregistered businesses).
- If GSTIN present + rate present → tax added to total and stored in `invoices.tax_amount` and `invoices.gst_rate`.

**PDF Template:** `resources/views/pdfs/invoice-enhanced.blade.php:540–770`

Renders from `$bizSettings`:
- `tagline`
- `gstin` → printed in header and footer
- `upi` → payment section
- `bank` (name, account, ifsc) → payment section

**Missing from PDF:** logo, authorized signature, PAN, MSME, state code, custom footer/terms, multi-GST rate support.

### 2.4 Frontend (React + Vite)

**Files:**
- `frontend/src/pages/portal/BusinessCreatePage.tsx`
- `frontend/src/pages/portal/BusinessEditPage.tsx`
- `frontend/src/pages/portal/BusinessDetailsPage.tsx`

**Fields available in UI:**
- Business Name
- Business Code (read-only)
- Contact Person
- Email
- Phone
- Address
- Business Type
- Subscription Plan
- Subscription Status
- Is Active

**Missing fields in UI:**
- GSTIN / GST Rate
- PAN
- MSME
- Billing Address (separate from physical address)
- Logo
- Digital Signature / Stamp
- Bank Name, Account Number, IFSC
- UPI ID
- Invoice Terms & Conditions
- Invoice Footer Notes
- Custom Business Hours / Service Areas

**No business settings page exists.** Only `OlaMapsSettingsPage.tsx` for portal-wide Ola Maps config.

### 2.5 Tests

**Relevant tests passing:**
- `AuditPhase1FixesTest::gst_not_applied_when_business_has_no_gst_details`
- `AuditPhase1FixesTest::gst_applied_when_business_has_gst_details`
- `AuditPhase1FixesTest::invoice_pdf_template_renders_without_gst_and_without_placeholders`
- `AuditPhase1FixesTest::invoice_pdf_template_renders_gst_total_matching_system_balance`

**Gap in tests:** No tests for:
- GSTIN validation format (15 chars, valid checksum).
- GST rate persistence and update via API.
- Bank/UPI settings effect on PDF.
- Business owner editing own business info.
- Portal owner vs business owner update permissions on business settings.

---

## 3. Identified Gaps (Inconsistencies / Missing Features)

### 🔴 Critical Gaps

| # | Gap | Impact | Root Cause |
|---|---|---|---|
| G1 | **No UI to add/edit GSTIN** | Business owner must update `businesses.settings` directly in DB | Controller does not accept/validate `settings` |
| G2 | **GSTIN not validated** | Invalid GSTIN can be stored → invalid invoice, legal non-compliance | No validation rule/service |
| G3 | **No dedicated typed columns for business registration details** | Settings JSON is ad-hoc, non-queryable, untyped | Schema uses generic JSON bucket |
| G4 | **Business owner cannot update own business profile** | Only portal owner can update business via `PortalBusinessController` | No `BusinessProfileController` for business owner scope |
| G5 | **PDF placeholders still partially hardcoded** | Business hours, service areas, emergency text are static | Template uses literal strings |

### 🟡 High-Priority Gaps

| # | Gap | Impact |
|---|---|---|
| H1 | No logo on invoice | Unprofessional invoices, brand identity missing |
| H2 | No signature/stamp on invoice | Legal validity / authorization missing |
| H3 | No separate billing address | Invoices may use physical address instead of registered address |
| H4 | No PAN / MSME fields | Tax and compliance reporting incomplete |
| H5 | Bank/UPI UI missing | Payment details cannot be managed by business owner |
| H6 | No custom invoice terms & footer | Static payment terms and footer notes |
| H7 | No audit log for business info changes | Changes untraceable |

### 🟢 Medium/Low Gaps

| # | Gap | Impact |
|---|---|---|
| M1 | `config/invoice.php` still has `default_rate = 0.17` | Dead/legacy value; not used in code but confusing |
| M2 | No `getSetting()` / `setSetting()` helpers on Business model | Code duplication, type unsafe |
| M3 | Frontend `BusinessFormData` does not include settings fields | TypeScript compile-time safety missing |
| M4 | No feature tests for business profile update by business owner | Regression risk |
| M5 | `settings` JSON not encrypted for sensitive data | Bank account/UPI stored as plain JSON |

---

## 4. व्यवसाय माहितीसाठी आवश्यक असलेले सुविधा (Required Features)

### 4.1 Core Business Identity

| Feature | Description | Priority |
|---|---|---|
| Business Logo | Upload/change logo per business; used on invoice PDF | High |
| Business Name | Already exists; should be used on invoice | Existing |
| Business Code | Already exists; read-only | Existing |
| Contact Person | Already exists | Existing |
| Email / Phone | Already exists; used on invoice | Existing |
| Address | Already exists; split into Registered Address vs Billing Address | Medium |

### 4.2 Tax & Legal Information

| Feature | Description | Priority |
|---|---|---|
| GSTIN | 15-character alphanumeric, validated via regex + checksum | **Critical** |
| GST Rate | Percentage (e.g., 5%, 12%, 18%, 28%, or 0% for exempt) | **Critical** |
| PAN | 10-character Permanent Account Number | High |
| MSME Number | Optional MSME registration | Medium |
| Tax Registration State | State code derived from GSTIN first 2 digits | Medium |
| HSN/SAC Code | Default HSN code for dairy products | Low |

### 4.3 Payment & Banking

| Feature | Description | Priority |
|---|---|---|
| Bank Name | For invoice payment section | High |
| Bank Account Number | Masked display, stored encrypted | High |
| IFSC Code | Validated format | High |
| UPI ID | For QR code and payment section | High |
| Payment Terms | Custom due date text / late fees | Medium |

### 4.4 Invoice Branding & Legalization

| Feature | Description | Priority |
|---|---|---|
| Digital Signature / Stamp | Image upload, printed on invoice | High |
| Invoice Footer Notes | Custom thank-you / terms text | Medium |
| Business Tagline | Already supported via settings; expose in UI | Medium |
| Business Hours | Configurable (currently hardcoded) | Low |

### 4.5 Access Control & Audit

| Feature | Description | Priority |
|---|---|---|
| Business Owner Self-Service Edit | Allow business owner to update own business info | **Critical** |
| Portal Owner Oversight | Retain portal owner ability to view/edit all fields | **Critical** |
| Audit Log | Track who changed business info and when | Medium |
| Validation Rules | GSTIN, PAN, IFSC, email, phone format validation | **Critical** |

---

## 5. Recommended Implementation Approach

### 5.1 Database Schema Recommendation

Add new typed columns to `businesses` table (preferred over pure JSON for queryability and constraints). Alternative: keep JSON but add strict schema.

**Recommended typed columns:**

```php
// Migration: add_business_registration_fields_to_businesses_table.php
$table->string('gstin', 15)->nullable()->after('phone');
$table->decimal('gst_rate', 5, 2)->nullable()->after('gstin');
$table->string('pan', 10)->nullable()->after('gst_rate');
$table->string('msme_number', 50)->nullable()->after('pan');

$table->text('registered_address')->nullable()->after('address');
$table->text('billing_address')->nullable()->after('registered_address');

$table->string('bank_name', 255)->nullable();
$table->string('bank_account_number', 50)->nullable();
$table->string('bank_ifsc', 11)->nullable();
$table->string('upi_id', 255)->nullable();

$table->string('logo_path', 500)->nullable();
$table->string('signature_path', 500)->nullable();

$table->text('invoice_terms')->nullable();
$table->text('invoice_footer')->nullable();
```

**Alternative (minimal change):** Continue using `settings` JSON but centralize through a `BusinessSetting` value object / DTO.

### 5.2 Backend Changes

#### A. New Controller (or extend existing)

Create `BusinessProfileController` for business-owner-scoped updates:

```php
class BusinessProfileController extends Controller
{
    use ApiResponse;

    public function show(Request $request): JsonResponse
    {
        $business = $request->user()->business;
        // Return business with settings, logo URLs, etc.
    }

    public function update(BusinessProfileRequest $request): JsonResponse
    {
        $business = $request->user()->business;
        $business->update($request->validated());
        return $this->successResponse($business, 'Business information updated');
    }
}
```

#### B. Validation Rules

```php
'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/'],
'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
'pan' => ['nullable', 'string', 'size:10', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/'],
'bank_ifsc' => ['nullable', 'string', 'size:11', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
'upi_id' => ['nullable', 'string', 'max:255'],
```

#### C. Model Helpers

Add to `Business` model:

```php
public function getGstin(): ?string
{
    return $this->gstin ?: ($this->settings['gstin'] ?? null);
}

public function getGstRate(): ?float
{
    return $this->gst_rate !== null
        ? (float) $this->gst_rate
        : (isset($this->settings['gst_rate']) ? (float) $this->settings['gst_rate'] : null);
}

public function hasGstin(): bool
{
    return ! empty($this->getGstin());
}
```

#### D. Update InvoiceGeneratorService

Use typed getters instead of raw settings:

```php
$gstin = $business->getGstin();
$gstRatePercent = $business->getGstRate() ?? 0.0;
```

### 5.3 Frontend Changes

1. **New page:** `frontend/src/pages/business/BusinessProfilePage.tsx`
   - Accessible to business owner and manager.
   - Tabs: Basic Info, Tax & Legal, Bank & Payment, Branding.

2. **Extend `BusinessFormData`** type with new fields.

3. **Add file upload support** for logo and signature.

4. **Update `api.ts`** with:
   - `getBusinessProfile()`
   - `updateBusinessProfile(data)`
   - `uploadBusinessLogo(file)`
   - `uploadBusinessSignature(file)`

### 5.4 PDF Template Updates

Update `resources/views/pdfs/invoice-enhanced.blade.php` to:
- Use new typed columns if available, fall back to `settings`.
- Render logo if `logo_path` exists.
- Render signature/stamp if `signature_path` exists.
- Render custom footer/terms from database.
- Remove hardcoded business hours / service areas (or make them configurable).

### 5.5 Tests to Add

| Test | Description |
|---|---|
| `BusinessProfileTest::business_owner_can_update_gstin` | Verify update via new API |
| `BusinessProfileTest::gstin_must_be_valid_format` | Regex validation |
| `BusinessProfileTest::invalid_gst_rate_rejected` | Boundary validation |
| `BusinessProfileTest::invoice_uses_updated_gstin` | End-to-end PDF check |
| `BusinessProfileTest::portal_owner_can_update_any_business_profile` | RBAC |
| `BusinessProfileTest::manager_cannot_update_business_tax_info` | RBAC (optional) |
| `BusinessProfileTest::business_info_update_is_audited` | Audit log |

---

## 6. Inconsistency & Risk Mitigation

### Risks to Avoid

| Risk | Mitigation |
|---|---|
| Backward compatibility with `settings` JSON | Dual-read: typed columns + settings fallback; migration script to copy settings → columns |
| Breaking invoice tests | Keep existing GST tests passing; add new tests without changing old assertions |
| File upload security | Validate MIME type, size; store outside web root; generate signed URLs |
| Sensitive data exposure | Encrypt `bank_account_number` at rest; do not expose in public API responses |
| Tenant isolation | Reuse existing `EnforceBusinessBinding` middleware and policies |
| Multi-GST rate per product | If needed later, add product-level tax rate; default to business-level rate |

### Migration Strategy

1. **Phase 1 (Schema):** Add typed columns + migration to copy existing `settings.gstin`, `settings.gst_rate`, etc.
2. **Phase 2 (Backend):** Update `Business` model, add `BusinessProfileController`, validation rules.
3. **Phase 3 (Frontend):** Build `BusinessProfilePage` and integrate with API.
4. **Phase 4 (PDF):** Update invoice template to use new fields.
5. **Phase 5 (Tests):** Add feature tests and regression tests.
6. **Phase 6 (Cleanup):** Deprecate old `settings` keys after verified migration.

---

## 7. Decision Log (Proposed)

| Decision | Rationale |
|---|---|
| Use typed columns over pure JSON | Queryable, validated, indexed, typed; reduces runtime errors |
| Keep `settings` as fallback | Backward compatibility until full migration verified |
| GST rate at business level | Matches current audit fix; product-level tax can be added later |
| GSTIN optional | Supports unregistered small businesses as per user requirement |
| Business owner can self-edit | Reduces operational burden on portal owner |
| Encrypt bank account number | Security best practice |
| Separate billing address | Allows invoices to show registered address while deliveries use operational address |

---

## 8. Next Steps (Pending User Approval)

1. **Approve** the proposed scope (typed columns + self-service business profile page).
2. **Decide** whether to implement full feature set or start with GSTIN/GST rate + bank/UPI only.
3. **Confirm** permission to create migration, controller, frontend page, and tests.
4. **Decide** on logo/signature storage: local disk vs cloud (S3/DigitalOcean Spaces).
5. **Approve** the proposed file upload and encryption approach.

---

## 9. Reference Files Examined

| File | Purpose |
|---|---|
| `DairyPro/app/Models/Business.php` | Business model and relations |
| `DairyPro/database/migrations/2025_10_16_000001_create_businesses_table.php` | Schema |
| `DairyPro/app/Http/Controllers/Api/PortalBusinessController.php` | CRUD endpoints |
| `DairyPro/app/Services/Accounting/InvoiceGeneratorService.php` | GST logic |
| `DairyPro/resources/views/pdfs/invoice-enhanced.blade.php` | Invoice PDF template |
| `DairyPro/config/invoice.php` | Invoice defaults |
| `frontend/src/pages/portal/BusinessCreatePage.tsx` | Frontend create UI |
| `frontend/src/pages/portal/BusinessEditPage.tsx` | Frontend edit UI |
| `frontend/src/pages/portal/BusinessDetailsPage.tsx` | Frontend details UI |
| `frontend/src/types/index.ts` | TypeScript types |
| `DairyPro/tests/Feature/AuditPhase1FixesTest.php` | GST regression tests |

---

*Analysis prepared by reading source code, running the full test suite (288/288 passing), and cross-referencing the three audit reports. No code changes were made.*
