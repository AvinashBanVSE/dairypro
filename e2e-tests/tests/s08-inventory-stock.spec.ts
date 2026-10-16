import { test, expect } from '@playwright/test';
import { resolveTenantContext } from '../utils/tenant-context';

/**
 * S08: Inventory & Stock
 *
 * Purpose: Verify stock management, movements, alerts, dashboard, report
 * across ALL 4 branch contexts (2 businesses × 2 branches). Every branch
 * carries stock for its own realistic SKU so the delivery suites can consume
 * stock anywhere.
 *
 * Per context:
 * 1. Dependency check: an S05 product exists (searched by realistic name)
 * 2. Add stock (100 packages, purchase)
 * 3. Verify the product appears in the inventory listing (package_count)
 * 4. Adjust stock upward (+10)
 * 5. Adjust stock downward (-5)
 * 6. Stock movements history
 * 7. Alerts endpoint
 * 8. Dashboard endpoint
 * 9. Report endpoint (with from_date/to_date)
 *
 * NOTE: Inventory index items expose `package_count` (not `stock`/`current_stock`).
 * NOTE: /inventory/report requires from_date and to_date — both are provided.
 *
 * Duration: ~6 minutes
 * Dependencies: S05 (products)
 */

const CONTEXTS = [
  {
    label: 'B1 Main (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Main Branch',
    productName: 'Amul Pure Cow Ghee 500g',
  },
  {
    label: 'B1 Branch 2 (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Branch 2',
    productName: 'Amul Fresh Paneer 200g',
  },
  {
    label: 'B2 Main (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Main Branch',
    productName: 'Heritage Chocolate Milk 200ml',
  },
  {
    label: 'B2 Branch 2 (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Branch 2',
    productName: 'Nandini Cheese Slices 200g',
  },
];

