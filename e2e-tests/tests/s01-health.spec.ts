import { test, expect, chromium } from '@playwright/test';

/**
 * S01: Environment & Health Smoke Test
 * 
 * Purpose: Verify servers are up, DB is reachable, frontend loads.
 * This is the GATE suite — if this fails, no other suite should run.
 * 
 * Operations:
 * 1. Check backend health endpoint (GET /)
 * 2. Check frontend login page renders
 *
 * Duration: ~20 seconds
 * Dependencies: None
 * NOTE: Runs headed so the browser is visible (per project requirement).
 * NOTE: DB reachability is verified by S02 (auth/login), so no duplicate
 *       login smoke test is needed here.
 */

test.describe('S01 - Environment & Health Smoke', () => {
  test('Backend health endpoint is reachable', async () => {
    test.setTimeout(30000); // 30 seconds

    const browser = await chromium.launch({ headless: false });
    const context = await browser.newContext();
    const page = await context.newPage();
    
    try {
      console.log('🔍 [S01] Checking backend health endpoint...');
      
      // Navigate to backend health endpoint
      const response = await page.goto('http://localhost:8010/', { 
        waitUntil: 'networkidle',
        timeout: 10000 
      });
      
      expect(response).not.toBeNull();
      expect(response!.status()).toBe(200);
      
      // Verify response content
      const content = await response!.json();
      expect(content).toHaveProperty('success', true);
      expect(content).toHaveProperty('message', 'DairyPro API is running');
      expect(content).toHaveProperty('api_base', '/api/v1');
      
      console.log('✅ Backend health endpoint is reachable');
      console.log(`   Response: ${JSON.stringify(content)}`);
      
    } catch (error) {
      console.error('❌ Backend health check failed:', error);
      await page.screenshot({ path: `test-results/s01-backend-health-error-${Date.now()}.png` });
      throw error;
    } finally {
      await context.close();
      await browser.close();
    }
  });
  
  test('Frontend login page renders', async () => {
    test.setTimeout(30000); // 30 seconds

    const browser = await chromium.launch({ headless: false });
    const context = await browser.newContext();
    const page = await context.newPage();

    try {
      console.log('🔍 [S01] Checking frontend login page...');

      // Navigate to frontend login page
      const response = await page.goto('http://localhost:3000/login', {
        waitUntil: 'networkidle',
        timeout: 15000
      });

      expect(response).not.toBeNull();
      expect(response!.status()).toBe(200);

      // Verify login form is visible
      const phoneInput = page.getByRole('textbox', { name: /Enter your phone number/i });
      await phoneInput.waitFor({ state: 'visible', timeout: 10000 });

      const passwordInput = page.getByRole('textbox', { name: /Enter your password/i });
      await passwordInput.waitFor({ state: 'visible', timeout: 10000 });

      const signInButton = page.getByRole('button', { name: /Sign in/i });
      await signInButton.waitFor({ state: 'visible', timeout: 10000 });

      console.log('✅ Frontend login page renders correctly');
      console.log('   - Phone input visible');
      console.log('   - Password input visible');
      console.log('   - Sign in button visible');

    } catch (error) {
      console.error('❌ Frontend login page check failed:', error);
      await page.screenshot({ path: `test-results/s01-frontend-login-error-${Date.now()}.png` });
      throw error;
    } finally {
      await context.close();
      await browser.close();
    }
  });
});
