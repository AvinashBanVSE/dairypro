import { test, expect, chromium } from '@playwright/test';

/**
 * S03: Portal Owner — Business Setup, Management & System Settings
 *
 * Purpose: Create businesses + owners (ROOT dependency for all other suites),
 * then verify business management (statistics, CRUD) and system settings.
 *
 * Test 1 (UI): Creates Anand Dairy + Gokul Dairy Farm and their owners
 *              (Ramesh Patil / Suresh Deshmukh) via the UI.
 *              This is the ROOT data that every later suite depends on.
 * Test 2 (API): Verifies portal statistics, temp-business CRUD, and system
 *               settings read — without touching the two real test businesses.
 *
 * Duration: ~3 minutes
 * Dependencies: S01, S02
 */

test.describe.configure({ mode: 'serial' });

test.describe('S03 - Portal Owner Setup, Business Management & System Settings', () => {
  const API_BASE = 'http://localhost:8000/api/v1';
  const PORTAL_OWNER = { phone: '7507980750', password: 'Avinash@1003' };

  test('Portal Owner Setup - Complete Workflow (UI)', async () => {
    test.setTimeout(600000); // 10 minutes for entire workflow

    const browser = await chromium.launch({ headless: false });
    const context = await browser.newContext();
    const page = await context.newPage();

    try {
      // STEP 1: Login as Portal Owner
      console.log('🔐 [S03][STEP 1] Logging in as Portal Owner...');
      // Longer timeouts: right after migrate:fresh --seed the first login can be
      // slow (backend schema/cache rebuild + Vite recompile of the login route).
      await page.goto('http://localhost:3000/login', { waitUntil: 'networkidle', timeout: 45000 });

      await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('7507980750');
      await page.getByRole('textbox', { name: /Enter your password/i }).fill('Avinash@1003');
      await page.getByRole('button', { name: /Sign in/i }).click();

      await page.waitForURL(/dashboard/, { timeout: 30000 });
      await page.waitForLoadState('networkidle', { timeout: 30000 });
      console.log('✅ Portal Owner logged in successfully');

      // STEP 2: Create Business (1)
      console.log('\n📝 [S03][STEP 2] Creating Business (1)...');
      await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });

      const createBusiness1 = page.getByRole('link', { name: /Create Business/i });
      await createBusiness1.waitFor({ state: 'visible', timeout: 10000 });
      await createBusiness1.click();
      await page.waitForLoadState('networkidle');

      await page.getByPlaceholder(/Enter business name/i).fill('Anand Dairy');
      await page.getByPlaceholder(/Enter contact person name/i).fill('Ramesh Patil');
      await page.getByPlaceholder(/Enter phone number/i).fill('9000000001');
      await page.getByPlaceholder(/Enter email address/i).fill('ramesh.patil@ananddairy.in');
      await page.getByPlaceholder(/Enter business address/i).fill('12, Mahatma Gandhi Road, Shivaji Nagar, Pune, Maharashtra 411001');

      const createBiz1Btn = page.getByRole('button', { name: /Create Business/i });
      await createBiz1Btn.click();
      await page.waitForLoadState('networkidle', { timeout: 20000 });
      console.log('✅ Business 1 created');

      // STEP 3: Create Business Owner for Business (1)
      console.log('\n👤 [S03][STEP 3] Creating Business Owner for Business (1)...');
      await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });

      const allAddOwnerLinks = page.getByRole('link', { name: /Add Owner/i });
      const addOwnerCount = await allAddOwnerLinks.count();

      if (addOwnerCount > 0) {
        await allAddOwnerLinks.last().waitFor({ state: 'visible', timeout: 10000 });
        await allAddOwnerLinks.last().click();
        await page.waitForLoadState('networkidle', { timeout: 15000 });

        await page.getByPlaceholder(/Enter full name/i).fill('Ramesh Patil');
        await page.getByPlaceholder(/Enter phone number/i).fill('9000000001');
        await page.getByPlaceholder(/Enter email address/i).fill('ramesh.patil@ananddairy.in');
        await page.getByPlaceholder(/Enter password/i).fill('Password@123');

        const createOwner1Btn = page.getByRole('button', { name: /Create Business Owner/i });
        await createOwner1Btn.waitFor({ state: 'visible', timeout: 10000 });
        await createOwner1Btn.click();
        await page.waitForLoadState('networkidle', { timeout: 20000 });
        console.log('✅ Ramesh Patil created');
      } else {
        console.log('⚠️  No Add Owner links found for Business 1');
      }

      // STEP 4: Create Business (2)
      console.log('\n📝 [S03][STEP 4] Creating Business (2)...');
      await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });

      const createBusiness2 = page.getByRole('link', { name: /Create Business/i });
      await createBusiness2.waitFor({ state: 'visible', timeout: 10000 });
      await createBusiness2.click();
      await page.waitForLoadState('networkidle');

      await page.getByPlaceholder(/Enter business name/i).fill('Gokul Dairy Farm');
      await page.getByPlaceholder(/Enter contact person name/i).fill('Suresh Deshmukh');
      await page.getByPlaceholder(/Enter phone number/i).fill('9000000002');
      await page.getByPlaceholder(/Enter email address/i).fill('suresh.deshmukh@gokuldairy.in');
      await page.getByPlaceholder(/Enter business address/i).fill('45, Station Road, Nashik, Maharashtra 422001');

      const createBiz2Btn = page.getByRole('button', { name: /Create Business/i });
      await createBiz2Btn.click();
      await page.waitForLoadState('networkidle', { timeout: 20000 });
      console.log('✅ Business 2 created');

      await page.goto('http://localhost:3000/dashboard', { waitUntil: 'networkidle' });

      // STEP 5: Create Business Owner for Business (2)
      console.log('\n👤 [S03][STEP 5] Creating Business Owner for Business (2)...');
      await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });

      const allAddOwnerLinks2 = page.getByRole('link', { name: /Add Owner/i });
      const addOwnerCount2 = await allAddOwnerLinks2.count();

      if (addOwnerCount2 > 0) {
        await allAddOwnerLinks2.first().waitFor({ state: 'visible', timeout: 10000 });
        await allAddOwnerLinks2.first().click();
        await page.waitForLoadState('networkidle', { timeout: 15000 });

        await page.getByPlaceholder(/Enter full name/i).fill('Suresh Deshmukh');
        await page.getByPlaceholder(/Enter phone number/i).fill('9000000002');
        await page.getByPlaceholder(/Enter email address/i).fill('suresh.deshmukh@gokuldairy.in');
        await page.getByPlaceholder(/Enter password/i).fill('Password@123');

        const createOwner2Btn = page.getByRole('button', { name: /Create Business Owner/i });
        await createOwner2Btn.waitFor({ state: 'visible', timeout: 10000 });
        await createOwner2Btn.click();
        await page.waitForLoadState('networkidle', { timeout: 20000 });
        console.log('✅ Suresh Deshmukh created');
      } else {
        console.log('⚠️  No Add Owner links found for Business 2');
      }

      // STEP 6: Logout
      console.log('\n🔓 [S03][STEP 6] Logging out Portal Owner...');
      await page.goto('http://localhost:3000/dashboard', { waitUntil: 'networkidle' });

      const logoutBtn = page.getByRole('button', { name: /Logout/i });
      await logoutBtn.waitFor({ state: 'visible', timeout: 10000 });
      await logoutBtn.click();
      await page.waitForURL(/login/, { timeout: 10000 });
      await page.waitForLoadState('networkidle');
      console.log('✅ Portal Owner logged out successfully');

      console.log('\n✅ [S03] ALL PORTAL SETUP STEPS COMPLETED SUCCESSFULLY ✅');

    } catch (error) {
      console.error('❌ Error during Portal Owner setup:', error);
      await page.screenshot({ path: `test-results/s03-portal-setup-error-${Date.now()}.png` });
      throw error;
    } finally {
      await context.close();
      await browser.close();
    }
  });

  test('Business management: statistics, temp-business CRUD, system settings (API)', async ({ request }) => {
    test.setTimeout(60000);

    // --- 1. Login as portal owner ---
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: PORTAL_OWNER.phone, password: PORTAL_OWNER.password }
    });
    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    const token = loginData.data.token as string;
    const headers = { Authorization: `Bearer ${token}` };
    console.log('🔐 [S03] Portal owner logged in (API)');

    try {
      // --- 2. Verify the two setup businesses exist ---
      console.log('🔍 [S03] Verifying E2E Test Business 1/2 exist...');
      const listRes = await request.get(`${API_BASE}/portal/businesses`, { headers });
      expect(listRes.status()).toBe(200);
      const listData = await listRes.json();
      expect(listData).toHaveProperty('success', true);

      const businesses = (listData.data?.data ?? listData.data ?? []) as any[];
      const names = businesses.map((b: any) => b.business_name);
      expect(names).toContain('Anand Dairy');
      expect(names).toContain('Gokul Dairy Farm');
      console.log(`✅ Found businesses: ${names.join(', ')}`);

      // --- 3. Portal statistics ---
      console.log('📊 [S03] Verifying portal statistics...');
      const statsRes = await request.get(`${API_BASE}/portal/businesses/statistics`, { headers });
      expect(statsRes.status()).toBe(200);
      const statsData = await statsRes.json();
      expect(statsData).toHaveProperty('success', true);
      expect(statsData.data).toHaveProperty('total_businesses');
      expect(statsData.data.total_businesses).toBeGreaterThanOrEqual(2);
      console.log(`✅ Statistics: total_businesses=${statsData.data.total_businesses}`);

      // --- 4. Temp-business CRUD (create -> update -> delete) ---
      const tempName = 'E2E Temp Business CRUD';
      console.log('🏗️  [S03] Creating temp business for CRUD checks...');
      const createRes = await request.post(`${API_BASE}/portal/businesses`, {
        headers,
        data: {
          business_name: tempName,
          contact_person: 'Temp Contact',
          business_type: 'dairy',
          subscription_plan: 'basic',
          phone: '9099999999',
          address: 'Temp Address'
        }
      });
      expect(createRes.status()).toBe(201);
      const createData = await createRes.json();
      expect(createData).toHaveProperty('success', true);
      const tempId = createData.data.id as string;
      expect(createData.data).toHaveProperty('business_name', tempName);
      console.log(`✅ Temp business created (id: ${tempId})`);

      const updatedName = 'E2E Temp Business CRUD Updated';
      console.log('✏️  [S03] Updating temp business...');
      const updateRes = await request.put(`${API_BASE}/portal/businesses/${tempId}`, {
        headers,
        data: { business_name: updatedName }
      });
      expect(updateRes.status()).toBe(200);
      const updateData = await updateRes.json();
      expect(updateData).toHaveProperty('success', true);
      expect(updateData.data).toHaveProperty('business_name', updatedName);
      console.log('✅ Temp business updated');

      console.log('🗑️  [S03] Deleting temp business...');
      const deleteRes = await request.delete(`${API_BASE}/portal/businesses/${tempId}`, { headers });
      expect(deleteRes.status()).toBe(200);
      const deleteData = await deleteRes.json();
      expect(deleteData).toHaveProperty('success', true);
      console.log('✅ Temp business deleted (real test businesses untouched)');

      // --- 5. System settings read ---
      console.log('⚙️  [S03] Reading system settings...');
      const settingsRes = await request.get(`${API_BASE}/system-settings`, { headers });
      expect(settingsRes.status()).toBe(200);
      const settingsData = await settingsRes.json();
      expect(settingsData).toHaveProperty('success', true);
      expect(settingsData).toHaveProperty('data');
      console.log('✅ System settings retrieved');

    } finally {
      await request.post(`${API_BASE}/auth/logout`, { headers }).catch(() => {});
    }
  });
});
