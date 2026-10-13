import { test, expect } from '@playwright/test';
import { resolveTenantContext, TenantHeaders } from '../utils/tenant-context';

/**
 * S05: Taxonomy & Products
 *
 * Purpose: Verify brands, categories, subcategories, products, prices across
 * ALL 4 branch contexts (2 businesses × 2 branches each). Every branch must
 * have the same complete catalog so downstream suites (subscriptions,
 * inventory, deliveries) can operate anywhere.
 *
 * Per context:
 * 1. Create 2 realistic dairy brands
 * 2. Create 2 categories (one per brand)
 * 3. Create 4 subcategories (2 per category)
 * 4. Create 4 products (one per subcategory, realistic dairy SKUs)
 * 5. Set retail + wholesale prices on ALL 4 products
 * 6. Verify product listing shows the created products
 * 7. Verify taxonomy summary responds in Branch Mode
 *
 * Idempotency: brand/category/subcategory/product names are unique per branch,
 * so the helpers reuse an existing record instead of failing on a re-run
 * (retries / re-execution never collide).
 * NOTE: effective_from for prices is set to TODAY in Asia/Kolkata (the server's
 * timezone) so prices are live immediately and downstream suites (S07-S15) can
 * generate deliveries for the same day. The date is computed with the Intl API
 * in Asia/Kolkata rather than UTC to satisfy the backend's
 * `after_or_equal:today` rule under any UTC/IST date skew.
 *
 * Duration: ~6 minutes
 * Dependencies: S03 (businesses+owners), S04 (Branch 2 creation)
 */

interface ProductConfig {
  name: string;
  subcategory: string;
  unit: string;
  qty: number;
  retail: number;
  wholesale: number;
}

const CONTEXTS = [
  {
    label: 'B1 Main (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Main Branch',
    brands: ['Amul', 'Parag'],
    categories: [
      { name: 'Ghee and Paneer Products', brand: 'Amul' },
      { name: 'Curd and Lassi Products', brand: 'Parag' },
    ],
    subcategories: [
      { name: 'Pure Cow Ghee', category: 'Ghee and Paneer Products' },
      { name: 'Fresh Paneer', category: 'Ghee and Paneer Products' },
      { name: 'Fresh Curd', category: 'Curd and Lassi Products' },
      { name: 'Plain Lassi', category: 'Curd and Lassi Products' },
    ],
    products: [
      { name: 'Amul Pure Cow Ghee 500g', subcategory: 'Pure Cow Ghee', unit: 'gram', qty: 500, retail: 350, wholesale: 320 },
      { name: 'Amul Fresh Paneer 200g', subcategory: 'Fresh Paneer', unit: 'gram', qty: 200, retail: 85, wholesale: 75 },
      { name: 'Parag Fresh Curd 500g', subcategory: 'Fresh Curd', unit: 'gram', qty: 500, retail: 40, wholesale: 35 },
      { name: 'Parag Plain Lassi 200ml', subcategory: 'Plain Lassi', unit: 'milliliter', qty: 200, retail: 25, wholesale: 20 },
    ],
  },
  {
    label: 'B1 Branch 2 (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Branch 2',
    brands: ['Amul', 'Parag'],
    categories: [
      { name: 'Ghee and Paneer Products', brand: 'Amul' },
      { name: 'Curd and Lassi Products', brand: 'Parag' },
    ],
    subcategories: [
      { name: 'Pure Cow Ghee', category: 'Ghee and Paneer Products' },
      { name: 'Fresh Paneer', category: 'Ghee and Paneer Products' },
      { name: 'Fresh Curd', category: 'Curd and Lassi Products' },
      { name: 'Plain Lassi', category: 'Curd and Lassi Products' },
    ],
    products: [
      { name: 'Amul Pure Cow Ghee 500g', subcategory: 'Pure Cow Ghee', unit: 'gram', qty: 500, retail: 350, wholesale: 320 },
      { name: 'Amul Fresh Paneer 200g', subcategory: 'Fresh Paneer', unit: 'gram', qty: 200, retail: 85, wholesale: 75 },
      { name: 'Parag Fresh Curd 500g', subcategory: 'Fresh Curd', unit: 'gram', qty: 500, retail: 40, wholesale: 35 },
      { name: 'Parag Plain Lassi 200ml', subcategory: 'Plain Lassi', unit: 'milliliter', qty: 200, retail: 25, wholesale: 20 },
    ],
  },
  {
    label: 'B2 Main (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Main Branch',
    brands: ['Heritage', 'Nandini'],
    categories: [
      { name: 'Flavored Milk and Drinks', brand: 'Heritage' },
      { name: 'Cheese and Butter Products', brand: 'Nandini' },
    ],
    subcategories: [
      { name: 'Chocolate Milk', category: 'Flavored Milk and Drinks' },
      { name: 'Buttermilk', category: 'Flavored Milk and Drinks' },
      { name: 'Cheese Slices', category: 'Cheese and Butter Products' },
      { name: 'Salted Butter', category: 'Cheese and Butter Products' },
    ],
    products: [
      { name: 'Heritage Chocolate Milk 200ml', subcategory: 'Chocolate Milk', unit: 'milliliter', qty: 200, retail: 30, wholesale: 26 },
      { name: 'Heritage Buttermilk 500ml', subcategory: 'Buttermilk', unit: 'milliliter', qty: 500, retail: 35, wholesale: 30 },
      { name: 'Nandini Cheese Slices 200g', subcategory: 'Cheese Slices', unit: 'gram', qty: 200, retail: 120, wholesale: 105 },
      { name: 'Nandini Salted Butter 100g', subcategory: 'Salted Butter', unit: 'gram', qty: 100, retail: 55, wholesale: 48 },
    ],
  },
  {
    label: 'B2 Branch 2 (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Branch 2',
    brands: ['Heritage', 'Nandini'],
    categories: [
      { name: 'Flavored Milk and Drinks', brand: 'Heritage' },
      { name: 'Cheese and Butter Products', brand: 'Nandini' },
    ],
    subcategories: [
      { name: 'Chocolate Milk', category: 'Flavored Milk and Drinks' },
      { name: 'Buttermilk', category: 'Flavored Milk and Drinks' },
      { name: 'Cheese Slices', category: 'Cheese and Butter Products' },
      { name: 'Salted Butter', category: 'Cheese and Butter Products' },
    ],
    products: [
      { name: 'Heritage Chocolate Milk 200ml', subcategory: 'Chocolate Milk', unit: 'milliliter', qty: 200, retail: 30, wholesale: 26 },
      { name: 'Heritage Buttermilk 500ml', subcategory: 'Buttermilk', unit: 'milliliter', qty: 500, retail: 35, wholesale: 30 },
      { name: 'Nandini Cheese Slices 200g', subcategory: 'Cheese Slices', unit: 'gram', qty: 200, retail: 120, wholesale: 105 },
      { name: 'Nandini Salted Butter 100g', subcategory: 'Salted Butter', unit: 'gram', qty: 100, retail: 55, wholesale: 48 },
    ],
  },
];

