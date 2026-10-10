import { Page, APIRequestContext } from '@playwright/test';

export interface LoginCredentials {
  phone: string;
  password: string;
}

export interface UserContext {
  token?: string;
  user?: any;
  businessContext?: string;
  branchContext?: string;
}

/**
 * Authentication utilities for E2E tests
 */
export class AuthHelper {
  constructor(private page: Page, private apiContext?: APIRequestContext) {}

  /**
   * Login via UI
   */
  async loginViaUI(credentials: LoginCredentials): Promise<void> {
    await this.page.goto('/login', { waitUntil: 'domcontentloaded', timeout: 30000 });
    
    // Fill login form with robust selectors
    // FIXED: Use proper selector for phone input (not relying on accessible name)
    const phoneInput = await this.page.locator('input[type="text"], input[type="tel"], input[placeholder*="phone" i]').first();
    await phoneInput.waitFor({ state: 'visible', timeout: 10000 });
    await phoneInput.fill(credentials.phone);
    
    // CRITICAL FIX: Password fields are NOT textboxes! They have type="password"
    const passwordInput = await this.page.locator('input[type="password"]').first();
    await passwordInput.waitFor({ state: 'visible', timeout: 10000 });
    await passwordInput.fill(credentials.password);
    
    // Submit with multiple fallback selectors
    const submitButton = await this.page.locator('button[type="submit"], button:has-text("Sign in"), button:has-text("Login"), button:has-text("Submit")').first();
    await submitButton.waitFor({ state: 'visible', timeout: 10000 });
    await submitButton.click();
    
    // Wait for navigation with proper timeout
    await this.page.waitForURL(/dashboard/, { timeout: 15000 });
    
    // Wait for network to settle
    await this.page.waitForLoadState('networkidle', { timeout: 10000 });
    
    // Additional stabilization wait
    await this.page.waitForTimeout(1000);
  }

  /**
   * Login via API
   */
  async loginViaAPI(credentials: LoginCredentials): Promise<UserContext> {
    if (!this.apiContext) {
      throw new Error('API context not provided');
    }

    const response = await this.apiContext.post('/auth/login', {
      data: credentials
    });

    if (!response.ok()) {
      throw new Error(`Login failed: ${response.status()}`);
    }

    const data = await response.json();
    return {
      token: data.data.token,
      user: data.data.user
    };
  }

  /**
   * Logout
   */
  async logout(): Promise<void> {
    // FIXED: Use flexible selector for logout button
    const logoutButton = await this.page.locator('button:has-text("Logout"), button:has-text("Log out"), a:has-text("Logout")').first();
    
    if (await logoutButton.isVisible({ timeout: 5000 })) {
      await logoutButton.click();
      await this.page.waitForURL(/login/, { timeout: 10000 });
      await this.page.waitForTimeout(1000);
    } else {
      console.warn('Logout button not found');
    }
  }

  /**
   * Check if logged in
   */
  async isLoggedIn(): Promise<boolean> {
    try {
      await this.page.waitForSelector('text=Logout', { timeout: 2000 });
      return true;
    } catch {
      return false;
    }
  }

  /**
   * Set business context
   */
  async setBusinessContext(businessName: string): Promise<void> {
    // FIXED: Use flexible selector for business dropdown
    const businessSelector = await this.page.locator('button:has-text("All Businesses"), button:has-text("Business")').first();
    await businessSelector.waitFor({ state: 'visible', timeout: 5000 });
    await businessSelector.click();
    
    // Wait for dropdown to open
    await this.page.waitForTimeout(500);
    
    // Select business with flexible matching
    const businessOption = await this.page.locator(`button:has-text("${businessName}"), [role="menuitem"]:has-text("${businessName}")`).first();
    await businessOption.waitFor({ state: 'visible', timeout: 5000 });
    await businessOption.click();
    
    // Wait for context to update and page to stabilize
    await this.page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
    await this.page.waitForTimeout(2000);
  }

  /**
   * Set branch context
   */
  async setBranchContext(branchName: string): Promise<void> {
    try {
      const branchSelector = await this.page.getByRole('button', { name: /All Branches|Main Branch/ }).first();
      await branchSelector.waitFor({ state: 'visible', timeout: 10000 });
      await branchSelector.click();
      
      await this.page.waitForTimeout(800);
      
      const branchOption = this.page.getByRole('button', { name: new RegExp(branchName, 'i') }).first();
      await branchOption.waitFor({ state: 'visible', timeout: 10000 });
      await branchOption.click();
      
      await this.page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
      await this.page.waitForTimeout(1500);
    } catch (error) {
      console.error(`Failed to set branch context to "${branchName}":`, error);
      throw error;
    }
  }

  /**
   * Get current mode (Portal, Business, Branch)
   */
  async getCurrentMode(): Promise<string> {
    const modeText = await this.page.locator('text=/Portal Mode|Business Mode|Branch Mode/i').textContent();
    return modeText?.trim() || 'unknown';
  }
}

/**
 * Test credentials
 *
 * These MUST match what portal-setup.spec.ts actually creates:
 * portal owner (seeded), Business 1/2 owners (9000000001 / 9000000002).
 */
export const TEST_CREDENTIALS = {
  portalOwner: {
    phone: '7507980750',
    password: 'Avinash@1003'
  },
  businessOwner1: {
    phone: '9000000001',
    password: 'Password@123'
  },
  businessOwner2: {
    phone: '9000000002',
    password: 'Password@123'
  }
};
