import { test, expect } from '@playwright/test';
import { resolveTenantContext } from '../utils/tenant-context';

/**
 * S09: Deliveries
 *
 * Purpose: Verify the full delivery lifecycle across ALL 4 branch contexts
 * (2 businesses × 2 branches): generate deliveries from subscriptions, list
 * with filters, assign/reassign to a real delivery_staff user, auto-assign,
 * update status (delivered/failed/cancelled), verify stock deduction & ledger
 * entries, check the delivery PDF receipt, verify delivery statistics.
 *
 * Per context:
 * 1. Dependency: an S05 product exists (hard — we create our own subscription
 *    for it). S06 customer / S07 subscription are checked as informational.
 * 2. Publish a retail price effective TODAY (Asia/Kolkata) for that product,
 *    so same-day delivery generation always finds an active price.
 * 3. Create a delivery_staff user for this branch (idempotent POST /users).
 * 4. Self-provision a fresh subscriber + morning subscription per run
 *    (unique phone derived from the count of our-prefixed customers), so
 *    generation ALWAYS creates at least one pending delivery — even on
 *    same-day re-runs where prior runs already terminated their deliveries.
 * 5. Generate deliveries for today (slot 'both').
 * 6. Listing (index) with date filter; pick OUR pending delivery (D1).
 * 7. Show D1 → assign → reassign → reassign back.
 * 8. Auto-assign on a per-run unique future date (today + 2 + runSeq).
 * 9. Create D2/D3 via POST /deliveries (store contract) → mark failed /
 *    cancelled.
 * 10. Mark D1 delivered → verify atomic stock movement + ledger entry.
 * 11. Delivery PDF receipt + delivery statistics + dashboard statistics.
 *
 * Idempotency: delivery_staff users are reused by phone; the subscriber phone
 * is unique per run (runSeq), so re-runs never collide with delivered data.
 *
 * Duration: ~6 minutes
 * Dependencies: S05 (products + prices), S08 (inventory stock for deduction)
 */

const todayIST = (): string =>
  new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());