test.describe('S08 - Inventory & Stock', () => {
  const API_BASE = 'http://localhost:8010/api/v1';

  test('Inventory and stock are managed in all 4 branch contexts (API)', async ({ request }) => {
    test.setTimeout(600000); // 10 minutes

    for (const ctx of CONTEXTS) {
      console.log(`\n===== [S08] ${ctx.label} =====`);

      // --- 1. Resolve owner + branch context ---
      const { token, headers } = await resolveTenantContext(request, API_BASE, ctx.ownerPhone, ctx.branchName);
      console.log(`🔐 [S08] Resolved tenant context (${ctx.branchName})`);

      const loggedOut = async (): Promise<void> => {
        await request.post(`${API_BASE}/auth/logout`, { headers: { Authorization: `Bearer ${token}` } }).catch(() => {});
      };

      try {
        // --- 2. Dependency check: an S05 product must exist ---
        console.log('🔍 [S08] Verifying an S05 product exists...');
        const productRes = await request.get(`${API_BASE}/products?search=${encodeURIComponent(ctx.productName)}`, { headers });
        expect(productRes.status()).toBe(200);
        const productData = await productRes.json();
        const products = (productData.data?.data ?? productData.data ?? []) as any[];
        expect(products.length, `${ctx.label}: S05 product "${ctx.productName}" not found — run S05 first`).toBeGreaterThan(0);
        const product = products[0];
        expect(product).toHaveProperty('id');
        console.log(`   ✅ Found product: ${product.name} (${product.id})`);

        // --- 3. Add stock (100 packages, purchase) ---
        console.log('📦 [S08] Adding 100 packages of stock...');
        const addRes = await request.post(`${API_BASE}/inventory/add-stock`, {
          headers,
          data: {
            product_variant_id: product.id,
            quantity: 100,
            movement_type: 'purchase',
            reason: 'Opening stock from supplier invoice',
          },
        });
        expect(addRes.status()).toBe(200);
        const addData = await addRes.json();
        expect(addData).toHaveProperty('success', true);
        expect(addData).toHaveProperty('message', 'Stock added successfully');
        console.log('   ✅ Stock added');

        // --- 4. Verify the product appears in the inventory listing ---
        console.log('📋 [S08] Verifying inventory listing contains the product...');
        const listRes = await request.get(`${API_BASE}/inventory?product_variant_id=${product.id}`, { headers });
        expect(listRes.status()).toBe(200);
        const listData = await listRes.json();
        expect(listData).toHaveProperty('success', true);
        const stockLevels = listData.data as any[];
        expect(stockLevels.length).toBeGreaterThan(0);
        expect(stockLevels[0]).toHaveProperty('product_variant_id', product.id);
        // Index items expose package_count (not stock / current_stock)
        const currentStock = Number(stockLevels[0].package_count ?? 0);
        expect(currentStock).toBeGreaterThanOrEqual(100);
        console.log(`   ✅ Inventory shows ${currentStock} packages for the product`);

        // --- 5. Adjust stock upward (+10) ---
        console.log('📈 [S08] Adjusting stock +10...');
        const upRes = await request.post(`${API_BASE}/inventory/adjust-stock`, {
          headers,
          data: {
            product_variant_id: product.id,
            adjustment_quantity: 10,
            reason: 'Stock count correction (overage)',
          },
        });
        expect(upRes.status()).toBe(200);
        const upData = await upRes.json();
        expect(upData).toHaveProperty('success', true);
        expect(upData.message).toContain('increased by 10');
        console.log('   ✅ Stock increased');

        // --- 6. Adjust stock downward (-5) ---
        console.log('📉 [S08] Adjusting stock -5...');
        const downRes = await request.post(`${API_BASE}/inventory/adjust-stock`, {
          headers,
          data: {
            product_variant_id: product.id,
            adjustment_quantity: -5,
            reason: 'Damaged stock written off',
          },
        });
        expect(downRes.status()).toBe(200);
        const downData = await downRes.json();
        expect(downData).toHaveProperty('success', true);
        expect(downData.message).toContain('decreased by 5');
        console.log('   ✅ Stock decreased');

        // --- 7. Stock movements history ---
        console.log('📜 [S08] Reading stock movements...');
        const movementsRes = await request.get(`${API_BASE}/inventory/movements?product_variant_id=${product.id}`, { headers });
        expect(movementsRes.status()).toBe(200);
        const movementsData = await movementsRes.json();
        expect(movementsData).toHaveProperty('success', true);
        expect(movementsData.data).toHaveProperty('movements');
        expect(movementsData.data.movements.length).toBeGreaterThanOrEqual(3);
        console.log(`   ✅ Movements history has ${movementsData.data.movements.length} entries`);

        // --- 8. Alerts endpoint responds ---
        console.log('⚠️  [S08] Reading inventory alerts...');
        const alertsRes = await request.get(`${API_BASE}/inventory/alerts`, { headers });
        expect(alertsRes.status()).toBe(200);
        const alertsData = await alertsRes.json();
        expect(alertsData).toHaveProperty('success', true);
        console.log('   ✅ Alerts endpoint responds');

        // --- 9. Dashboard endpoint responds ---
        console.log('📊 [S08] Reading inventory dashboard...');
        const dashboardRes = await request.get(`${API_BASE}/inventory/dashboard`, { headers });
        expect(dashboardRes.status()).toBe(200);
        const dashboardData = await dashboardRes.json();
        expect(dashboardData).toHaveProperty('success', true);
        console.log('   ✅ Dashboard endpoint responds');

        // --- 10. Report endpoint (from_date/to_date are required) ---
        console.log('🗒️  [S08] Reading inventory report (last 30 days)...');
        const fromDate = new Date(Date.now() - 30 * 24 * 60 * 60 * 1000).toISOString().split('T')[0];
        const toDate = new Date().toISOString().split('T')[0];
        const reportRes = await request.get(`${API_BASE}/inventory/report?from_date=${fromDate}&to_date=${toDate}`, { headers });
        expect(reportRes.status()).toBe(200);
        const reportData = await reportRes.json();
        expect(reportData).toHaveProperty('success', true);
        expect(reportData.data).toHaveProperty('period');
        expect(reportData.data).toHaveProperty('summary');
        console.log('   ✅ Report endpoint responds');

        console.log(`✅ [S08] ${ctx.label} COMPLETED SUCCESSFULLY ✅`);
      } finally {
        await loggedOut();
      }
    }

    console.log('\n✅ [S08] ALL 4 BRANCH CONTEXTS COMPLETED SUCCESSFULLY ✅');
  });
});