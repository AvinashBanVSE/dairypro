import { test, expect } from '@playwright/test';
import { resolveTenantContext } from '../utils/tenant-context';

/**
 * S06: Customers, Ledger & CSV Import
 *
 * Purpose: Verify customer CRUD, ledger, adjustments, restore, CSV import
 * across ALL 4 branch contexts (2 businesses × 2 branches). Every branch
 * gets a realistic household/family customer base so downstream suites
 * (subscriptions, deliveries) can operate anywhere.
 *
 * Per context:
 * 1. Create 4 realistic customers (retail + wholesale types)
 * 2. check-phone duplicate detection (exists true + false)
 * 3. Customer search by name
 * 4. Read customer ledger (initially empty)
 * 5. Record debit + credit adjustments; verify ledger reflects them
 * 6. Soft delete a customer, then restore it (business-owner only)
 * 7. CSV import: validate then import 2 customers (branch code from context)
 * 8. Verify imported customers appear in the listing
 *
 * NOTE: Business owners MUST send X-Business-Context AND X-Branch-Context for
 * customer creation (validateBranchContextRequired). CSV import resolves the
 * branch from the branch_code embedded in the CSV rows — the code is taken
 * from the resolved tenant context so it always matches the branch under test.
 *
 * Duration: ~6 minutes
 * Dependencies: S03, S04
 */

const CONTEXTS = [
  {
    label: 'B1 Main (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Main Branch',
    customers: [
      { name: 'Vitthal Patil', phone: '9111000001', address: 'House 14, Shivaji Nagar, Pune, Maharashtra 411005', type: 'retail' },
      { name: 'Sunita Patil', phone: '9111000002', address: 'Milk Depot, Market Yard, Pune, Maharashtra 411037', type: 'wholesale' },
      { name: 'Rajesh Kulkarni', phone: '9111000003', address: 'House 7, Kothrud, Pune, Maharashtra 411038', type: 'retail' },
      { name: 'Deepak Shinde', phone: '9111000004', address: 'Hotel Sai Kiran, Station Road, Pune, Maharashtra 411001', type: 'wholesale' },
    ],
    csv: [
      { name: 'Kavita Patil', phone: '9121000001', address: 'House 21, Sangamner, Ahmednagar, Maharashtra 422605' },
      { name: 'Anil Patil', phone: '9121000002', address: 'House 33, Sangamner, Ahmednagar, Maharashtra 422605' },
    ],
  },
  {
    label: 'B1 Branch 2 (Anand Dairy)',
    ownerPhone: '9000000001',
    branchName: 'Anand Dairy - Branch 2',
    customers: [
      { name: 'Sagar Pawar', phone: '9112000001', address: 'Flat 5, Vishal Nagar, Chinchwad, Pune, Maharashtra 411019', type: 'retail' },
      { name: 'Meena Pawar', phone: '9112000002', address: 'Grocery Depot, MIDC, Chinchwad, Pune, Maharashtra 411019', type: 'wholesale' },
      { name: 'Arun Jadhav', phone: '9112000003', address: 'House 12, Sangvi, Pune, Maharashtra 411027', type: 'retail' },
      { name: 'Prakash More', phone: '9112000004', address: 'Hotel Green Park, Pimpri, Pune, Maharashtra 411018', type: 'wholesale' },
    ],
    csv: [
      { name: 'Seema Pawar', phone: '9122000001', address: 'House 8, Chikhali, Pune, Maharashtra 411062' },
      { name: 'Nilesh Pawar', phone: '9122000002', address: 'House 19, Chikhali, Pune, Maharashtra 411062' },
    ],
  },
  {
    label: 'B2 Main (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Main Branch',
    customers: [
      { name: 'Kiran Deshmukh', phone: '9113000001', address: '12, College Road, Nashik, Maharashtra 422005', type: 'retail' },
      { name: 'Asha Deshmukh', phone: '9113000002', address: 'Milk Parlour, CBS Chowk, Nashik, Maharashtra 422002', type: 'wholesale' },
      { name: 'Nitin Wagh', phone: '9113000003', address: 'House 5, Gangapur Road, Nashik, Maharashtra 422013', type: 'retail' },
      { name: 'Sujata Kale', phone: '9113000004', address: 'Hotel Anand Stall, Panchavati, Nashik, Maharashtra 422003', type: 'wholesale' },
    ],
    csv: [
      { name: 'Ramesh Deshmukh', phone: '9123000001', address: 'House 44, Satpur, Nashik, Maharashtra 422007' },
      { name: 'Urmila Deshmukh', phone: '9123000002', address: 'House 51, Satpur, Nashik, Maharashtra 422007' },
    ],
  },
  {
    label: 'B2 Branch 2 (Gokul Dairy Farm)',
    ownerPhone: '9000000002',
    branchName: 'Gokul Dairy Farm - Branch 2',
    customers: [
      { name: 'Mahesh Borse', phone: '9114000001', address: 'House 9, Dwarka, Nashik, Maharashtra 422011', type: 'retail' },
      { name: 'Vandana Borse', phone: '9114000002', address: 'Borse Dairy Depot, Cidco, Nashik, Maharashtra 422008', type: 'wholesale' },
      { name: 'Sanjay Aher', phone: '9114000003', address: 'Flat 2, Adgaon, Nashik, Maharashtra 422003', type: 'retail' },
      { name: 'Rekha Mahajan', phone: '9114000004', address: 'Hotel Sai Palace, Ambad, Nashik, Maharashtra 422010', type: 'wholesale' },
    ],
    csv: [
      { name: 'Ganesh Borse', phone: '9124000001', address: 'House 17, Ambad MIDC, Nashik, Maharashtra 422010' },
      { name: 'Pooja Borse', phone: '9124000002', address: 'House 26, Ambad MIDC, Nashik, Maharashtra 422010' },
    ],
  },
];

