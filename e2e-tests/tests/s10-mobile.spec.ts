import { test, expect } from '@playwright/test';
import { resolveTenantContext } from '../utils/tenant-context';

/**
 * S10: Mobile Delivery API
 *
 * Purpose: Verify the mobile delivery API consumed by delivery staff across
 * all 4 branch contexts (2 businesses × 2 branches): assigned-deliveries
 * listing, status updates (delivered/failed/cancelled), over-delivery
 * rejection, offline batch sync, staff statistics, and the OLA-Maps route /
 * geocoding endpoints (degraded gracefully when no API key is configured).
 *
 * Per context:
 * 1. Resolve the owner + branch context; self-provision a delivery_staff user
 *    (idempotent, reuses S09's staff by phone).
 * 2. Owner creates 3 manual deliveries (POST /deliveries) and assigns them to
 *    the staff (POST /deliveries/{id}/assign):
 *    - D1 = a freshly provisioned subscriber + their own morning postpaid
 *      subscription (fresh per run). Subscription backing is REQUIRED so the
 *      mobile-completed delivery produces a ledger entry: the canonical
 *      billing-type rule deliberately records NO entry for a subscription-less
 *      manual delivery (see LedgerService::recordDeliveryFor). It also needs
 *      its OWN subscription rather than reusing S07's, because the deliveries
 *      table carries a UNIQUE constraint on (subscription_id, delivery_date,
 *      delivery_slot) — reusing an existing subscription would collide on
 *      every same-day re-run.
 *    - D2/D3 = the S06 customer, subscription-less, which is free of that
 *      constraint and therefore safe to repeat on re-runs.
 * 3. Staff logs in and:
 *    - lists assigned deliveries for today (with slot filter)
 *    - marks D1 delivered (with GPS) → owner verifies atomic stock deduction
 *      and ledger entry
 *    - tries over-delivery on D2 → 400
 *    - marks D2 failed
 *    - batch-syncs: D3 cancelled (success) + D2 over-delivery (failure)
 *    - reads staff statistics
 *    - calls route optimize / delivery route / reverse geocode and verifies
 *      the documented JSON contract ({success: boolean, message?: string})
 *      whatever the OLA Maps provider status is (200 with data, or one of the
 *      documented error statuses 400/404/422/500)
 * 4. Owner verifies stock movement + ledger entry for the mobile-completed
 *    delivery.
 *
 * Idempotency: staff users are reused by phone; the ledger subscriber +
 * subscription are provisioned fresh per run (phone derived from the count of
 * S10-prefixed customers, like S09), so the
 * (subscription_id, delivery_date, delivery_slot) unique constraint is never
 * violated on re-runs; deliveries are always created fresh (new UUIDs).
 *
 * Duration: ~6 minutes
 * Dependencies: S03/S04 (businesses+branches), S05 (products), S06 (customers)
 */

const todayIST = (): string =>
  new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());

const CONTEXTS = [
  {
    label: 'B1 Main (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Main Branch',
    productName: 'Amul Pure Cow Ghee 500g',
    retailPrice: 350,
    customerSearch: 'Vitthal%20Patil',
  },
  {
    label: 'B1 Branch 2 (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Branch 2',
    productName: 'Amul Fresh Paneer 200g',
    retailPrice: 85,
    customerSearch: 'Sagar%20Pawar',
  },
  {
    label: 'B2 Main (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Main Branch',
    productName: 'Heritage Chocolate Milk 200ml',
    retailPrice: 30,
    customerSearch: 'Kiran%20Deshmukh',
  },
  {
    label: 'B2 Branch 2 (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Branch 2',
    productName: 'Nandini Cheese Slices 200g',
    retailPrice: 120,
    customerSearch: 'Mahesh%20Borse',
  },
];

