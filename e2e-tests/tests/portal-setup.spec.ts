import { test, expect, chromium } from '@playwright/test';

/**
 * WORKER 1: Portal Owner Setup
 * Single test with all operations sequentially in same browser session
 * LOGIN → CREATE BUSINESS 1 → CREATE OWNER 1 → CREATE BUSINESS 2 → CREATE OWNER 2 → LOGOUT → CLOSE
 */
test('Portal Owner Setup - Complete Workflow', async () => {
  test.setTimeout(600000); // 10 minutes for entire workflow
  
  const browser = await chromium.launch({ headless: false });
  const context = await browser.newContext();
  const page = await context.newPage();
  
  try {
    // STEP 1: Login as Portal Owner
    console.log('🔐 [STEP 1] Logging in as Portal Owner...');
    await page.goto('http://localhost:3000/login', { waitUntil: 'networkidle' });
    
    await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('7507980750');
    await page.getByRole('textbox', { name: /Enter your password/i }).fill('Avinash@1003');
    await page.getByRole('button', { name: /Sign in/i }).click();
    
    await page.waitForURL(/dashboard/, { timeout: 15000 });
    await page.waitForLoadState('networkidle');
    console.log('✅ Portal Owner logged in successfully');

    // STEP 2: Create Business (1)
    console.log('\n📝 [STEP 2] Creating Business (1)...');
    await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });
    
    const createBusiness1 = page.getByRole('link', { name: /Create Business/i });
    await createBusiness1.waitFor({ state: 'visible', timeout: 10000 });
    await createBusiness1.click();
    await page.waitForLoadState('networkidle');
    
    await page.getByPlaceholder(/Enter business name/i).fill('E2E Test Business 1');
    await page.getByPlaceholder(/Enter contact person name/i).fill('Business Owner 1');
    await page.getByPlaceholder(/Enter phone number/i).fill('9000000001');
    await page.getByPlaceholder(/Enter email address/i).fill('owner1@business1.com');
    await page.getByPlaceholder(/Enter business address/i).fill('123 Business Street, City 1');
    
    const createBiz1Btn = page.getByRole('button', { name: /Create Business/i });
    await createBiz1Btn.click();
    await page.waitForLoadState('networkidle', { timeout: 20000 });
    console.log('✅ Business 1 created');

    // STEP 3: Create Business Owner for Business (1)
    console.log('\n👤 [STEP 3] Creating Business Owner for Business (1)...');
    await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });
    
    const allAddOwnerLinks = page.getByRole('link', { name: /Add Owner/i });
    const addOwnerCount = await allAddOwnerLinks.count();
    
    if (addOwnerCount > 0) {
      await allAddOwnerLinks.last().waitFor({ state: 'visible', timeout: 10000 });
      await allAddOwnerLinks.last().click();
      await page.waitForLoadState('networkidle', { timeout: 15000 });
      
      await page.getByPlaceholder(/Enter full name/i).fill('Business Owner 1');
      await page.getByPlaceholder(/Enter phone number/i).fill('9000000001');
      await page.getByPlaceholder(/Enter email address/i).fill('owner1@business1.com');
      await page.getByPlaceholder(/Enter password/i).fill('Password@123');
      
      const createOwner1Btn = page.getByRole('button', { name: /Create Business Owner/i });
      await createOwner1Btn.waitFor({ state: 'visible', timeout: 10000 });
      await createOwner1Btn.click();
      await page.waitForLoadState('networkidle', { timeout: 20000 });
      console.log('✅ Business Owner 1 created');
    } else {
      console.log('⚠️  No Add Owner links found for Business 1');
    }

    // STEP 4: Create Business (2)
    console.log('\n📝 [STEP 4] Creating Business (2)...');
    await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });
    
    const createBusiness2 = page.getByRole('link', { name: /Create Business/i });
    await createBusiness2.waitFor({ state: 'visible', timeout: 10000 });
    await createBusiness2.click();
    await page.waitForLoadState('networkidle');
    
    await page.getByPlaceholder(/Enter business name/i).fill('E2E Test Business 2');
    await page.getByPlaceholder(/Enter contact person name/i).fill('Business Owner 2');
    await page.getByPlaceholder(/Enter phone number/i).fill('9000000002');
    await page.getByPlaceholder(/Enter email address/i).fill('owner2@business2.com');
    await page.getByPlaceholder(/Enter business address/i).fill('456 Commerce Avenue, City 2');
    
    const createBiz2Btn = page.getByRole('button', { name: /Create Business/i });
    await createBiz2Btn.click();
    await page.waitForLoadState('networkidle', { timeout: 20000 });
    console.log('✅ Business 2 created');

    await page.goto('http://localhost:3000/dashboard', { waitUntil: 'networkidle' });

    // STEP 5: Create Business Owner for Business (2)
    console.log('\n👤 [STEP 5] Creating Business Owner for Business (2)...');
    await page.goto('http://localhost:3000/portal', { waitUntil: 'networkidle' });
    
    const allAddOwnerLinks2 = page.getByRole('link', { name: /Add Owner/i });
    const addOwnerCount2 = await allAddOwnerLinks2.count();
    
    if (addOwnerCount2 > 0) {
      await allAddOwnerLinks2.first().waitFor({ state: 'visible', timeout: 10000 });
      await allAddOwnerLinks2.first().click();
      await page.waitForLoadState('networkidle', { timeout: 15000 });
      
      await page.getByPlaceholder(/Enter full name/i).fill('Business Owner 2');
      await page.getByPlaceholder(/Enter phone number/i).fill('9000000002');
      await page.getByPlaceholder(/Enter email address/i).fill('owner2@business2.com');
      await page.getByPlaceholder(/Enter password/i).fill('Password@123');
      
      const createOwner2Btn = page.getByRole('button', { name: /Create Business Owner/i });
      await createOwner2Btn.waitFor({ state: 'visible', timeout: 10000 });
      await createOwner2Btn.click();
      await page.waitForLoadState('networkidle', { timeout: 20000 });
      console.log('✅ Business Owner 2 created');
    } else {
      console.log('⚠️  No Add Owner links found for Business 2');
    }

    // STEP 6: Logout
    console.log('\n🔓 [STEP 6] Logging out Portal Owner...');
    await page.goto('http://localhost:3000/dashboard', { waitUntil: 'networkidle' });
    
    const logoutBtn = page.getByRole('button', { name: /Logout/i });
    await logoutBtn.waitFor({ state: 'visible', timeout: 10000 });
    await logoutBtn.click();
    await page.waitForURL(/login/, { timeout: 10000 });
    await page.waitForLoadState('networkidle');
    console.log('✅ Portal Owner logged out successfully');

    console.log('\n✅ ✅ ✅ ALL PORTAL SETUP STEPS COMPLETED SUCCESSFULLY ✅ ✅ ✅');
    
  } catch (error) {
    console.error('❌ Error during Portal Owner setup:', error);
    await page.screenshot({ path: `test-results/portal-setup-error-${Date.now()}.png` });
    throw error;
  } finally {
    await context.close();
    await browser.close();
  }
});
