import { test, expect } from '@playwright/test';

/**
 * S04: Branch Management & Context Switching
 *
 * Purpose: Verify branch CRUD, switching, statistics, and tenant-context
 * enforcement for branches.
 *
 * Test 1 (portal owner): Creates "Branch 2" for BOTH test businesses (data
 *   needed by later suites), then verifies listing, statistics, and update.
 * Test 2 (business owner 1): Creates + deletes a temp branch; verifies a
 *   forged X-Branch-Context header (branch not owned by the user) is rejected
 *   with 403.
 * Test 3 (business owner 1): Switches branch to Branch 2 and back to Main
 *   Branch (restores state for later suites).
 *
 * Duration: ~3 minutes
 * Dependencies: S03
 */

test.describe.configure({ mode: 'serial' });

test.describe('S04 - Branch Management & Context Switching', () => {
  const API_BASE = 'http://localhost:8000/api/v1';
  const PORTAL_OWNER = { phone: '7507980750', password: 'Avinash@1003' };
  const OWNER_1 = { phone: '9000000001', password: 'Password@123' };

  test('Portal owner creates Branch 2 for both businesses + verifies management (API)', async ({ request }) => {
    test.setTimeout(90000);

    // --- Login as portal owner ---
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: PORTAL_OWNER.phone, password: PORTAL_OWNER.password }
    });
    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    const token = loginData.data.token as string;
    const headers = { Authorization: `Bearer ${token}` };
    console.log('🔐 [S04] Portal owner logged in (API)');

    try {
      // --- Find the two test businesses ---
      const listRes = await request.get(`${API_BASE}/portal/businesses`, { headers });
      expect(listRes.status()).toBe(200);
      const listData = await listRes.json();
      const businesses = (listData.data?.data ?? listData.data ?? []) as any[];

      const biz1 = businesses.find((b: any) => b.business_name === 'E2E Test Business 1');
      const biz2 = businesses.find((b: any) => b.business_name === 'E2E Test Business 2');
      expect(biz1, 'E2E Test Business 1 must exist (run S03 first)').toBeTruthy();
      expect(biz2, 'E2E Test Business 2 must exist (run S03 first)').toBeTruthy();
      console.log(`✅ Found Business 1 (${biz1.id}) and Business 2 (${biz2.id})`);

      // --- Create Branch 2 for Business 1 (matches the legacy UI naming) ---
      console.log('🏗️  [S04] Creating "E2E Test Business 1 - Branch 2"...');
      const b1BranchRes = await request.post(`${API_BASE}/branches`, {
        headers: { ...headers, 'X-Business-Context': biz1.id },
        data: {
          name: 'E2E Test Business 1 - Branch 2',
          code: 'BRANCH2',
          address: 'Branch 2 Location, Test City, State',
          is_active: true
        }
      });
      expect(b1BranchRes.status()).toBe(201);
      const b1Branch = await b1BranchRes.json();
      expect(b1Branch).toHaveProperty('success', true);
      const branch1Id = b1Branch.data.id as string;
      console.log(`✅ Branch 2 for Business 1 created (id: ${branch1Id})`);

      // --- Create Branch 2 for Business 2 (matches the legacy UI naming) ---
      console.log('🏗️  [S04] Creating "E2E Test Business 2 - Branch 2"...');
      const b2BranchRes = await request.post(`${API_BASE}/branches`, {
        headers: { ...headers, 'X-Business-Context': biz2.id },
        data: {
          name: 'E2E Test Business 2 - Branch 2',
          code: 'B2-BRANCH2',
          address: 'Branch 2 Location, Test City, State',
          is_active: true
        }
      });
      expect(b2BranchRes.status()).toBe(201);
      const b2Branch = await b2BranchRes.json();
      expect(b2Branch).toHaveProperty('success', true);
      console.log(`✅ Branch 2 for Business 2 created (id: ${b2Branch.data.id})`);

      // --- Available branches scoped to Business 1 ---
      console.log('📋 [S04] Verifying available branches for Business 1...');
      const availableRes = await request.get(`${API_BASE}/branches/available`, {
        headers: { ...headers, 'X-Business-Context': biz1.id }
      });
      expect(availableRes.status()).toBe(200);
      const availableData = await availableRes.json();
      const branches = availableData.data as any[];
      const branchNames = branches.map((b: any) => b.name);
      expect(branchNames).toContain('E2E Test Business 1 - Main Branch');
      expect(branchNames).toContain('E2E Test Business 1 - Branch 2');
      console.log(`✅ Available branches: ${branchNames.join(', ')}`);

      // --- Branch statistics ---
      console.log('📊 [S04] Verifying branch statistics...');
      const statsRes = await request.get(`${API_BASE}/branches/${branch1Id}/statistics`, {
        headers: { ...headers, 'X-Business-Context': biz1.id }
      });
      expect(statsRes.status()).toBe(200);
      const statsData = await statsRes.json();
      expect(statsData).toHaveProperty('success', true);
      expect(statsData.data).toHaveProperty('users_count');
      expect(statsData.data).toHaveProperty('customers_count');
      console.log('✅ Branch statistics retrieved');

      // --- Update the branch (address) ---
      console.log('✏️  [S04] Updating Branch 2 address...');
      const updateRes = await request.put(`${API_BASE}/branches/${branch1Id}`, {
        headers: { ...headers, 'X-Business-Context': biz1.id },
        data: { address: 'Updated Branch 2 Address, City' }
      });
      expect(updateRes.status()).toBe(200);
      const updateData = await updateRes.json();
      expect(updateData).toHaveProperty('success', true);
      expect(updateData.data).toHaveProperty('address', 'Updated Branch 2 Address, City');
      console.log('✅ Branch updated');

      // Branch 2 is intentionally NOT deleted — later suites operate on it.
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });

  test('Business owner branch CRUD + forged branch-context rejection (API)', async ({ request }) => {
    test.setTimeout(90000);

    // --- Login as Business Owner 1 ---
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: OWNER_1.phone, password: OWNER_1.password }
    });
    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    const token = loginData.data.token as string;
    const headers = { Authorization: `Bearer ${token}` };
    const ownerBusinessId = loginData.data.user.business?.id as string;
    expect(ownerBusinessId).toBeTruthy();
    console.log(`🔐 [S04] Business Owner 1 logged in (business_id: ${ownerBusinessId})`);

    try {
      // --- Create a temp branch (owner's own business) ---
      const tempCode = `TMP${Date.now().toString().slice(-6)}`;
      console.log(`🏗️  [S04] Creating temp branch (code: ${tempCode})...`);
      const createRes = await request.post(`${API_BASE}/branches`, {
        headers,
        data: { name: 'E2E Temp Branch', code: tempCode, address: 'Temp Address' }
      });
      expect(createRes.status()).toBe(201);
      const createData = await createRes.json();
      expect(createData).toHaveProperty('success', true);
      const tempBranchId = createData.data.id as string;
      console.log(`✅ Temp branch created (id: ${tempBranchId})`);

      // --- Delete the temp branch ---
      console.log('🗑️  [S04] Deleting temp branch...');
      const deleteRes = await request.delete(`${API_BASE}/branches/${tempBranchId}`, { headers });
      expect(deleteRes.status()).toBe(200);
      const deleteData = await deleteRes.json();
      expect(deleteData).toHaveProperty('success', true);
      console.log('✅ Temp branch deleted');

      // --- Forged branch context must be rejected (403) ---
      // EnforceBusinessBinding: a branch context must belong to the user's own
      // business; a non-existent UUID cannot be found -> 403.
      console.log('🔒 [S04] Verifying forged branch context is rejected...');
      const forgedRes = await request.get(`${API_BASE}/branches`, {
        headers: { ...headers, 'X-Branch-Context': '00000000-0000-0000-0000-000000000000' }
      });
      expect(forgedRes.status()).toBe(403);
      const forgedData = await forgedRes.json();
      expect(forgedData).toHaveProperty('error', 'Invalid branch context');
      console.log('✅ Forged branch context correctly rejected with 403');
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });

  test('Business owner switches branch and switches back (API)', async ({ request }) => {
    test.setTimeout(60000);

    // --- Login as Business Owner 1 ---
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: OWNER_1.phone, password: OWNER_1.password }
    });
    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    const token = loginData.data.token as string;
    const headers = { Authorization: `Bearer ${token}` };
    const mainBranchId = loginData.data.user.branch?.id as string;
    const mainBranchName = loginData.data.user.branch?.name as string;
    expect(mainBranchId).toBeTruthy();
    console.log(`🔐 [S04] Business Owner 1 logged in (current branch: ${mainBranchName})`);

    try {
      // --- Find Branch 2 in the owner's available branches ---
      const availableRes = await request.get(`${API_BASE}/branches/available`, { headers });
      expect(availableRes.status()).toBe(200);
      const availableData = await availableRes.json();
      const branches = availableData.data as any[];
      const branch2 = branches.find((b: any) => b.name === 'E2E Test Business 1 - Branch 2');
      expect(branch2, 'Branch 2 must exist (created in S04 test 1)').toBeTruthy();
      console.log(`✅ Found Branch 2 (id: ${branch2.id})`);

      // --- Switch to Branch 2 ---
      console.log('🔄 [S04] Switching to Branch 2...');
      const switchRes = await request.post(`${API_BASE}/branches/switch`, {
        headers,
        data: { branch_id: branch2.id }
      });
      expect(switchRes.status()).toBe(200);
      const switchData = await switchRes.json();
      expect(switchData).toHaveProperty('success', true);
      expect(switchData.data.user.branch).toHaveProperty('name', 'E2E Test Business 1 - Branch 2');
      console.log('✅ Switched to Branch 2');

      // --- Switch back to the Main Branch (restore state) ---
      console.log('🔄 [S04] Switching back to Main Branch...');
      const switchBackRes = await request.post(`${API_BASE}/branches/switch`, {
        headers,
        data: { branch_id: mainBranchId }
      });
      expect(switchBackRes.status()).toBe(200);
      const switchBackData = await switchBackRes.json();
      expect(switchBackData).toHaveProperty('success', true);
      expect(switchBackData.data.user.branch).toHaveProperty('name', mainBranchName);
      console.log('✅ Switched back to Main Branch (state restored)');
    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });
});
