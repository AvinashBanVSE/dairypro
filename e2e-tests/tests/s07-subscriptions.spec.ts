import { test, expect } from '@playwright/test';

/**
 * S07: Subscriptions
 *
 * Purpose: Verify subscription CRUD, pause/resume, analytics, logs.
 *
 * Single API test (Business Owner 1, Main Branch):
 * 1. Fetch an S05 product (dependency check) and create a unique customer
 * 2. Create a morning subscription (postpaid, daily)
 * 3. Create an evening subscription (prepaid, daily) - same customer+product,
 *    DIFFERENT slot is allowed
 * 4. Duplicate rejection: same customer+product+slot -> 422
 * 5. Pause subscription -> success
 * 6. Resume subscription -> success
 * 7. Subscription logs -> success (pause/resume audited)
 * 8. Analytics endpoint -> success
 * 9. Expired endpoint -> success (responds)
 * 10. Subscription listing contains both subscriptions
 *
 * NOTE: The test creates its OWN customer (unique phone per run) so re-runs
 * never collide with the "duplicate subscription" rule.
 *
 * Duration: ~2 minutes
 * Dependencies: S05 (products), S06 (customers listing sanity)
 */

test.describe('S07 - Subscriptions', () => {
  const API_BASE = 'http://localhost:8000/api/v1';
  const OWNER_1 = { phone: '9000000001', password: 'Password@123' };

  test('Business Owner 1 creates and manages subscriptions (API)', async ({ request }) => {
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
    console.log(`🔐 [S07] Business Owner 1 logged in (business: ${businessId})`);

    try {
      // --- 2. Dependency check: an S05 product must exist ---
      console.log('🔍 [S07] Verifying an S05 product exists...');
      const productRes = await request.get(`${API_BASE}/products?search=E2E%20S05%20Product%201`, { headers });
      expect(productRes.status()).toBe(200);
      const productData = await productRes.json();
      const products = (productData.data?.data ?? productData.data ?? []) as any[];
      expect(products.length).toBeGreaterThan(0);
      const product = products[0];
      expect(product).toHaveProperty('id');
      console.log(`✅ Found product: ${product.name} (${product.id})`);

      // --- 2b. Dependency check: an S06 customer must exist ---
      console.log('🔍 [S07] Verifying an S06 customer exists...');
      const customerRes = await request.get(`${API_BASE}/customers?search=E2E%20S06%20Customer%201`, { headers });
      expect(customerRes.status()).toBe(200);
      const customerData = await customerRes.json();
      const customers = (customerData.data?.data ?? customerData.data ?? []) as any[];
      expect(customers.length).toBeGreaterThan(0);
      console.log(`✅ Found S06 customer: ${customers[0].name}`);

      // --- 2c. Create a unique customer for this suite ---
      const suffix = Date.now().toString().slice(-6);
      const phone = `9130${suffix}`;
      const newCustomerName = `E2E S07 Subscriber ${suffix}`;
      console.log(`👤 [S07] Creating subscription customer "${newCustomerName}" (${phone})...`);
      const newCustomerRes = await request.post(`${API_BASE}/customers`, {
        headers,
        data: {
          name: newCustomerName,
          phone,
          address: 'S07 Subscription Customer Address',
          customer_type: 'retail'
        }
      });
      expect(newCustomerRes.status()).toBe(201);
      const newCustomerData = await newCustomerRes.json();
      const customerId = newCustomerData.data.id as string;
      console.log(`✅ Subscription customer created (id: ${customerId})`);

      // --- 3. Create subscription 1 (morning, postpaid, daily) ---
      const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().split('T')[0];
      console.log(`🗓️  [S07] Creating morning subscription (start ${tomorrow})...`);
      const sub1Res = await request.post(`${API_BASE}/subscriptions`, {
        headers,
        data: {
          customer_id: customerId,
          product_variant_id: product.id,
          package_quantity: 1,
          billing_type: 'postpaid',
          delivery_schedule_type: 'daily',
          delivery_slot: 'morning',
          price_type: 'retail',
          start_date: tomorrow
        }
      });
      expect(sub1Res.status()).toBe(201);
      const sub1Data = await sub1Res.json();
      expect(sub1Data).toHaveProperty('success', true);
      expect(sub1Data.data).toHaveProperty('id');
      expect(sub1Data.data).toHaveProperty('delivery_slot', 'morning');
      const sub1Id = sub1Data.data.id as string;
      console.log(`✅ Morning subscription created (id: ${sub1Id})`);

      // --- 4. Create subscription 2 (evening, prepaid, daily) - allowed ---
      console.log('🗓️  [S07] Creating evening subscription (same customer+product, different slot)...');
      const sub2Res = await request.post(`${API_BASE}/subscriptions`, {
        headers,
        data: {
          customer_id: customerId,
          product_variant_id: product.id,
          package_quantity: 1,
          billing_type: 'prepaid',
          delivery_schedule_type: 'daily',
          delivery_slot: 'evening',
          price_type: 'retail',
          start_date: tomorrow
        }
      });
      expect(sub2Res.status()).toBe(201);
      const sub2Data = await sub2Res.json();
      expect(sub2Data).toHaveProperty('success', true);
      const sub2Id = sub2Data.data.id as string;
      console.log(`✅ Evening subscription created (id: ${sub2Id})`);

      // --- 5. Duplicate rejection: same customer+product+slot -> 422 ---
      console.log('🔒 [S07] Verifying duplicate subscription is rejected...');
      const dupRes = await request.post(`${API_BASE}/subscriptions`, {
        headers,
        data: {
          customer_id: customerId,
          product_variant_id: product.id,
          package_quantity: 1,
          billing_type: 'postpaid',
          delivery_schedule_type: 'daily',
          delivery_slot: 'morning',
          price_type: 'retail',
          start_date: tomorrow
        }
      });
      expect(dupRes.status()).toBe(422);
      const dupData = await dupRes.json();
      expect(dupData).toHaveProperty('errors');
      expect(dupData.errors).toHaveProperty('subscription');
      console.log('✅ Duplicate subscription correctly rejected with 422');

      // --- 6. Pause subscription 1 ---
      console.log('⏸️  [S07] Pausing morning subscription...');
      const pauseRes = await request.put(`${API_BASE}/subscriptions/${sub1Id}/pause`, {
        headers,
        data: { pause_start_date: tomorrow }
      });
      expect(pauseRes.status()).toBe(200);
      const pauseData = await pauseRes.json();
      expect(pauseData).toHaveProperty('success', true);
      expect(pauseData).toHaveProperty('message', 'Subscription paused successfully');
      console.log('✅ Subscription paused');

      // --- 7. Resume subscription 1 ---
      console.log('▶️  [S07] Resuming morning subscription...');
      const resumeRes = await request.put(`${API_BASE}/subscriptions/${sub1Id}/resume`, { headers });
      expect(resumeRes.status()).toBe(200);
      const resumeData = await resumeRes.json();
      expect(resumeData).toHaveProperty('success', true);
      expect(resumeData).toHaveProperty('message', 'Subscription resumed successfully');
      console.log('✅ Subscription resumed');

      // --- 8. Subscription logs (pause/resume audited) ---
      console.log('📜 [S07] Reading subscription logs...');
      const logsRes = await request.get(`${API_BASE}/subscriptions/${sub1Id}/logs`, { headers });
      expect(logsRes.status()).toBe(200);
      const logsData = await logsRes.json();
      expect(logsData).toHaveProperty('success', true);
      console.log('✅ Subscription logs retrieved');

      // --- 9. Analytics ---
      console.log('📊 [S07] Reading subscription analytics...');
      const analyticsRes = await request.get(`${API_BASE}/subscriptions/analytics`, { headers });
      expect(analyticsRes.status()).toBe(200);
      const analyticsData = await analyticsRes.json();
      expect(analyticsData).toHaveProperty('success', true);
      console.log('✅ Subscription analytics retrieved');

      // --- 10. Expired endpoint responds ---
      console.log('⏰ [S07] Checking expired-subscriptions endpoint...');
      const expiredRes = await request.get(`${API_BASE}/subscriptions/expired`, { headers });
      expect(expiredRes.status()).toBe(200);
      const expiredData = await expiredRes.json();
      expect(expiredData).toHaveProperty('success', true);
      console.log('✅ Expired endpoint responds');

      // --- 11. Listing contains both subscriptions ---
      console.log('📋 [S07] Verifying subscription listing...');
      const listRes = await request.get(`${API_BASE}/subscriptions`, { headers });
      expect(listRes.status()).toBe(200);
      const listData = await listRes.json();
      expect(listData).toHaveProperty('success', true);
      const subs = (listData.data?.data ?? listData.data ?? []) as any[];
      const subIds = subs.map((s: any) => s.id);
      expect(subIds).toContain(sub1Id);
      expect(subIds).toContain(sub2Id);
      console.log(`✅ Listing contains both subscriptions (total: ${subIds.length})`);

      console.log('\n✅ [S07] ALL SUBSCRIPTION STEPS COMPLETED SUCCESSFULLY ✅');
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });
});