const addDays = (dateStr: string, days: number): string => {
  const d = new Date(`${dateStr}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().split('T')[0];
};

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

test.describe('S09 - Deliveries', () => {
  const API_BASE = 'http://localhost:8000/api/v1';

  test('Deliveries are generated, assigned, tracked and completed across all 4 branch contexts (API)', async ({ request }) => {
    test.setTimeout(600000); // 10 minutes

    // Unique phone prefixes per retry so delivery_staff users are always unique
    const retryCount = (test.info().retry || 0) + 1;

    for (let ctxIdx = 0; ctxIdx < CONTEXTS.length; ctxIdx++) {
      const ctx = CONTEXTS[ctxIdx];
      console.log(`\n===== [S09] ${ctx.label} =====`);

      // Unique per (context, retry): phone = 95/96 + ctxIdx + 7-digit retry
      const retryPad = String(retryCount).padStart(7, '0');
      const staffTag = `${ctxIdx}${retryPad}`;
      const deliveryStaffPhone1 = `95${staffTag}`;
      const deliveryStaffPhone2 = `96${staffTag}`;
      const deliveryStaffEmail1 = `delivery${staffTag}@example.com`;
      const deliveryStaffEmail2 = `delivery2${staffTag}@example.com`;

      // --- 1. Resolve owner + branch context ---
      const { token, headers, branchId: branchIdResolved } = await resolveTenantContext(
        request,
        API_BASE,
        ctx.ownerPhone,
        ctx.branchName,
      );
      console.log(`🔐 [S09] Resolved tenant context (${ctx.branchName})`);

      const loggedOut = async (): Promise<void> => {
        await request
          .post(`${API_BASE}/auth/logout`, { headers: { Authorization: `Bearer ${token}` } })
          .catch(() => {});
      };

      // Idempotent delivery-staff creation: reuse an existing user with the same
      // phone (a previous retry/run may have created them), else create a new one.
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
        expect(createBody).toHaveProperty('success', true);
        // POST /users returns { data: { user: { id, branch: {...}, ... } } }
        const newId = createBody.data.user.id as string;
        expect(createBody.data.user.branch?.id).toBe(branchIdResolved);
        console.log(
          `   ✅ Delivery staff created: ${createBody.data.user.name} (${newId})`,
        );
        return newId;
      };

      // PATCH a delivery's status and verify it via a FRESH GET.
      // NOTE: the update endpoint returns the pre-change in-memory model
      // (handleStatusChange updates a `fresh()` instance), so the PATCH
      // response's `status` is stale — the DB value must be re-read.
      const patchStatusAndVerify = async (
        deliveryId: string,
        body: Record<string, unknown>,
        expectedStatus: string,
        label: string,
      ): Promise<void> => {
        const url = `${API_BASE}/deliveries/${deliveryId}`;
        const res = await request.patch(url, { headers, data: body });
        if (res.status() !== 200) {
          console.log(`   ❌ PATCH ${url} → HTTP ${res.status()}: ${await res.text()}`);
        }
        expect(
          res.status(),
          `${ctx.label}: ${label}: PATCH ${url} failed (HTTP ${res.status()})`,
        ).toBe(200);
        const fresh = await request.get(url, { headers });
        expect(fresh.status()).toBe(200);
        const freshBody: any = await fresh.json();
        expect(
          freshBody.data.status,
          `${ctx.label}: ${label}: expected "${expectedStatus}" after PATCH (fresh GET)`,
        ).toBe(expectedStatus);
        console.log(`   ✅ ${label}: status=${freshBody.data.status}`);
      };

      try {
        // --- 2. Dependency check: an S05 product must exist (hard) ---
        console.log('🔍 [S09] Verifying an S05 product exists...');
        const productRes = await request.get(
          `${API_BASE}/products?search=${encodeURIComponent(ctx.productName)}`,
          { headers },
        );
        expect(productRes.status()).toBe(200);
        const productData = await productRes.json();
        const products = (productData.data?.data ?? productData.data ?? []) as any[];
        expect(
          products.length,
          `${ctx.label}: S05 product not found — run S05 first`,
        ).toBeGreaterThan(0);
        const product = products[0];
        console.log(`   ✅ Found product: ${product.name} (${product.id})`);

        // --- 3. Informational: an S06 customer should exist ---
        console.log('🔍 [S09] Checking S06 customer presence (informational)...');
        const customerRes = await request.get(
          `${API_BASE}/customers?search=${ctx.customerSearch}`,
          { headers },
        );
        const customerData = await customerRes.json();
        const customerList: any[] =
          customerData.data?.data ?? customerData.data ?? [];
        console.log(
          customerList.length > 0
            ? `   ✅ S06 customer present: ${customerList[0].name}`
            : `   ℹ️  No S06 customer found (S09 provisions its own data)`,
        );

        // --- 4. Informational: an S07 subscription should exist ---
        console.log('🔍 [S09] Checking S07 subscription presence (informational)...');
        const subRes = await request.get(`${API_BASE}/subscriptions`, { headers });
        const subList: any = await subRes.json();
        const subs = subList.data?.data ?? subList.data ?? [];
        const morningSub = subs.find(
          (s: any) => s.delivery_slot === 'morning' && s.product_variant_id === product.id,
        );
        console.log(
          morningSub
            ? `   ✅ S07 morning subscription present: ${morningSub.id}`
            : `   ℹ️  No S07 morning subscription found (S09 provisions its own)`,
        );

        // --- 5. Publish a retail price effective TODAY (Asia/Kolkata) ---
        // Delivery generation requires an active product price for the date.
        // S05 publishes prices effective today; this step guarantees it
        // regardless of when S05 last ran (idempotent, closes previous price).
        console.log('💰 [S09] Ensuring today-effective retail price...');
        const priceRes = await request.post(
          `${API_BASE}/products/${product.id}/prices`,
          {
            headers,
            data: {
              price_type: 'retail',
              price: ctx.retailPrice,
              effective_from: todayIST(),
            },
          },
        );
        expect(
          [200, 201],
          `${ctx.label}: set retail price (HTTP ${priceRes.status()})`,
        ).toContain(priceRes.status());
        console.log(`   ✅ Retail price ₹${ctx.retailPrice} effective ${todayIST()}`);

        // --- 6. Create two delivery_staff users (idempotent) ---
        console.log(
          `👤 [S09] Creating delivery staff user ${deliveryStaffPhone1}...`,
        );
        const staffId = await ensureDeliveryStaff(
          deliveryStaffPhone1,
          deliveryStaffEmail1,
          `Delivery Staff ${staffTag}`,
        );
        console.log(
          `👤 [S09] Creating second delivery staff user ${deliveryStaffPhone2}...`,
        );
        const staffId2 = await ensureDeliveryStaff(
          deliveryStaffPhone2,
          deliveryStaffEmail2,
          `Delivery Staff 2 ${staffTag}`,
        );

        // --- 7. Ensure inventory stock exists (delivered step deducts stock) ---
        // Every run deducts packages, so top up whenever the branch inventory is
        // low instead of relying on a single S08 top-up.
        console.log('📦 [S09] Ensuring inventory stock for delivery deduction...');
        const invRes = await request.get(
          `${API_BASE}/inventory?product_variant_id=${product.id}`,
          { headers },
        );
        expect(invRes.status()).toBe(200);
        const invData: any = await invRes.json();
        const stockLevels = invData.data ?? [];
        const level = stockLevels.find(
          (l: any) => l.product_variant_id === product.id,
        );
        const currentPkgs = level ? Number(level.package_count ?? 0) : 0;
        if (currentPkgs < 5) {
          const addStockRes = await request.post(
            `${API_BASE}/inventory/add-stock`,
            {
              headers,
              data: {
                product_variant_id: product.id,
                quantity: 20,
                movement_type: 'purchase',
                reason: 'S09 test stock top-up',
              },
            },
          );
          expect(addStockRes.status()).toBe(200);
          console.log(
            `   ✅ Topped up stock (was ${currentPkgs} packages, +20)`,
          );
        } else {
          console.log(`   ✅ Stock sufficient (${currentPkgs} packages)`);
        }

        // --- 8. Self-provision a subscriber + morning subscription (unique per run) ---
        // runSeq = how many S09 subscribers already exist in this context;
        // the next phone is therefore always fresh, so this run's subscription
        // has NO prior deliveries and generation always creates a pending one.
        console.log('👥 [S09] Self-provisioning a subscriber...');
        const seqRes = await request.get(
          `${API_BASE}/customers?search=915${ctxIdx}&per_page=100`,
          { headers },
        );
        expect(seqRes.status()).toBe(200);
        const seqBody: any = await seqRes.json();
        const runSeq = ((seqBody.data?.data ?? seqBody.data ?? []) as any[]).length;
        const subscriberPhone = `915${ctxIdx}${String(runSeq).padStart(6, '0')}`;
        const subscriberName = `S09 Subscriber ${ctxIdx}-${runSeq}`;
        console.log(
          `   → runSeq=${runSeq}, subscriber phone=${subscriberPhone}`,
        );

        const checkRes = await request.post(`${API_BASE}/customers/check-phone`, {
          headers,
          data: { phone: subscriberPhone },
        });
        expect(checkRes.status()).toBe(200);
        const checkBody: any = await checkRes.json();
        let ourCustomerId: string;
        if (checkBody.data?.exists) {
          ourCustomerId = checkBody.data.customer_id as string;
          console.log(`   ♻️  Reusing subscriber customer (${ourCustomerId})`);
        } else {
          const newCustomerRes = await request.post(`${API_BASE}/customers`, {
            headers,
            data: {
              name: subscriberName,
              phone: subscriberPhone,
              address: `S09 Test Address, ${ctx.branchName}`,
              customer_type: 'retail',
              branch_id: branchIdResolved,
            },
          });
          expect(newCustomerRes.status()).toBe(201);
          const newCustomerBody: any = await newCustomerRes.json();
          ourCustomerId = newCustomerBody.data.id as string;
          console.log(`   ✅ Subscriber customer created (${ourCustomerId})`);
        }

        console.log('🗓️  [S09] Creating a morning subscription (postpaid, daily)...');
        const subCreateRes = await request.post(`${API_BASE}/subscriptions`, {
          headers,
          data: {
            customer_id: ourCustomerId,
            product_variant_id: product.id,
            package_quantity: 1,
            billing_type: 'postpaid',
            delivery_schedule_type: 'daily',
            delivery_slot: 'morning',
            price_type: 'retail',
            start_date: todayIST(),
          },
        });
        expect(
          subCreateRes.status(),
          `${ctx.label}: POST /subscriptions failed (HTTP ${subCreateRes.status()})`,
        ).toBe(201);
        const subCreateBody: any = await subCreateRes.json();
        expect(subCreateBody).toHaveProperty('success', true);
        const ourSubId = subCreateBody.data.id as string;
        console.log(`   ✅ Morning subscription created (${ourSubId})`);

        // --- 8. Generate deliveries for today (slot 'both') ---
        console.log('🗓️  [S09] Generating deliveries...');
        const genRes = await request.post(`${API_BASE}/deliveries/generate`, {
          headers,
          data: {
            date: todayIST(),
            slot: 'both',
          },
        });
        expect(genRes.status()).toBe(200);
        const genData = await genRes.json();
        expect(genData).toHaveProperty('success', true);
        const created = genData.data?.deliveries_created ?? 0;
        // Our fresh subscription guarantees at least one pending delivery
        expect(
          created,
          `${ctx.label}: generation should create ≥1 delivery (got ${created})`,
        ).toBeGreaterThanOrEqual(1);
        console.log(
          `   ✅ Generated ${created} delivery(s) for ${todayIST()} (morning=${genData.data?.morning ?? 0}, evening=${genData.data?.evening ?? 0})`,
        );

        // --- 9. Delivery listing (index) with date filter ---
        console.log('📋 [S09] Verifying delivery listing...');
        const listRes = await request.get(
          `${API_BASE}/deliveries?date=${todayIST()}&per_page=100`,
          { headers },
        );
        expect(listRes.status()).toBe(200);
        const listData: any = await listRes.json();
        const indexDeliveries = listData.data?.data ?? listData.data ?? [];
        expect(indexDeliveries.length).toBeGreaterThan(0);
        console.log(
          `   ✅ Delivery listing OK (${indexDeliveries.length} deliveries for ${todayIST()})`,
        );

        // --- 10. Find OUR pending delivery (subscription_id match) ---
        console.log('🔎 [S09] Finding our pending delivery...');
        const ourDeliveries = indexDeliveries.filter(
          (d: any) => d.subscription_id === ourSubId,
        );
        expect(
          ourDeliveries.length,
          `${ctx.label}: no delivery found for subscription ${ourSubId}`,
        ).toBeGreaterThan(0);
        const delivery = ourDeliveries.find((d: any) => d.status === 'pending');
        expect(
          delivery,
          `${ctx.label}: no pending delivery for subscription ${ourSubId}`,
        ).toBeDefined();
        console.log(
          `   ✅ Found pending delivery: ${delivery.id} (slot: ${delivery.delivery_slot}, qty: ${delivery.package_quantity})`,
        );

        // --- 11. Show single delivery ---
        console.log('📄 [S09] Verifying delivery show endpoint...');
        const showRes = await request.get(
          `${API_BASE}/deliveries/${delivery.id}`,
          { headers },
        );
        expect(showRes.status()).toBe(200);
        const showData = await showRes.json();
        expect(showData).toHaveProperty('success', true);
        expect(showData.data.id).toBe(delivery.id);
        expect(showData.data.subscription_id).toBe(ourSubId);
        console.log(`   ✅ Delivery show OK`);

        // --- 12. Assign the pending delivery to the delivery_staff user ---
        console.log('👷 [S09] Assigning delivery to delivery staff...');
        const assignRes = await request.post(
          `${API_BASE}/deliveries/${delivery.id}/assign`,
          {
            headers,
            data: { assigned_to: staffId },
          },
        );
        expect(assignRes.status()).toBe(200);
        const assignData = await assignRes.json();
        expect(assignData).toHaveProperty('success', true);
        // DeliveryResource returns `assigned_to` as a nested UserResource object
        expect(assignData.data.assigned_to?.id).toBe(staffId);
        expect(assignData.data.status).toBe('assigned');
        console.log(
          `   ✅ Delivery assigned to ${assignData.data.assigned_to?.name} (${staffId})`,
        );

        // --- 13. Reassign to the second staff member ---
        console.log('🔄 [S09] Reassigning delivery to second staff...');
        const reassignRes = await request.post(
          `${API_BASE}/deliveries/${delivery.id}/reassign`,
          {
            headers,
            data: { assigned_to: staffId2 },
          },
        );
        expect(reassignRes.status()).toBe(200);
        const reassignData = await reassignRes.json();
        expect(reassignData).toHaveProperty('success', true);
        expect(reassignData.data.assigned_to?.id).toBe(staffId2);
        console.log(`   ✅ Delivery reassigned to ${staffId2}`);

        // --- 14. Reassign back to original staff (verify round-trip) ---
        const reassignBackRes = await request.post(
          `${API_BASE}/deliveries/${delivery.id}/reassign`,
          {
            headers,
            data: { assigned_to: staffId },
          },
        );
        expect(reassignBackRes.status()).toBe(200);
        const reassignBackData = await reassignBackRes.json();
        expect(reassignBackData.data.assigned_to?.id).toBe(staffId);
        console.log(`   ✅ Delivery reassigned back to ${staffId}`);

        // --- 15. Auto-assign deliveries for a per-run unique future date ---
        console.log('🤖 [S09] Testing auto-assign for a future date...');
        const autoDate = addDays(todayIST(), 2 + runSeq);
        // Generate that day's deliveries first (our daily subscription covers it)
        const futureGenRes = await request.post(
          `${API_BASE}/deliveries/generate`,
          {
            headers,
            data: { date: autoDate, slot: 'both' },
          },
        );
        expect(futureGenRes.status()).toBe(200);
        const autoRes = await request.post(
          `${API_BASE}/deliveries/auto-assign`,
          {
            headers,
            data: { date: autoDate },
          },
        );
        expect(autoRes.status()).toBe(200);
        const autoData = await autoRes.json();
        expect(autoData).toHaveProperty('success', true);
        expect(autoData.data).toHaveProperty('assigned_count');
        // A fresh per-run date always leaves at least our subscription's
        // delivery pending and unassigned, and staff exist to receive it.
        expect(
          autoData.data.assigned_count,
          `${ctx.label}: auto-assign assigned ${autoData.data.assigned_count} for ${autoDate}`,
        ).toBeGreaterThanOrEqual(1);
        console.log(
          `   ✅ Auto-assigned ${autoData.data.assigned_count} deliveries for ${autoDate}`,
        );

        // --- 16. Create D2/D3 via the store contract (manual deliveries) ---
        console.log('📝 [S09] Creating manual deliveries via POST /deliveries...');
        const storeRes2 = await request.post(`${API_BASE}/deliveries`, {
          headers,
          data: {
            customer_id: ourCustomerId,
            product_variant_id: product.id,
            quantity: 1,
            unit_price: ctx.retailPrice,
            delivery_date: todayIST(),
            delivery_slot: 'evening',
          },
        });
        expect(storeRes2.status()).toBe(201);
        const storeData2: any = await storeRes2.json();
        expect(storeData2.data.status).toBe('pending');
        const deliveryFailed = storeData2.data.id as string;

        const storeRes3 = await request.post(`${API_BASE}/deliveries`, {
          headers,
          data: {
            customer_id: ourCustomerId,
            product_variant_id: product.id,
            quantity: 1,
            unit_price: ctx.retailPrice,
            delivery_date: todayIST(),
            delivery_slot: 'evening',
          },
        });
        expect(storeRes3.status()).toBe(201);
        const storeData3: any = await storeRes3.json();
        expect(storeData3.data.status).toBe('pending');
        const deliveryCancelled = storeData3.data.id as string;
        console.log(
          `   ✅ Manual deliveries created: ${deliveryFailed}, ${deliveryCancelled}`,
        );

        // --- 17. Update status -> delivered (atomic: stock deduction + ledger) ---
        console.log('🚚 [S09] Updating delivery status to delivered...');
        await patchStatusAndVerify(
          delivery.id,
          { status: 'delivered', delivered_quantity: delivery.package_quantity },
          'delivered',
          'Marked delivered',
        );

        // --- 18. Verify stock deduction (stock movement) ---
        console.log('📦 [S09] Verifying stock deduction...');
        const stockRes = await request.get(
          `${API_BASE}/inventory/movements?product_variant_id=${product.id}`,
          { headers },
        );
        expect(stockRes.status()).toBe(200);
        const stockMovements: any = await stockRes.json();
        expect(stockMovements).toHaveProperty('success', true);
        const movements: any[] = stockMovements.data?.movements ?? [];
        const deliveryMovement = movements.find(
          (m: any) =>
            m.reference_id === delivery.id && m.reference_type === 'delivery',
        );
        expect(
          deliveryMovement,
          `${ctx.label}: no stock movement found for delivery ${delivery.id}`,
        ).toBeDefined();
        expect(deliveryMovement.package_change).toBeLessThanOrEqual(0); // delivered = stock out
        console.log(
          `   ✅ Stock deduction recorded: ${deliveryMovement.package_change} (${deliveryMovement.id})`,
        );

        // --- 19. Verify ledger entry on delivery ---
        console.log('📒 [S09] Verifying ledger entry...');
        const ledgerRes = await request.get(
          `${API_BASE}/customers/${ourCustomerId}/ledger`,
          { headers },
        );
        expect(ledgerRes.status()).toBe(200);
        const ledgerData: any = await ledgerRes.json();
        expect(ledgerData).toHaveProperty('success', true);
        // Ledger statement is an object with an `entries` array
        const statementEntries: any[] = ledgerData.data?.statement?.entries ?? [];
        const deliveryEntry = statementEntries.find(
          (e: any) =>
            e.reference_id === delivery.id && e.reference_type === 'delivery',
        );
        expect(
          deliveryEntry,
          `${ctx.label}: no ledger entry for delivery ${delivery.id} (postpaid debit expected)`,
        ).toBeDefined();
        expect(Number(deliveryEntry.debit_amount)).toBeGreaterThan(0);
        console.log(
          `   ✅ Ledger entry recorded for delivery ${delivery.id} (debit=${deliveryEntry.debit_amount})`,
        );

        // --- 20. Failed status on D2 ---
        console.log('❌ [S09] Testing failed status...');
        await patchStatusAndVerify(
          deliveryFailed,
          { status: 'failed' },
          'failed',
          'Marked failed',
        );

        // --- 21. Cancelled status on D3 ---
        console.log('🚫 [S09] Testing cancelled status...');
        await patchStatusAndVerify(
          deliveryCancelled,
          { status: 'cancelled' },
          'cancelled',
          'Marked cancelled',
        );

        // --- 22. Delivery PDF receipt ---
        console.log('📑 [S09] Verifying delivery PDF receipt...');
        const pdfRes = await request.get(
          `${API_BASE}/deliveries/${delivery.id}/pdf`,
          {
            headers,
            responseType: 'arraybuffer',
          },
        );
        expect(pdfRes.status()).toBe(200);
        expect(
          pdfRes.headers()['content-type']?.includes('application/pdf'),
        ).toBeTruthy();
        const pdfBuf = await pdfRes.body();
        expect(pdfBuf.length).toBeGreaterThan(1000);
        console.log(`   ✅ Delivery PDF OK (${pdfBuf.length} bytes)`);

        // --- 23. Delivery statistics summary ---
        console.log('📊 [S09] Verifying delivery statistics...');
        const statsRes = await request.get(
          `${API_BASE}/deliveries/stats/summary?date=${todayIST()}`,
          { headers },
        );
        expect(statsRes.status()).toBe(200);
        const statsData = await statsRes.json();
        expect(statsData).toHaveProperty('success', true);
        expect(statsData.data).toHaveProperty('total_deliveries');
        expect(statsData.data).toHaveProperty('morning');
        expect(statsData.data).toHaveProperty('evening');
        expect(statsData.data).toHaveProperty('by_status');
        expect(statsData.data.total_deliveries).toBeGreaterThanOrEqual(1);
        expect(statsData.data.morning.count).toBeGreaterThanOrEqual(1);
        console.log(
          `   ✅ Delivery stats: total=${statsData.data.total_deliveries}, morning=${statsData.data.morning.count}, evening=${statsData.data.evening.count}, by_status=${JSON.stringify(statsData.data.by_status)}`,
        );

        // --- 24. Dashboard statistics ---
        console.log('📊 [S09] Verifying dashboard statistics...');
        const dashRes = await request.get(
          `${API_BASE}/dashboard/statistics`,
          { headers },
        );
        expect(dashRes.status()).toBe(200);
        const dashData = await dashRes.json();
        expect(dashData).toHaveProperty('success', true);
        console.log(`   ✅ Dashboard statistics retrieved`);

        console.log(
          `✅ [S09] ${ctx.label} COMPLETED SUCCESSFULLY ✅`,
        );
      } finally {
        await loggedOut();
      }
    }

    console.log(
      '\n✅ [S09] ALL 4 BRANCH CONTEXTS COMPLETED SUCCESSFULLY ✅',
    );
  });
});
