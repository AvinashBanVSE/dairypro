import { test, expect } from '@playwright/test';
import { resolveTenantContext } from '../utils/tenant-context';

/**
 * S07: Subscriptions
 *
 * Purpose: Verify subscription CRUD, pause/resume, analytics, logs across
 * ALL 4 branch contexts (2 businesses × 2 branches). Every branch carries its
 * own subscriber base so downstream delivery suites can operate anywhere.
 *
 * Per context:
 * 1. Dependency check: an S05 product exists (searched by realistic name)
 * 2. Dependency check: an S06 customer exists
 * 3. Create/reuse a unique subscription customer (idempotent by phone)
 * 4. Create a morning subscription (postpaid, daily, retail)
 * 5. Create an evening subscription (prepaid, daily) — same customer+product,
 *    DIFFERENT slot is allowed
 * 6. Duplicate rejection: same customer+product+slot -> 422
 * 7. Pause subscription -> success (idempotent)
 * 8. Resume subscription -> success (idempotent)
 * 9. Subscription logs -> success (pause/resume audited)
 * 10. Analytics endpoint -> success
 * 11. Expired endpoint -> success (responds)
 * 12. Subscription listing contains both subscriptions
 *
 * Idempotency: if the same customer/slot already exists (re-run / retry), the
 * subscription is reused instead of recreated, so duplicate-subscription rules
 * never fire spuriously.
 *
 * Duration: ~6 minutes
 * Dependencies: S05 (products), S06 (customers)
 */

const CONTEXTS = [
  {
    label: 'B1 Main (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Main Branch',
    productName: 'Amul Pure Cow Ghee 500g',
    customerSearch: 'Vitthal%20Patil',
    subscriber: {
      name: 'Vikram Patil',
      phone: '9131100001',
      address: 'Flat 3, Trimurti Apartments, Koregaon Park, Pune, Maharashtra 411001',
    },
  },
  {
    label: 'B1 Branch 2 (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Branch 2',
    productName: 'Amul Fresh Paneer 200g',
    customerSearch: 'Sagar%20Pawar',
    subscriber: {
      name: 'Rohan Pawar',
      phone: '9131200001',
      address: 'Flat 9, Baner Road, Pune, Maharashtra 411045',
    },
  },
  {
    label: 'B2 Main (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Main Branch',
    productName: 'Heritage Chocolate Milk 200ml',
    customerSearch: 'Kiran%20Deshmukh',
    subscriber: {
      name: 'Ajit Deshmukh',
      phone: '9131300001',
      address: '18, College Road, Nashik, Maharashtra 422005',
    },
  },
  {
    label: 'B2 Branch 2 (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Branch 2',
    productName: 'Nandini Cheese Slices 200g',
    customerSearch: 'Mahesh%20Borse',
    subscriber: {
      name: 'Sachin Borse',
      phone: '9131400001',
      address: 'Flat 4, Dwarka, Nashik, Maharashtra 422011',
    },
  },
];