test.describe('S05 - Taxonomy & Products', () => {
  const API_BASE = 'http://localhost:8000/api/v1';

  test('Taxonomy, products and prices are created in all 4 branch contexts (API)', async ({ request }) => {
    test.setTimeout(600000); // 10 minutes

    // Prices must be effective TODAY (server tz Asia/Kolkata) so downstream
    // suites can generate deliveries for the same day. Compute the date in IST
    // explicitly (UTC today can be "yesterday" in IST and would fail
    // after_or_equal:today).
    const todayIST = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Kolkata',
    }).format(new Date());

    for (const ctx of CONTEXTS) {
      console.log(`\n===== [S05] ${ctx.label} =====`);

      // --- 1. Resolve owner + branch context ---
      const { token, headers } = await resolveTenantContext(request, API_BASE, ctx.ownerPhone, ctx.branchName);
      console.log(`🔐 [S05] Resolved tenant context (${ctx.branchName})`);

      const loggedOut = async (): Promise<void> => {
        await request.post(`${API_BASE}/auth/logout`, { headers: { Authorization: `Bearer ${token}` } }).catch(() => {});
      };

      try {
        // --- 2. find-or-create helpers (idempotent across re-runs) ---
        const apiList = async (endpoint: string): Promise<any[]> => {
          const res = await request.get(`${API_BASE}${endpoint}`, { headers });
          expect(res.status(), `${ctx.label}: GET ${endpoint}`).toBe(200);
          const body = await res.json();
          return body.data?.data ?? body.data ?? [];
        };

        const findOrCreate = async (endpoint: string, name: string, payload: any): Promise<string> => {
          const existing = (await apiList(endpoint)).find((item: any) => item.name === name);
          if (existing) return existing.id;
          const res = await request.post(`${API_BASE}${endpoint}`, { headers, data: payload });
          expect(res.status(), `${ctx.label}: POST ${endpoint} "${name}"`).toBe(201);
          const body = await res.json();
          expect(body).toHaveProperty('success', true);
          return body.data.id as string;
        };

        // --- 3. Create 2 brands (realistic dairy brands) ---
        console.log('🏷️  [S05] Ensuring brands exist...');
        const brandIds: Record<string, string> = {};
        for (const name of ctx.brands) {
          brandIds[name] = await findOrCreate('/brands', name, { name });
          console.log(`   ✅ Brand "${name}" (${brandIds[name]})`);
        }

        // --- 4. Create 2 categories (each linked to one brand) ---
        console.log('🗂️  [S05] Ensuring categories exist...');
        const categoryIds: Record<string, string> = {};
        for (const cat of ctx.categories) {
          categoryIds[cat.name] = await findOrCreate('/categories', cat.name, {
            name: cat.name,
            brand_ids: [brandIds[cat.brand]],
          });
          console.log(`   ✅ Category "${cat.name}" (${categoryIds[cat.name]})`);
        }

        // --- 5. Create 4 subcategories (2 per category) ---
        console.log('📂 [S05] Ensuring subcategories exist...');
        const subcategoryIds: Record<string, string> = {};
        for (const sub of ctx.subcategories) {
          subcategoryIds[sub.name] = await findOrCreate('/subcategories', sub.name, {
            category_id: categoryIds[sub.category],
            name: sub.name,
          });
          console.log(`   ✅ Subcategory "${sub.name}" (${subcategoryIds[sub.name]})`);
        }

        // --- 6. Create 4 products (one per subcategory, realistic dairy SKUs) ---
        console.log('🥛 [S05] Ensuring products exist...');
        const productIds: Record<string, string> = {};
        for (const product of ctx.products) {
          productIds[product.name] = await findOrCreate('/products', product.name, {
            subcategory_id: subcategoryIds[product.subcategory],
            name: product.name,
            content_unit: product.unit,
            content_quantity: product.qty,
            is_active: true,
          });
          console.log(`   ✅ Product "${product.name}" (${productIds[product.name]})`);
        }

        // --- 7. Set retail + wholesale prices on ALL products ---
        console.log(`💰 [S05] Setting prices (effective ${todayIST})...`);
        for (const product of ctx.products) {
          const id = productIds[product.name];
          for (const [priceType, price] of [['retail', product.retail], ['wholesale', product.wholesale]] as const) {
            const res = await request.post(`${API_BASE}/products/${id}/prices`, {
              headers,
              data: { price_type: priceType, price, effective_from: todayIST },
            });
            expect([200, 201], `${ctx.label}: set ${priceType} price on "${product.name}"`).toContain(res.status());
            const body = await res.json();
            expect(body).toHaveProperty('success', true);
            expect(Number(body.data.price)).toBe(price); // API returns string "350.00"
          }
          console.log(`   ✅ "${product.name}": retail ₹${product.retail}, wholesale ₹${product.wholesale}`);
        }

        // --- 8. Verify the product listing contains all 4 products ---
        console.log('📋 [S05] Verifying product listing...');
        const products = await apiList('/products');
        const productNames = products.map((p: any) => p.name);
        for (const product of ctx.products) {
          expect(productNames, `${ctx.label}: listing must contain ${product.name}`).toContain(product.name);
        }
        console.log(`   ✅ Listing contains all ${ctx.products.length} products`);

        // --- 9. Taxonomy summary responds in Branch Mode ---
        console.log('🧾 [S05] Verifying taxonomy summary (Branch Mode)...');
        const taxonomyRes = await request.get(`${API_BASE}/taxonomy/summary`, { headers });
        expect(taxonomyRes.status()).toBe(200);
        const taxonomyData = await taxonomyRes.json();
        expect(taxonomyData).toHaveProperty('success', true);
        expect(taxonomyData.data).toHaveProperty('mode', 'normal');
        console.log('   ✅ Taxonomy summary OK');

        console.log(`✅ [S05] ${ctx.label} COMPLETED SUCCESSFULLY ✅`);
      } finally {
        await loggedOut();
      }
    }

    console.log('\n✅ [S05] ALL 4 BRANCH CONTEXTS COMPLETED SUCCESSFULLY ✅');
  });
});