test.describe('S10 - Mobile Delivery API', () => {
  const API_BASE = 'http://localhost:8010/api/v1';

  test('Mobile delivery API works for delivery staff across all 4 branch contexts (API)', async ({ request }) => {
    test.setTimeout(600000); // 10 minutes

    // Login rate-limit pacing: POST /auth/login is throttled to 5 attempts per
    // minute per IP (throttle:5,1) and all requests come from localhost. This
    // suite needs 8 logins (4 owners + 4 staff), so pace them to stay inside
    // the sliding 60s window instead of hitting 429 on the 6th login.
    let loginTimes: number[] = [];
    const pacedLogin = async <T>(fn: () => Promise<T>): Promise<T> => {
      const now = Date.now();
      loginTimes = loginTimes.filter((t) => now - t < 60000);
      if (loginTimes.length >= 5) {
        const waitMs = 60000 - (now - loginTimes[0]) + 1500;
        console.log(`   ⏳ Login rate-limit pacing: waiting ${Math.round(waitMs / 1000)}s...`);
        await new Promise((r) => setTimeout(r, waitMs));
        return pacedLogin(fn);
      }
      loginTimes.push(Date.now());
      return fn();
    };

    const retryCount = (test.info().retry || 0) + 1;

    for (let ctxIdx = 0; ctxIdx < CONTEXTS.length; ctxIdx++) {
      const ctx = CONTEXTS[ctxIdx];
      console.log(`\n===== [S10] ${ctx.label} =====`);

      const retryPad = String(retryCount).padStart(7, '0');
      const staffTag = `${ctxIdx}${retryPad}`;
      const deliveryStaffPhone1 = `95${staffTag}`;
      const deliveryStaffPhone2 = `96${staffTag}`;
      const deliveryStaffEmail1 = `delivery${staffTag}@example.com`;
      const deliveryStaffEmail2 = `delivery2${staffTag}@example.com`;

      // --- 1. Resolve owner + branch context ---
      const { token, headers, branchId: branchIdResolved } = await pacedLogin(() =>
        resolveTenantContext(
          request,
          API_BASE,
          ctx.ownerPhone,
          ctx.branchName,
        ),
      );
      console.log(`🔐 [S10] Resolved tenant context (${ctx.branchName})`);

      const loggedOut = async (): Promise<void> => {
        await request
          .post(`${API_BASE}/auth/logout`, { headers: { Authorization: `Bearer ${token}` } })
          .catch(() => {});
      };

      // Idempotent staff creation (same scheme as S09 → reuses those users)
      const ensureDeliveryStaff = async (
        phone: string,
        email: string,
        name: string,
      ): Promise<string> => {
        const existingRes = await request.get(
          `${API_BASE}/users?search=${phone}`,
          { headers },
        );
        if (existingRes.status() === 200) {
          const existingBody: any = await existingRes.json();
          const matches: any[] = existingBody.data ?? [];
          const hit = matches.find((u: any) => u.phone === phone);
          if (hit) {
            console.log(`   ♻️  Reusing existing staff user ${phone} (${hit.id})`);
            return hit.id as string;
          }
        }
        const createRes = await request.post(`${API_BASE}/users`, {
          headers,
          data: {
            name,
            email,
            phone,
            password: 'Password@123',
            branch_id: branchIdResolved,
            roles: ['delivery_staff'],
            is_active: true,
          },
        });
        expect(
          createRes.status(),
          `${ctx.label}: POST /users failed (HTTP ${createRes.status()})`,
        ).toBe(201);
        const createBody: any = await createRes.json();
        expect(createBody.data.user.branch?.id).toBe(branchIdResolved);
        console.log(
          `   ✅ Delivery staff created: ${createBody.data.user.name} (${createBody.data.user.id})`,
        );
        return createBody.data.user.id as string;
      };

      try {
        // --- 2. Dependencies: S05 product + S06 customer (hard) ---
        console.log('🔍 [S10] Verifying S05 product...');
        const productRes = await request.get(
          `${API_BASE}/products?search=${encodeURIComponent(ctx.productName)}`,
          { headers },
        );
        expect(productRes.status()).toBe(200);
        const productData = await productRes.json();
        const products = (productData.data?.data ?? productData.data ?? []) as any[];
        expect(products.length, `${ctx.label}: S05 product not found`).toBeGreaterThan(0);
        const product = products[0];

        console.log('👤 [S10] Verifying S06 customer...');
        const customerRes = await request.get(
          `${API_BASE}/customers?search=${ctx.customerSearch}`,
          { headers },
        );
        expect(customerRes.status()).toBe(200);
        const customerData = await customerRes.json();
        const customers = (customerData.data?.data ?? customerData.data ?? []) as any[];
        expect(customers.length, `${ctx.label}: S06 customer not found`).toBeGreaterThan(0);
        const customer = customers[0];
        console.log(`   ✅ Using customer: ${customer.name} + product: ${product.name}`);

        const today = todayIST();

        // --- 3. Fresh subscriber + subscription for the ledger assertion ---
        // D1 must be subscription-backed so that marking it delivered produces
        // a ledger entry: the canonical billing-type rule
        // (LedgerService::recordDeliveryFor) deliberately records nothing for a
        // subscription-less manual delivery.
        //
        // D1 also needs its OWN subscription rather than reusing S07's, because
        // the deliveries table carries a UNIQUE constraint on
        // (subscription_id, delivery_date, delivery_slot) — only ONE delivery
        // per subscription per day per slot. Reusing S07's subscription would
        // collide on every same-day re-run. So a fresh subscriber + subscription
        // is provisioned per run (unique phone derived from the count of
        // S10-prefixed customers, exactly like S09 does), keeping the tuple
        // unique across runs.
        //
        // D2 and D3 stay subscription-less (their assertions only need the
        // ordered package_quantity), which is why they are free of the
        // constraint and safe to repeat on re-runs.
        console.log('👥 [S10] Self-provisioning a fresh subscriber for the ledger test...');
        const seqRes = await request.get(
          `${API_BASE}/customers?search=925${ctxIdx}&per_page=100`,
          { headers },
        );
        expect(seqRes.status()).toBe(200);
        const seqBody: any = await seqRes.json();
        const runSeq = ((seqBody.data?.data ?? seqBody.data ?? []) as any[]).length;
        const subscriberPhone = `925${ctxIdx}${String(runSeq).padStart(6, '0')}`;
        const subscriberName = `S10 Ledger Subscriber ${ctxIdx}-${runSeq}`;
        console.log(`   → runSeq=${runSeq}, subscriber phone=${subscriberPhone}`);

        let ledgerCustomerId: string;
        const checkRes = await request.post(`${API_BASE}/customers/check-phone`, {
          headers,
          data: { phone: subscriberPhone },
        });
        expect(checkRes.status()).toBe(200);
        const checkBody: any = await checkRes.json();
        if (checkBody.data?.exists) {
          ledgerCustomerId = checkBody.data.customer_id as string;
          console.log(`   ♻️  Reusing subscriber customer (${ledgerCustomerId})`);
        } else {
          const newCustomerRes = await request.post(`${API_BASE}/customers`, {
            headers,
            data: {
              name: subscriberName,
              phone: subscriberPhone,
              address: `S10 Ledger Test Address, ${ctx.branchName}`,
              customer_type: 'retail',
            },
          });
          expect(newCustomerRes.status()).toBe(201);
          const newCustomerBody: any = await newCustomerRes.json();
          ledgerCustomerId = newCustomerBody.data.id as string;
          console.log(`   ✅ Ledger subscriber created (${ledgerCustomerId})`);
        }

        console.log('🗓️  [S10] Creating a morning subscription (postpaid) for D1...');
        const ledgerSubRes = await request.post(`${API_BASE}/subscriptions`, {
          headers,
          data: {
            customer_id: ledgerCustomerId,
            product_variant_id: product.id,
            package_quantity: 1,
            billing_type: 'postpaid',
            delivery_schedule_type: 'daily',
            delivery_slot: 'morning',
            price_type: 'retail',
            start_date: today,
          },
        });
        expect(
          ledgerSubRes.status(),
          `${ctx.label}: POST /subscriptions (ledger morning postpaid)`,
        ).toBe(201);
        const ledgerSubBody: any = await ledgerSubRes.json();
        const ledgerSubId = ledgerSubBody.data.id as string;
        console.log(`   ✅ Ledger subscription created (${ledgerSubId})`);

        // --- 4. Ensure inventory stock (mobile-delivered path deducts stock) ---
        console.log('📦 [S10] Ensuring inventory stock...');
        const invRes = await request.get(
          `${API_BASE}/inventory?product_variant_id=${product.id}`,
          { headers },
        );
        expect(invRes.status()).toBe(200);
        const invData: any = await invRes.json();
        const stockLevels = invData.data ?? [];
        const level = stockLevels.find((l: any) => l.product_variant_id === product.id);
        const currentPkgs = level ? Number(level.package_count ?? 0) : 0;
        if (currentPkgs < 5) {
          const addStockRes = await request.post(`${API_BASE}/inventory/add-stock`, {
            headers,
            data: {
              product_variant_id: product.id,
              quantity: 20,
              movement_type: 'purchase',
              reason: 'S10 test stock top-up',
            },
          });
          expect(addStockRes.status()).toBe(200);
          console.log(`   ✅ Topped up stock (was ${currentPkgs}, +20)`);
        } else {
          console.log(`   ✅ Stock sufficient (${currentPkgs} packages)`);
        }

        // --- 5. Create + assign 3 deliveries to the staff (owner) ---
        console.log('👷 [S10] Ensuring delivery staff...');
        const staffId = await ensureDeliveryStaff(
          deliveryStaffPhone1,
          deliveryStaffEmail1,
          `Delivery Staff ${staffTag}`,
        );
        console.log(`   ✅ Staff ${staffId} ready`);

        console.log(`📝 [S10] Creating manual deliveries for ${today}...`);
        const createAndAssign = async (
          quantity: number,
          slot: string,
          customerId: string,
          subscriptionId: string | null,
        ): Promise<string> => {
          const storeRes = await request.post(`${API_BASE}/deliveries`, {
            headers,
            data: {
              customer_id: customerId,
              product_variant_id: product.id,
              ...(subscriptionId ? { subscription_id: subscriptionId } : {}),
              quantity,
              unit_price: ctx.retailPrice,
              delivery_date: today,
              delivery_slot: slot,
              delivery_note: 'S10 mobile test delivery',
            },
          });
          expect(
            storeRes.status(),
            `${ctx.label}: POST /deliveries failed (HTTP ${storeRes.status()})`,
          ).toBe(201);
          const storeBody: any = await storeRes.json();
          const deliveryId = storeBody.data.id as string;
          const assignRes = await request.post(
            `${API_BASE}/deliveries/${deliveryId}/assign`,
            { headers, data: { assigned_to: staffId } },
          );
          expect(assignRes.status()).toBe(200);
          return deliveryId;
        };

        // D1 = fresh subscriber + postpaid subscription (ledger entry on mobile
        //     completion); D2/D3 = S06 customer, subscription-less (free of the
        //     (subscription_id, date, slot) unique constraint).
        const d1 = await createAndAssign(1, 'morning', ledgerCustomerId, ledgerSubId);
        const d2 = await createAndAssign(2, 'morning', customer.id, null);
        const d3 = await createAndAssign(1, 'evening', customer.id, null);
        console.log(`   ✅ Deliveries created + assigned: ${d1}, ${d2}, ${d3}`);

        // --- 6. Staff login (mobile app credentials) ---
        console.log(`🔐 [S10] Logging in as delivery staff ${deliveryStaffPhone1}...`);
        const staffLogin = await pacedLogin(() =>
          request.post(`${API_BASE}/auth/login`, {
            data: { phone: deliveryStaffPhone1, password: 'Password@123' },
          }),
        );
        expect(staffLogin.status(), `${ctx.label}: staff login (HTTP ${staffLogin.status()})`).toBe(200);
        const staffLoginBody = await staffLogin.json();
        const staffToken = staffLoginBody.data.token as string;
        const staffHeaders = { Authorization: `Bearer ${staffToken}` };
        console.log('   ✅ Staff login OK');

        const staffLoggedOut = async (): Promise<void> => {
          await request
            .post(`${API_BASE}/auth/logout`, { headers: staffHeaders })
            .catch(() => {});
        };

        // --- 7. Assigned deliveries listing (with date + slot filters) ---
        console.log('📋 [S10] Listing assigned deliveries...');
        const assignedRes = await request.get(
          `${API_BASE}/mobile/deliveries/assigned?date=${today}`,
          { headers: staffHeaders },
        );
        expect(assignedRes.status()).toBe(200);
        const assignedData: any = await assignedRes.json();
        expect(assignedData).toHaveProperty('success', true);
        const assignedList: any[] = assignedData.data ?? [];
        expect(
          assignedList.length,
          `${ctx.label}: staff should have ≥3 assigned deliveries for ${today}`,
        ).toBeGreaterThanOrEqual(3);
        const assignedIds = assignedList.map((d: any) => d.id);
        expect(assignedIds).toContain(d1);
        expect(assignedIds).toContain(d2);
        expect(assignedIds).toContain(d3);
        expect(assignedList[0]).toHaveProperty('customer_name');
        expect(assignedList[0]).toHaveProperty('payment_status');
        console.log(
          `   ✅ Assigned listing OK (${assignedList.length} deliveries, sample customer=${assignedList[0].customer_name}, payment_status=${assignedList[0].payment_status})`,
        );

        const morningRes = await request.get(
          `${API_BASE}/mobile/deliveries/assigned?date=${today}&slot=morning`,
          { headers: staffHeaders },
        );
        expect(morningRes.status()).toBe(200);
        const morningData: any = await morningRes.json();
        const morningList: any[] = morningData.data ?? [];
        expect(morningList.map((d: any) => d.id)).toContain(d1);
        expect(morningList.map((d: any) => d.id)).toContain(d2);
        expect(morningList.every((d: any) => d.delivery_slot === 'morning')).toBeTruthy();
        console.log(`   ✅ Slot filter OK (${morningList.length} morning deliveries)`);

        // --- 8. Mark D1 delivered via mobile (with GPS) ---
        console.log('🚚 [S10] Staff marks D1 delivered (with GPS)...');
        const deliveredRes = await request.put(
          `${API_BASE}/mobile/deliveries/${d1}/update-status`,
          {
            headers: staffHeaders,
            data: {
              status: 'delivered',
              delivered_quantity: 1,
              gps_latitude: 18.5204,
              gps_longitude: 73.8567,
              gps_captured: true,
              delivery_note: 'Delivered via mobile app',
            },
          },
        );
        expect(
          deliveredRes.status(),
          `${ctx.label}: mobile update-status (HTTP ${deliveredRes.status()})`,
        ).toBe(200);
        const deliveredData: any = await deliveredRes.json();
        expect(deliveredData.data.status).toBe('delivered');
        expect(deliveredData.data.gps_captured).toBe(true);
        expect(deliveredData.data.payment_status).toBe('Due');
        console.log(`   ✅ D1 delivered via mobile (payment_status=${deliveredData.data.payment_status})`);

        // --- 9. Over-delivery rejection (delivered_quantity > package_quantity) ---
        console.log('🛑 [S10] Testing over-delivery rejection...');
        const overRes = await request.put(
          `${API_BASE}/mobile/deliveries/${d2}/update-status`,
          {
            headers: staffHeaders,
            data: { status: 'delivered', delivered_quantity: 3 }, // D2 has package_quantity 2
          },
        );
        expect(overRes.status()).toBe(400);
        const overData: any = await overRes.json();
        expect(String(overData.message ?? '')).toContain('exceed');
        console.log(`   ✅ Over-delivery rejected: "${overData.message}"`);

        // --- 10. Mark D2 failed ---
        console.log('❌ [S10] Staff marks D2 failed...');
        const failedRes = await request.put(
          `${API_BASE}/mobile/deliveries/${d2}/update-status`,
          {
            headers: staffHeaders,
            data: { status: 'failed', delivery_note: 'Customer unavailable' },
          },
        );
        expect(failedRes.status()).toBe(200);
        const failedData: any = await failedRes.json();
        expect(failedData.data.status).toBe('failed');
        console.log(`   ✅ D2 failed`);

        // --- 11. Batch sync (offline mode): one success + one failure ---
        console.log('📶 [S10] Testing batch sync...');
        const syncRes = await request.post(`${API_BASE}/mobile/deliveries/sync-batch`, {
          headers: staffHeaders,
          data: {
            updates: [
              { delivery_id: d3, status: 'cancelled', delivery_note: 'Cancelled via offline sync' },
              { delivery_id: d2, status: 'delivered', delivered_quantity: 99 }, // over qty → item fails
            ],
          },
        });
        expect(syncRes.status()).toBe(200);
        const syncData: any = await syncRes.json();
        expect(syncData.data.total).toBe(2);
        expect(syncData.data.successful).toBe(1);
        expect(syncData.data.failed).toBe(1);
        expect(syncData.data.results.success[0].delivery_id).toBe(d3);
        expect(String(syncData.data.results.failed[0].error ?? '')).toContain('exceed');
        console.log(
          `   ✅ Batch sync OK: successful=${syncData.data.successful}, failed=${syncData.data.failed} (${syncData.data.results.failed[0].error})`,
        );

        // --- 12. Staff statistics ---
        console.log('📊 [S10] Reading staff statistics...');
        const statsRes = await request.get(`${API_BASE}/mobile/statistics`, {
          headers: staffHeaders,
        });
        expect(statsRes.status()).toBe(200);
        const statsData: any = await statsRes.json();
        expect(statsData).toHaveProperty('success', true);
        expect(statsData.data.statistics.total).toBeGreaterThanOrEqual(3);
        expect(statsData.data.statistics.delivered).toBeGreaterThanOrEqual(1);
        expect(statsData.data.statistics.failed).toBeGreaterThanOrEqual(1);
        expect(statsData.data.statistics.cancelled).toBeGreaterThanOrEqual(1);
        expect(typeof statsData.data.statistics.success_rate).toBe('number');
        console.log(
          `   ✅ Stats OK: total=${statsData.data.statistics.total}, delivered=${statsData.data.statistics.delivered}, failed=${statsData.data.statistics.failed}, cancelled=${statsData.data.statistics.cancelled}, success_rate=${statsData.data.statistics.success_rate}`,
        );

        // --- 13. Route / geocoding endpoints (contract check, OLA tolerant) ---
        // These call Ola Maps, which is not configured in the dev environment.
        // Verify the documented JSON contract ({success: boolean, message?:
        // string}) and a valid HTTP status whatever the provider returns: 200
        // with a populated data object, or one of the documented error
        // statuses (400/404/422/500) with a non-empty message. This asserts
        // OUR contract without depending on the third-party API.
        const assertMapContract = async (
          label: string,
          res: any,
          dataKeys: string[],
        ): Promise<void> => {
          expect([200, 400, 404, 422, 500]).toContain(res.status());
          const body: any = await res.json();
          expect(typeof body.success, `${label}: 'success' must be boolean`).toBe(
            'boolean',
          );
          if (res.status() >= 400) {
            expect(typeof body.message, `${label}: error must carry a message`).toBe(
              'string',
            );
            expect(
              body.message.length,
              `${label}: error message must not be empty`,
            ).toBeGreaterThan(0);
          } else {
            expect(body.data, `${label}: 200 must carry a data object`).toBeDefined();
            for (const key of dataKeys) {
              expect(body.data, `${label}: data.${key} missing on success`).toHaveProperty(
                key,
              );
            }
          }
          console.log(
            `   ℹ️  ${label} → HTTP ${res.status()} (success=${body.success}${res.status() >= 400 ? `, message="${body.message}"` : ''})`,
          );
        };

        console.log('🗺️  [S10] Testing route/geocoding endpoints (contract check)...');
        const optimizeRes = await request.post(`${API_BASE}/mobile/routes/optimize`, {
          headers: staffHeaders,
          data: {
            delivery_ids: [d1, d3],
            start_location: { latitude: 18.5204, longitude: 73.8567 },
          },
        });
        await assertMapContract('Route optimize', optimizeRes, [
          'routes',
          'total_distance_meters',
          'total_duration_seconds',
          'map_provider',
        ]);

        const routeRes = await request.get(
          `${API_BASE}/mobile/routes/delivery/${d1}`,
          { headers: staffHeaders },
        );
        await assertMapContract('Delivery route', routeRes, [
          'delivery_id',
          'route_polyline',
          'distance_meters',
          'duration_seconds',
        ]);

        const geoRes = await request.get(
          `${API_BASE}/mobile/geocode/reverse?latitude=18.5204&longitude=73.8567`,
          { headers: staffHeaders },
        );
        await assertMapContract('Reverse geocode', geoRes, [
          'latitude',
          'longitude',
          'formatted_address',
        ]);

        // --- 14. Owner verifies atomic stock deduction + ledger entry ---
        console.log('📦 [S10] Verifying stock deduction via owner...');
        const stockRes = await request.get(
          `${API_BASE}/inventory/movements?product_variant_id=${product.id}`,
          { headers },
        );
        expect(stockRes.status()).toBe(200);
        const stockMovements: any = await stockRes.json();
        const movements: any[] = stockMovements.data?.movements ?? [];
        const deliveryMovement = movements.find(
          (m: any) => m.reference_id === d1 && m.reference_type === 'delivery',
        );
        expect(
          deliveryMovement,
          `${ctx.label}: no stock movement for mobile-delivered ${d1}`,
        ).toBeDefined();
        expect(deliveryMovement.package_change).toBeLessThanOrEqual(0);
        console.log(
          `   ✅ Stock deduction recorded: ${deliveryMovement.package_change}`,
        );

        console.log('📒 [S10] Verifying ledger entry via owner...');
        const ledgerRes = await request.get(
          `${API_BASE}/customers/${ledgerCustomerId}/ledger`,
          { headers },
        );
        expect(ledgerRes.status()).toBe(200);
        const ledgerData: any = await ledgerRes.json();
        const statementEntries: any[] = ledgerData.data?.statement?.entries ?? [];
        const deliveryEntry = statementEntries.find(
          (e: any) => e.reference_id === d1 && e.reference_type === 'delivery',
        );
        expect(
          deliveryEntry,
          `${ctx.label}: no ledger entry for mobile-delivered ${d1}`,
        ).toBeDefined();
        expect(Number(deliveryEntry.debit_amount)).toBeGreaterThan(0);
        console.log(
          `   ✅ Ledger entry recorded (debit=${deliveryEntry.debit_amount})`,
        );

        console.log(`✅ [S10] ${ctx.label} COMPLETED SUCCESSFULLY ✅`);
      } finally {
        await loggedOut();
      }
    }

    console.log('\n✅ [S10] ALL 4 BRANCH CONTEXTS COMPLETED SUCCESSFULLY ✅');
  });
});