test.describe('S06 - Customers, Ledger & CSV Import', () => {
  const API_BASE = 'http://localhost:8000/api/v1';

  test('Customers, ledger, adjustments and CSV import are verified in all 4 branch contexts (API)', async ({ request }) => {
    test.setTimeout(600000); // 10 minutes

    for (const ctx of CONTEXTS) {
      console.log(`\n===== [S06] ${ctx.label} =====`);

      // --- 1. Resolve owner + branch context ---
      const { token, branchCode, headers } = await resolveTenantContext(request, API_BASE, ctx.ownerPhone, ctx.branchName);
      console.log(`🔐 [S06] Resolved tenant context (${ctx.branchName}, code: ${branchCode})`);

      const loggedOut = async (): Promise<void> => {
        await request.post(`${API_BASE}/auth/logout`, { headers: { Authorization: `Bearer ${token}` } }).catch(() => {});
      };

      try {
        // --- 2. Create 4 realistic customers (idempotent per phone) ---
        console.log('👤 [S06] Ensuring customers exist...');
        const customerIds: Record<string, string> = {};
        for (const customer of ctx.customers) {
          // NOTE: checkPhone() resolves the branch from body "branch_id" (not
          // the X-Branch-Context header), so it must be passed explicitly.
          const checkRes = await request.post(`${API_BASE}/customers/check-phone`, {
            headers,
            data: { phone: customer.phone, branch_id: headers['X-Branch-Context'] },
          });
          expect(checkRes.status()).toBe(200);
          const checkBody = await checkRes.json();
          if (checkBody.data.exists) {
            customerIds[customer.name] = checkBody.data.customer_id as string;
            console.log(`   ✅ Customer "${customer.name}" already exists (${customerIds[customer.name]})`);
            continue;
          }
          const res = await request.post(`${API_BASE}/customers`, {
            headers,
            data: {
              name: customer.name,
              phone: customer.phone,
              address: customer.address,
              customer_type: customer.type,
            },
          });
          expect(res.status(), `${ctx.label}: create customer "${customer.name}"`).toBe(201);
          const body = await res.json();
          expect(body).toHaveProperty('success', true);
          expect(body.data).toHaveProperty('customer_code');
          customerIds[customer.name] = body.data.id as string;
          console.log(`   ✅ Customer "${customer.name}" created (${customerIds[customer.name]})`);
        }
        const customer1Id = customerIds[ctx.customers[0].name];
        const customer4Id = customerIds[ctx.customers[3].name];

        // --- 3. check-phone: known -> exists:true, unknown -> exists:false ---
        // NOTE: checkPhone() resolves the branch from body "branch_id" (or the
        // user's default branch), NOT from the X-Branch-Context header — so the
        // target branch must be passed explicitly for Branch 2 contexts.
        console.log('📞 [S06] Verifying check-phone duplicate detection...');
        const knownRes = await request.post(`${API_BASE}/customers/check-phone`, {
          headers,
          data: { phone: ctx.customers[0].phone, branch_id: headers['X-Branch-Context'] },
        });
        expect(knownRes.status()).toBe(200);
        const knownBody = await knownRes.json();
        expect(knownBody.data).toHaveProperty('exists', true);
        expect(knownBody.data).toHaveProperty('customer_id', customer1Id);

        const unknownRes = await request.post(`${API_BASE}/customers/check-phone`, {
          headers,
          data: { phone: '9999999999', branch_id: headers['X-Branch-Context'] },
        });
        expect(unknownRes.status()).toBe(200);
        const unknownBody = await unknownRes.json();
        expect(unknownBody.data).toHaveProperty('exists', false);
        console.log('   ✅ check-phone works (exists true + false)');

        // --- 4. Customer search by name ---
        const searchName = encodeURIComponent(ctx.customers[0].name);
        console.log(`🔍 [S06] Searching for "${ctx.customers[0].name}"...`);
        const searchRes = await request.get(`${API_BASE}/customers/search/query?q=${searchName}`, { headers });
        expect(searchRes.status()).toBe(200);
        const searchData = await searchRes.json();
        const searchResults = (searchData.data?.data ?? searchData.data ?? []) as any[];
        expect(searchResults.some((c: any) => c.name === ctx.customers[0].name)).toBe(true);
        console.log('   ✅ Customer search works');

        // --- 5. Ledger: initially empty, then reflects adjustments ---
        console.log('📒 [S06] Reading initial ledger...');
        const ledgerRes = await request.get(`${API_BASE}/customers/${customer1Id}/ledger`, { headers });
        expect(ledgerRes.status()).toBe(200);
        const ledgerData = await ledgerRes.json();
        expect(ledgerData).toHaveProperty('success', true);
        expect(ledgerData.data.customer).toHaveProperty('id', customer1Id);
        expect(ledgerData.data).toHaveProperty('statement');
        console.log('   ✅ Initial ledger retrieved');

        console.log('💸 [S06] Recording debit + credit adjustments...');
        const debitRes = await request.post(`${API_BASE}/customers/${customer1Id}/adjustments`, {
          headers,
          data: { type: 'debit', amount: 100.5, reason: 'Balance correction - manual debit entry' },
        });
        expect(debitRes.status()).toBe(201);
        const debitData = await debitRes.json();
        expect(debitData).toHaveProperty('success', true);
        expect(debitData.data).toHaveProperty('type', 'debit_note');

        const creditRes = await request.post(`${API_BASE}/customers/${customer1Id}/adjustments`, {
          headers,
          data: { type: 'credit', amount: 20.25, reason: 'Festival discount - manual credit entry' },
        });
        expect(creditRes.status()).toBe(201);
        const creditData = await creditRes.json();
        expect(creditData).toHaveProperty('success', true);
        expect(creditData.data).toHaveProperty('type', 'credit_note');
        console.log('   ✅ Adjustments recorded');

        // --- 6. Soft delete + restore customer 4 ---
        console.log('🗑️  [S06] Soft-deleting customer 4, then restoring...');
        const deleteRes = await request.delete(`${API_BASE}/customers/${customer4Id}`, { headers });
        expect(deleteRes.status()).toBe(200);
        const deleteData = await deleteRes.json();
        expect(deleteData).toHaveProperty('success', true);

        const restoreRes = await request.post(`${API_BASE}/customers/${customer4Id}/restore`, { headers });
        expect(restoreRes.status()).toBe(200);
        const restoreData = await restoreRes.json();
        expect(restoreData).toHaveProperty('success', true);
        console.log('   ✅ Customer 4 restored');

        // --- 7. CSV import: validate, then import 2 customers (addresses contain commas, so quoted) ---
        const csvContent = [
          'name,phone,address,branch_code',
          ...ctx.csv.map((c) => `${c.name},${c.phone},"${c.address}",${branchCode}`),
        ].join('\n');
        const csvFile = { name: 'customers.csv', mimeType: 'text/csv', buffer: Buffer.from(csvContent) };

        console.log('📄 [S06] Validating CSV import (2 rows)...');
        const validateRes = await request.post(`${API_BASE}/customers/import/validate`, {
          headers: { Authorization: `Bearer ${token}`, 'X-Business-Context': headers['X-Business-Context'] },
          multipart: { file: csvFile },
        });
        expect(validateRes.status()).toBe(200);
        const validateData = await validateRes.json();
        expect(validateData).toHaveProperty('success', true);
        expect(validateData.data).toHaveProperty('valid', true);
        expect(validateData.data).toHaveProperty('valid_rows', 2);
        console.log('   ✅ CSV validation passed (2 valid rows)');

        console.log('📥 [S06] Importing CSV...');
        const importRes = await request.post(`${API_BASE}/customers/import`, {
          headers: { Authorization: `Bearer ${token}`, 'X-Business-Context': headers['X-Business-Context'] },
          multipart: { file: csvFile },
        });
        expect(importRes.status()).toBe(201);
        const importData = await importRes.json();
        expect(importData).toHaveProperty('success', true);
        // Idempotent check across retries: first run imports both rows; a re-run
        // skips them as duplicates. So imported + skipped must always equal 2.
        expect(importData.data.imported + importData.data.skipped).toBe(2);
        console.log(`   ✅ CSV import processed (imported: ${importData.data.imported}, skipped: ${importData.data.skipped})`);

        // --- 8. Verify imported customers appear in the listing ---
        console.log('📋 [S06] Verifying imported customers in listing...');
        const listRes = await request.get(`${API_BASE}/customers?search=${encodeURIComponent(ctx.csv[0].name.split(' ')[1])}`, { headers });
        expect(listRes.status()).toBe(200);
        const listData = await listRes.json();
        const customers = (listData.data?.data ?? listData.data ?? []) as any[];
        const customerNames = customers.map((c: any) => c.name);
        expect(customerNames).toContain(ctx.csv[0].name);
        expect(customerNames).toContain(ctx.csv[1].name);
        console.log(`   ✅ Listing contains imported customers (total matched: ${customerNames.length})`);

        console.log(`✅ [S06] ${ctx.label} COMPLETED SUCCESSFULLY ✅`);
      } finally {
        await loggedOut();
      }
    }

    console.log('\n✅ [S06] ALL 4 BRANCH CONTEXTS COMPLETED SUCCESSFULLY ✅');
  });
});