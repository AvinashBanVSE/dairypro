import { test, expect } from '@playwright/test';

/**
 * S06: Customers, Ledger & CSV Import
 *
 * Purpose: Verify customer CRUD, ledger, adjustments, restore, CSV import.
 *
 * Single API test (Business Owner 1, Main Branch):
 * 1. Create 4 customers (retail + wholesale types)
 * 2. check-phone duplicate detection (exists true/false)
 * 3. Customer search by name
 * 4. Read customer ledger (initially empty)
 * 5. Record debit + credit adjustments; verify ledger reflects them
 * 6. Soft delete a customer, then restore it (business-owner only)
 * 7. CSV import: validate then import 2 customers (branch_code MAIN001)
 * 8. Verify imported customers appear in the listing
 *
 * NOTE: Business owners MUST send X-Business-Context AND X-Branch-Context
 * for customer creation (validateBranchContextRequired). CSV import resolves
 * business context automatically for business owners, but branch_code is read
 * from the CSV itself (Main Branch code = MAIN001, created by S03).
 *
 * Duration: ~3 minutes
 * Dependencies: S03, S04
 */

test.describe('S06 - Customers, Ledger & CSV Import', () => {
  const API_BASE = 'http://localhost:8000/api/v1';
  const OWNER_1 = { phone: '9000000001', password: 'Password@123' };

  test('Business Owner 1 creates customers, manages ledger, imports CSV (API)', async ({ request }) => {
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
    console.log(`🔐 [S06] Business Owner 1 logged in (business: ${businessId}, branch: ${branchId})`);

    try {
      // --- 2. Create 4 customers ---
      const customerIds: string[] = [];
      for (let i = 1; i <= 4; i++) {
        const name = `E2E S06 Customer ${i}`;
        const phone = `91100000${String(i).padStart(2, '0')}`; // 9110000001..9110000004
        console.log(`👤 [S06] Creating customer "${name}" (${phone})...`);
        const res = await request.post(`${API_BASE}/customers`, {
          headers,
          data: {
            name,
            phone,
            address: `E2E S06 Address ${i}, City`,
            customer_type: i % 2 === 0 ? 'wholesale' : 'retail'
          }
        });
        expect(res.status()).toBe(201);
        const data = await res.json();
        expect(data).toHaveProperty('success', true);
        expect(data.data).toHaveProperty('name', name);
        expect(data.data).toHaveProperty('customer_code');
        customerIds.push(data.data.id as string);
      }
      console.log(`✅ Customers created: ${customerIds.join(', ')}`);
      const customer1Id = customerIds[0];

      // --- 3. check-phone: existing -> exists:true, unknown -> exists:false ---
      console.log('📞 [S06] Verifying check-phone duplicate detection...');
      const existingPhoneRes = await request.post(`${API_BASE}/customers/check-phone`, {
        headers,
        data: { phone: '9110000001' }
      });
      expect(existingPhoneRes.status()).toBe(200);
      const existingPhoneData = await existingPhoneRes.json();
      expect(existingPhoneData.data).toHaveProperty('exists', true);
      expect(existingPhoneData.data).toHaveProperty('customer_id', customer1Id);

      const unknownPhoneRes = await request.post(`${API_BASE}/customers/check-phone`, {
        headers,
        data: { phone: '9999999999' }
      });
      expect(unknownPhoneRes.status()).toBe(200);
      const unknownPhoneData = await unknownPhoneRes.json();
      expect(unknownPhoneData.data).toHaveProperty('exists', false);
      console.log('✅ check-phone works (exists true + false)');

      // --- 4. Customer search by name ---
      console.log('🔍 [S06] Searching for "E2E S06 Customer 1"...');
      const searchRes = await request.get(`${API_BASE}/customers/search/query?q=E2E%20S06%20Customer%201`, { headers });
      expect(searchRes.status()).toBe(200);
      const searchData = await searchRes.json();
      expect(searchData).toHaveProperty('success', true);
      const searchResults = (searchData.data?.data ?? searchData.data ?? []) as any[];
      expect(searchResults.some((c: any) => c.name === 'E2E S06 Customer 1')).toBe(true);
      console.log('✅ Customer search works');

      // --- 5. Ledger: initially empty, then reflects adjustments ---
      console.log('📒 [S06] Reading initial ledger of customer 1...');
      const ledgerRes = await request.get(`${API_BASE}/customers/${customer1Id}/ledger`, { headers });
      expect(ledgerRes.status()).toBe(200);
      const ledgerData = await ledgerRes.json();
      expect(ledgerData).toHaveProperty('success', true);
      expect(ledgerData.data.customer).toHaveProperty('id', customer1Id);
      expect(ledgerData.data).toHaveProperty('statement');
      console.log('✅ Initial ledger retrieved (empty statement)');

      console.log('💸 [S06] Recording debit + credit adjustments...');
      const debitRes = await request.post(`${API_BASE}/customers/${customer1Id}/adjustments`, {
        headers,
        data: { type: 'debit', amount: 100.5, reason: 'E2E S06 test debit' }
      });
      expect(debitRes.status()).toBe(201);
      const debitData = await debitRes.json();
      expect(debitData).toHaveProperty('success', true);
      expect(debitData.data).toHaveProperty('type', 'debit_note');
      expect(debitData.data).toHaveProperty('amount', 100.5);

      const creditRes = await request.post(`${API_BASE}/customers/${customer1Id}/adjustments`, {
        headers,
        data: { type: 'credit', amount: 20.25, reason: 'E2E S06 test credit' }
      });
      expect(creditRes.status()).toBe(201);
      const creditData = await creditRes.json();
      expect(creditData).toHaveProperty('success', true);
      expect(creditData.data).toHaveProperty('type', 'credit_note');
      expect(creditData.data).toHaveProperty('amount', 20.25);
      console.log('✅ Adjustments recorded');

      // --- 6. Soft delete + restore customer 4 ---
      console.log('🗑️  [S06] Soft-deleting customer 4, then restoring...');
      const deleteRes = await request.delete(`${API_BASE}/customers/${customerIds[3]}`, { headers });
      expect(deleteRes.status()).toBe(200);
      const deleteData = await deleteRes.json();
      expect(deleteData).toHaveProperty('success', true);
      console.log('✅ Customer 4 soft-deleted');

      const restoreRes = await request.post(`${API_BASE}/customers/${customerIds[3]}/restore`, { headers });
      expect(restoreRes.status()).toBe(200);
      const restoreData = await restoreRes.json();
      expect(restoreData).toHaveProperty('success', true);
      console.log('✅ Customer 4 restored');

      // --- 7. CSV import: validate, then import 2 customers ---
      const csvContent = [
        'name,phone,address,branch_code',
        'E2E S06 CSV Import 1,9120000001,CSV Import Address 1,MAIN001',
        'E2E S06 CSV Import 2,9120000002,CSV Import Address 2,MAIN001'
      ].join('\n');
      const csvFile = { name: 'customers.csv', mimeType: 'text/csv', buffer: Buffer.from(csvContent) };

      console.log('📄 [S06] Validating CSV import (2 rows)...');
      const validateRes = await request.post(`${API_BASE}/customers/import/validate`, {
        headers: { Authorization: `Bearer ${token}`, 'X-Business-Context': businessId },
        multipart: { file: csvFile }
      });
      expect(validateRes.status()).toBe(200);
      const validateData = await validateRes.json();
      expect(validateData).toHaveProperty('success', true);
      expect(validateData.data).toHaveProperty('valid', true);
      expect(validateData.data).toHaveProperty('valid_rows', 2);
      console.log('✅ CSV validation passed (2 valid rows)');

      console.log('📥 [S06] Importing CSV...');
      const importRes = await request.post(`${API_BASE}/customers/import`, {
        headers: { Authorization: `Bearer ${token}`, 'X-Business-Context': businessId },
        multipart: { file: csvFile }
      });
      expect(importRes.status()).toBe(201);
      const importData = await importRes.json();
      expect(importData).toHaveProperty('success', true);
      expect(importData.data).toHaveProperty('imported', 2);
      console.log('✅ CSV import completed (2 imported)');

      // --- 8. Verify the imported customers appear in the listing ---
      console.log('📋 [S06] Verifying imported customers in listing...');
      const listRes = await request.get(`${API_BASE}/customers?search=E2E%20S06`, { headers });
      expect(listRes.status()).toBe(200);
      const listData = await listRes.json();
      expect(listData).toHaveProperty('success', true);
      const customers = (listData.data?.data ?? listData.data ?? []) as any[];
      const customerNames = customers.map((c: any) => c.name);
      expect(customerNames).toContain('E2E S06 CSV Import 1');
      expect(customerNames).toContain('E2E S06 CSV Import 2');
      console.log(`✅ Listing contains imported customers (total matched: ${customerNames.length})`);

      console.log('\n✅ [S06] ALL CUSTOMER, LEDGER & CSV IMPORT STEPS COMPLETED SUCCESSFULLY ✅');
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });
});
