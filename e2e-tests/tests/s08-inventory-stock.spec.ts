import { test, expect } from '@playwright/test';

/**
 * S08: Inventory & Stock
 *
 * Purpose: Verify stock management, movements, alerts, dashboard, report.
 *
 * Single API test (Business Owner 1, Main Branch):
 * 1. Fetch an S05 product (dependency check)
 * 2. Add stock (100 packages, purchase) -> success
 * 3. Verify the product appears in the inventory listing
 * 4. Adjust stock upward (+10) -> success
 * 5. Adjust stock downward (-5) -> success
 * 6. Stock movements history -> success
 * 7. Alerts endpoint -> success (responds)
 * 8. Dashboard endpoint -> success
 * 9. Report endpoint -> success
 *
 * Duration: ~2 minutes
 * Dependencies: S05 (products)
 */

test.describe('S08 - Inventory & Stock', () => {
  const API_BASE = 'http://localhost:8000/api/v1';
  const OWNER_1 = { phone: '9000000001', password: 'Password@123' };

  test('Business Owner 1 manages inventory and stock (API)', async ({ request }) => {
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
    console.log(`🔐 [S08] Business Owner 1 logged in (business: ${businessId})`);

    try {
      // --- 2. Dependency check: an S05 product must exist ---
      console.log('🔍 [S08] Verifying an S05 product exists...');
      const productRes = await request.get(`${API_BASE}/products?search=E2E%20S05%20Product%201`, { headers });
      expect(productRes.status()).toBe(200);
      const productData = await productRes.json();
      const products = (productData.data?.data ?? productData.data ?? []) as any[];
      expect(products.length).toBeGreaterThan(0);
      const product = products[0];
      expect(product).toHaveProperty('id');
      console.log(`✅ Found product: ${product.name} (${product.id})`);

      // --- 3. Add stock (100 packages, purchase) ---
      console.log('📦 [S08] Adding 100 packages of stock...');
      const addRes = await request.post(`${API_BASE}/inventory/add-stock`, {
        headers,
        data: {
          product_variant_id: product.id,
          quantity: 100,
          movement_type: 'purchase',
          reason: 'E2E S08 initial stock'
        }
      });
      expect(addRes.status()).toBe(200);
      const addData = await addRes.json();
      expect(addData).toHaveProperty('success', true);
      expect(addData).toHaveProperty('message', 'Stock added successfully');
      console.log('✅ Stock added');

      // --- 4. Verify the product appears in the inventory listing ---
      console.log('📋 [S08] Verifying inventory listing contains the product...');
      const listRes = await request.get(`${API_BASE}/inventory?product_variant_id=${product.id}`, { headers });
      expect(listRes.status()).toBe(200);
      const listData = await listRes.json();
      expect(listData).toHaveProperty('success', true);
      const stockLevels = listData.data as any[];
      expect(stockLevels.length).toBeGreaterThan(0);
      expect(stockLevels[0]).toHaveProperty('product_variant_id', product.id);
      const currentStock = Number(stockLevels[0].stock ?? stockLevels[0].current_stock ?? 0);
      expect(currentStock).toBeGreaterThanOrEqual(100);
      console.log(`✅ Inventory shows ${currentStock} packages for the product`);

      // --- 5. Adjust stock upward (+10) ---
      console.log('📈 [S08] Adjusting stock +10...');
      const upRes = await request.post(`${API_BASE}/inventory/adjust-stock`, {
        headers,
        data: {
          product_variant_id: product.id,
          adjustment_quantity: 10,
          reason: 'E2E S08 stock increase'
        }
      });
      expect(upRes.status()).toBe(200);
      const upData = await upRes.json();
      expect(upData).toHaveProperty('success', true);
      expect(upData.message).toContain('increased by 10');
      console.log('✅ Stock increased');

      // --- 6. Adjust stock downward (-5) ---
      console.log('📉 [S08] Adjusting stock -5...');
      const downRes = await request.post(`${API_BASE}/inventory/adjust-stock`, {
        headers,
        data: {
          product_variant_id: product.id,
          adjustment_quantity: -5,
          reason: 'E2E S08 stock decrease'
        }
      });
      expect(downRes.status()).toBe(200);
      const downData = await downRes.json();
      expect(downData).toHaveProperty('success', true);
      expect(downData.message).toContain('decreased by 5');
      console.log('✅ Stock decreased');

      // --- 7. Stock movements history ---
      console.log('📜 [S08] Reading stock movements...');
      const movementsRes = await request.get(`${API_BASE}/inventory/movements?product_variant_id=${product.id}`, { headers });
      expect(movementsRes.status()).toBe(200);
      const movementsData = await movementsRes.json();
      expect(movementsData).toHaveProperty('success', true);
      expect(movementsData.data).toHaveProperty('movements');
      expect(movementsData.data.movements.length).toBeGreaterThanOrEqual(3);
      console.log(`✅ Movements history has ${movementsData.data.movements.length} entries`);

      // --- 8. Alerts endpoint responds ---
      console.log('⚠️  [S08] Reading inventory alerts...');
      const alertsRes = await request.get(`${API_BASE}/inventory/alerts`, { headers });
      expect(alertsRes.status()).toBe(200);
      const alertsData = await alertsRes.json();
      expect(alertsData).toHaveProperty('success', true);
      console.log('✅ Alerts endpoint responds');

      // --- 9. Dashboard endpoint responds ---
      console.log('📊 [S08] Reading inventory dashboard...');
      const dashboardRes = await request.get(`${API_BASE}/inventory/dashboard`, { headers });
      expect(dashboardRes.status()).toBe(200);
      const dashboardData = await dashboardRes.json();
      expect(dashboardData).toHaveProperty('success', true);
      console.log('✅ Dashboard endpoint responds');

      // --- 10. Report endpoint responds ---
      console.log('🗒️  [S08] Reading inventory report...');
      const reportRes = await request.get(`${API_BASE}/inventory/report`, { headers });
      expect(reportRes.status()).toBe(200);
      const reportData = await reportRes.json();
      expect(reportData).toHaveProperty('success', true);
      console.log('✅ Report endpoint responds');

      console.log('\n✅ [S08] ALL INVENTORY & STOCK STEPS COMPLETED SUCCESSFULLY ✅');
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });
});