test.describe('S07 - Subscriptions', () => {
  const API_BASE = 'http://localhost:8000/api/v1';

  test('Subscriptions are created and managed in all 4 branch contexts (API)', async ({ request }) => {
    test.setTimeout(600000); // 10 minutes

    const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().split('T')[0];

    for (const ctx of CONTEXTS) {
      console.log(`\n===== [S07] ${ctx.label} =====`);

      // --- 1. Resolve owner + branch context ---
      const { token, headers } = await resolveTenantContext(request, API_BASE, ctx.ownerPhone, ctx.branchName);
      console.log(`🔐 [S07] Resolved tenant context (${ctx.branchName})`);

      const loggedOut = async (): Promise<void> => {
        await request.post(`${API_BASE}/auth/logout`, { headers: { Authorization: `Bearer ${token}` } }).catch(() => {});
      };

      try {
        // --- 2. Dependency check: an S05 product must exist ---
        console.log('🔍 [S07] Verifying an S05 product exists...');
        const productRes = await request.get(`${API_BASE}/products?search=${encodeURIComponent(ctx.productName)}`, { headers });
        expect(productRes.status()).toBe(200);
        const productData = await productRes.json();
        const products = (productData.data?.data ?? productData.data ?? []) as any[];
        expect(products.length, `${ctx.label}: S05 product "${ctx.productName}" not found — run S05 first`).toBeGreaterThan(0);
        const product = products[0];
        expect(product).toHaveProperty('id');
        console.log(`   ✅ Found product: ${product.name} (${product.id})`);

        // --- 3. Dependency check: an S06 customer must exist ---
        console.log('🔍 [S07] Verifying an S06 customer exists...');
        const customerRes = await request.get(`${API_BASE}/customers?search=${ctx.customerSearch}`, { headers });
        expect(customerRes.status()).toBe(200);
        const customerData = await customerRes.json();
        const customers = (customerData.data?.data ?? customerData.data ?? []) as any[];
        expect(customers.length, `${ctx.label}: S06 customer not found — run S06 first`).toBeGreaterThan(0);
        console.log(`   ✅ Found S06 customer: ${customers[0].name}`);

        // --- 4. Create/reuse the subscription customer (idempotent by phone) ---
        console.log(`👤 [S07] Ensuring subscription customer "${ctx.subscriber.name}"...`);
        const checkCustomerRes = await request.post(`${API_BASE}/customers/check-phone`, {
          headers,
          data: { phone: ctx.subscriber.phone },
        });
        expect(checkCustomerRes.status()).toBe(200);
        const checkCustomerBody = await checkCustomerRes.json();
        let customerId: string;
        if (checkCustomerBody.data.exists) {
          customerId = checkCustomerBody.data.customer_id as string;
          console.log(`   ✅ Subscription customer already exists (${customerId})`);
        } else {
          const newCustomerRes = await request.post(`${API_BASE}/customers`, {
            headers,
            data: {
              name: ctx.subscriber.name,
              phone: ctx.subscriber.phone,
              address: ctx.subscriber.address,
              customer_type: 'retail',
            },
          });
          expect(newCustomerRes.status()).toBe(201);
          const newCustomerData = await newCustomerRes.json();
          customerId = newCustomerData.data.id as string;
          console.log(`   ✅ Subscription customer created (${customerId})`);
        }

        // --- 5. find-or-create subscription helper ---
        const findOrCreateSubscription = async (billingType: string, slot: string): Promise<string> => {
          const listRes = await request.get(`${API_BASE}/subscriptions?customer_id=${customerId}`, { headers });
          expect(listRes.status()).toBe(200);
          const listBody = await listRes.json();
          const subs = (listBody.data?.data ?? listBody.data ?? []) as any[];
          const existing = subs.find((s: any) => s.product_variant_id === product.id && s.delivery_slot === slot);
          if (existing) return existing.id as string;

          const res = await request.post(`${API_BASE}/subscriptions`, {
            headers,
            data: {
              customer_id: customerId,
              product_variant_id: product.id,
              package_quantity: 1,
              billing_type: billingType,
              delivery_schedule_type: 'daily',
              delivery_slot: slot,
              price_type: 'retail',
              start_date: tomorrow,
            },
          });
          expect(res.status(), `${ctx.label}: create ${slot} subscription`).toBe(201);
          const body = await res.json();
          expect(body).toHaveProperty('success', true);
          return body.data.id as string;
        };

        // --- 6. Morning subscription (postpaid, daily) ---
        console.log('🗓️  [S07] Ensuring morning subscription (postpaid)...');
        const sub1Id = await findOrCreateSubscription('postpaid', 'morning');
        console.log(`   ✅ Morning subscription (${sub1Id})`);

        // --- 7. Evening subscription (prepaid, daily) — different slot allowed ---
        console.log('🗓️  [S07] Ensuring evening subscription (prepaid)...');
        const sub2Id = await findOrCreateSubscription('prepaid', 'evening');
        console.log(`   ✅ Evening subscription (${sub2Id})`);

        // --- 8. Duplicate rejection: same customer+product+slot -> 422 ---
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
            start_date: tomorrow,
          },
        });
        expect(dupRes.status()).toBe(422);
        const dupData = await dupRes.json();
        expect(dupData).toHaveProperty('errors');
        expect(dupData.errors).toHaveProperty('subscription');
        console.log('   ✅ Duplicate subscription correctly rejected with 422');

        // --- 9. Pause + resume morning subscription (both idempotent) ---
        console.log('⏸️  [S07] Pausing morning subscription...');
        const pauseRes = await request.put(`${API_BASE}/subscriptions/${sub1Id}/pause`, {
          headers,
          data: { pause_start_date: tomorrow },
        });
        expect(pauseRes.status()).toBe(200);
        const pauseData = await pauseRes.json();
        expect(pauseData).toHaveProperty('message', 'Subscription paused successfully');

        console.log('▶️  [S07] Resuming morning subscription...');
        const resumeRes = await request.put(`${API_BASE}/subscriptions/${sub1Id}/resume`, { headers });
        expect(resumeRes.status()).toBe(200);
        const resumeData = await resumeRes.json();
        expect(resumeData).toHaveProperty('message', 'Subscription resumed successfully');
        console.log('   ✅ Pause/resume OK');

        // --- 10. Subscription logs ---
        console.log('📜 [S07] Reading subscription logs...');
        const logsRes = await request.get(`${API_BASE}/subscriptions/${sub1Id}/logs`, { headers });
        expect(logsRes.status()).toBe(200);
        const logsData = await logsRes.json();
        expect(logsData).toHaveProperty('success', true);
        console.log('   ✅ Subscription logs retrieved');

        // --- 11. Analytics ---
        console.log('📊 [S07] Reading subscription analytics...');
        const analyticsRes = await request.get(`${API_BASE}/subscriptions/analytics`, { headers });
        expect(analyticsRes.status()).toBe(200);
        const analyticsData = await analyticsRes.json();
        expect(analyticsData).toHaveProperty('success', true);
        console.log('   ✅ Subscription analytics retrieved');

        // --- 12. Expired endpoint responds ---
        console.log('⏰ [S07] Checking expired-subscriptions endpoint...');
        const expiredRes = await request.get(`${API_BASE}/subscriptions/expired`, { headers });
        expect(expiredRes.status()).toBe(200);
        const expiredData = await expiredRes.json();
        expect(expiredData).toHaveProperty('success', true);
        console.log('   ✅ Expired endpoint responds');

        // --- 13. Listing contains both subscriptions ---
        console.log('📋 [S07] Verifying subscription listing...');
        const listRes = await request.get(`${API_BASE}/subscriptions`, { headers });
        expect(listRes.status()).toBe(200);
        const listData = await listRes.json();
        const subs = (listData.data?.data ?? listData.data ?? []) as any[];
        const subIds = subs.map((s: any) => s.id);
        expect(subIds).toContain(sub1Id);
        expect(subIds).toContain(sub2Id);
        console.log(`   ✅ Listing contains both subscriptions (total: ${subIds.length})`);

        console.log(`✅ [S07] ${ctx.label} COMPLETED SUCCESSFULLY ✅`);
      } finally {
        await loggedOut();
      }
    }

    console.log('\n✅ [S07] ALL 4 BRANCH CONTEXTS COMPLETED SUCCESSFULLY ✅');
  });
});