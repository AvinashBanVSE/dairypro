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
 * 3. Verify DB connection (via API login attempt)
 * 
 * Duration: ~30 seconds
 * Dependencies: None
 */

test.describe('S01 - Environment & Health Smoke', () => {
  test('Backend health endpoint is reachable', async () => {
    test.setTimeout(30000); // 30 seconds
    
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();
    
    try {
      console.log('🔍 [S01] Checking backend health endpoint...');
      
      // Navigate to backend health endpoint
      const response = await page.goto('http://localhost:8000/', { 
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
    
    const browser = await chromium.launch({ headless: true });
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
  
  test('Database connection is verified (via API login)', async () => {
    test.setTimeout(30000); // 30 seconds
    
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();
    
    try {
      console.log('🔍 [S01] Verifying database connection via API login...');
      
      // Try to login with portal owner credentials
      // This verifies DB is reachable and credentials are valid
      const response = await page.request.post('http://localhost:8000/api/v1/auth/login', {
        data: {
          phone: '7507980750',
          password: 'Avinash@1003'
        }
      });
      
      expect(response.status()).toBe(200);
      
      const data = await response.json();
      expect(data).toHaveProperty('success', true);
      expect(data).toHaveProperty('data');
      expect(data.data).toHaveProperty('token');
      expect(data.data).toHaveProperty('user');
      expect(data.data.user).toHaveProperty('phone', '7507980750');
      
      console.log('✅ Database connection verified');
      console.log(`   Portal owner login successful`);
      console.log(`   Token received: ${data.data.token.substring(0, 20)}...`);
      
    } catch (error) {
      console.error('❌ Database connection check failed:', error);
      await page.screenshot({ path: `test-results/s01-db-connection-error-${Date.now()}.png` });
      throw error;
    } finally {
      await context.close();
      await browser.close();
    }
  });
});
