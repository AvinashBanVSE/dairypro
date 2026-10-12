import { test, expect } from '@playwright/test';

/**
 * S05: Taxonomy & Products
 *
 * Purpose: Verify brands, categories, subcategories, products, prices.
 *
 * Single API test (Business Owner 1, Main Branch):
 * 1. Create 2 brands
 * 2. Create 2 categories (one per brand)
 * 3. Create 4 subcategories (2 per category)
 * 4. Create 4 products (one per subcategory)
 * 5. Set retail + wholesale prices
 * 6. Verify product listing shows the created products
 * 7. Verify taxonomy summary responds in Branch Mode
 *
 * NOTE: Business owners MUST send X-Business-Context AND X-Branch-Context
 * headers for every create operation (getBranchId returns NULL otherwise).
 * NOTE: effective_from for prices is set to TOMORROW (UTC) so it is never
 * "in the past" relative to the server's Asia/Kolkata timezone.
 *
 * Duration: ~3 minutes
 * Dependencies: S03, S04
 */

test.describe('S05 - Taxonomy & Products', () => {
  const API_BASE = 'http://localhost:8000/api/v1';
  const OWNER_1 = { phone: '9000000001', password: 'Password@123' };

  test('Business Owner 1 creates taxonomy, products and prices (API)', async ({ request }) => {
    test.setTimeout(180000); // 3 minutes

    // --- 1. Login as Business Owner 1 ---
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: OWNER_1.phone, password: OWNER_1.password }
    });
    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    const token = loginData.data.token as string;
    const businessId = loginData.data.user.business?.id as string;
    const branchId = loginData.data.user.branch?.id as string;
    expect(businessId, 'Business Owner 1 must belong to a business (run S03 first)').toBeTruthy();
    expect(branchId, 'Business Owner 1 must have a branch (run S03 first)').toBeTruthy();

    const headers = {
      Authorization: `Bearer ${token}`,
      'X-Business-Context': businessId,
      'X-Branch-Context': branchId
    };
    console.log(`🔐 [S05] Business Owner 1 logged in (business: ${businessId}, branch: ${branchId})`);

    // Unique suffix per run so retries never collide with leftover data
    const suffix = Date.now().toString().slice(-6);
    const p = (base: string) => `${base} ${suffix}`;

    try {
      // --- 2. Create 2 brands ---
      const brandNames = [p('E2E S05 Brand A'), p('E2E S05 Brand B')];
      const brandIds: string[] = [];
      for (const name of brandNames) {
        console.log(`🏷️  [S05] Creating brand "${name}"...`);
        const res = await request.post(`${API_BASE}/brands`, { headers, data: { name } });
        expect(res.status()).toBe(201);
        const data = await res.json();
        expect(data).toHaveProperty('success', true);
        expect(data.data).toHaveProperty('name', name);
        brandIds.push(data.data.id as string);
      }
      console.log(`✅ Brands created: ${brandIds.join(', ')}`);

      // --- 3. Create 2 categories (each linked to one brand) ---
      const categoryIds: string[] = [];
      for (let i = 0; i < 2; i++) {
        const name = p(`E2E S05 Category ${i + 1}`);
        console.log(`🗂️  [S05] Creating category "${name}"...`);
        const res = await request.post(`${API_BASE}/categories`, {
          headers,
          data: { name, brand_ids: [brandIds[i]] }
        });
        expect(res.status()).toBe(201);
        const data = await res.json();
        expect(data).toHaveProperty('success', true);
        expect(data.data).toHaveProperty('name', name);
        categoryIds.push(data.data.id as string);
      }
      console.log(`✅ Categories created: ${categoryIds.join(', ')}`);

      // --- 4. Create 4 subcategories (2 per category) ---
      const subcategoryIds: string[] = [];
      for (let c = 0; c < 2; c++) {
        for (let s = 1; s <= 2; s++) {
          const name = p(`E2E S05 SubCategory ${c + 1}.${s}`);
          console.log(`📂 [S05] Creating subcategory "${name}"...`);
          const res = await request.post(`${API_BASE}/subcategories`, {
            headers,
            data: { category_id: categoryIds[c], name }
          });
          expect(res.status()).toBe(201);
          const data = await res.json();
          expect(data).toHaveProperty('success', true);
          expect(data.data).toHaveProperty('name', name);
          subcategoryIds.push(data.data.id as string);
        }
      }
      console.log(`✅ Subcategories created: ${subcategoryIds.join(', ')}`);

      // --- 5. Create 4 products (one per subcategory) ---
      const productIds: string[] = [];
      for (let i = 0; i < 4; i++) {
        const name = p(`E2E S05 Product ${i + 1}`);
        console.log(`🥛 [S05] Creating product "${name}"...`);
        const res = await request.post(`${API_BASE}/products`, {
          headers,
          data: {
            subcategory_id: subcategoryIds[i],
            name,
            content_unit: 'liter',
            content_quantity: 1,
            is_active: true
          }
        });
        expect(res.status()).toBe(201);
        const data = await res.json();
        expect(data).toHaveProperty('success', true);
        expect(data.data).toHaveProperty('name', name);
        expect(data.data).toHaveProperty('sku');
        productIds.push(data.data.id as string);
      }
      console.log(`✅ Products created: ${productIds.join(', ')}`);

      // --- 6. Set retail + wholesale prices on product 1 ---
      const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().split('T')[0];
      console.log(`💰 [S05] Setting retail + wholesale prices on product 1 (effective ${tomorrow})...`);
      const retailRes = await request.post(`${API_BASE}/products/${productIds[0]}/prices`, {
        headers,
        data: { price_type: 'retail', price: 50.0, effective_from: tomorrow }
      });
      expect(retailRes.status()).toBe(201);
      const retailData = await retailRes.json();
      expect(retailData).toHaveProperty('success', true);
      expect(Number(retailData.data.price)).toBe(50); // API returns string "50.00"

      const wholesaleRes = await request.post(`${API_BASE}/products/${productIds[0]}/prices`, {
        headers,
        data: { price_type: 'wholesale', price: 45.0, effective_from: tomorrow }
      });
      expect(wholesaleRes.status()).toBe(201);
      const wholesaleData = await wholesaleRes.json();
      expect(wholesaleData).toHaveProperty('success', true);
      expect(Number(wholesaleData.data.price)).toBe(45); // API returns string "45.00"
      console.log('✅ Prices set');

      // --- 7. Verify the product listing contains all 4 products ---
      console.log('📋 [S05] Verifying product listing...');
      const listRes = await request.get(`${API_BASE}/products`, { headers });
      expect(listRes.status()).toBe(200);
      const listData = await listRes.json();
      expect(listData).toHaveProperty('success', true);
      const products = (listData.data?.data ?? listData.data ?? []) as any[];
      const productNames = products.map((p: any) => p.name);
      for (let i = 1; i <= 4; i++) {
        expect(productNames).toContain(p(`E2E S05 Product ${i}`));
      }
      console.log(`✅ Product listing contains: ${productNames.join(', ')}`);

      // --- 8. Taxonomy summary responds in Branch Mode ---
      console.log('🧾 [S05] Verifying taxonomy summary (Branch Mode)...');
      const taxonomyRes = await request.get(`${API_BASE}/taxonomy/summary`, { headers });
      expect(taxonomyRes.status()).toBe(200);
      const taxonomyData = await taxonomyRes.json();
      expect(taxonomyData).toHaveProperty('success', true);
      expect(taxonomyData.data).toHaveProperty('mode', 'normal');
      console.log('✅ Taxonomy summary OK');

      console.log('\n✅ [S05] ALL TAXONOMY & PRODUCT STEPS COMPLETED SUCCESSFULLY ✅');
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });
});
