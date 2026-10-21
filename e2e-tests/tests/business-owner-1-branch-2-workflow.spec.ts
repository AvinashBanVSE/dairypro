import { test, expect, Page, chromium } from '@playwright/test';
import * as path from 'path';
import * as fs from 'fs';

// Test: Business Owner 1 - Branch 2 - Complete Workflow
// Creates and populates a second branch with distinct data
// IMPORTANT: This test REQUIRES portal-setup to complete first
test.describe.configure({ mode: 'serial' });
test.describe('Business Owner 1 - Branch 2 Workflow', () => {
  /**
   * WORKER 3: Business Owner 1 - Branch 2 Complete Workflow
   * Creates a new branch and populates it with data
   * SELECT BRANCH → CREATE CUSTOMERS → CREATE TAXONOMY → CREATE PRODUCTS → CREATE SUBSCRIPTIONS → CREATE SUPPLIERS → LOGOUT
   */

  interface LogEntry {
    timestamp: string;
    step: string;
    type: 'navigation' | 'network' | 'console' | 'action' | 'error' | 'info';
    details: any;
  }

class TestLogger {
  private logs: LogEntry[] = [];
  private stepCounter = 0;
  private currentStep = '';

  setStep(stepName: string) {
    this.stepCounter++;
    this.currentStep = `[STEP ${this.stepCounter}] ${stepName}`;
    console.log(`\n${'='.repeat(80)}\n${this.currentStep}\n${'='.repeat(80)}`);
    this.log('info', this.currentStep);
  }

  log(type: LogEntry['type'], details: any) {
    const entry: LogEntry = {
      timestamp: new Date().toISOString(),
      step: this.currentStep,
      type,
      details
    };
    this.logs.push(entry);
    
    const icon = this.getIcon(type);
    console.log(`${icon} [${type.toUpperCase()}] ${JSON.stringify(details, null, 2)}`);
  }

  private getIcon(type: LogEntry['type']): string {
    const icons = {
      navigation: '🌐',
      network: '📡',
      console: '💬',
      action: '⚡',
      error: '❌',
      info: 'ℹ️'
    };
    return icons[type] || '📝';
  }

  getReport(): string {
    const sections: string[] = [];
    
    sections.push('# Business Owner 1 - Branch 2 Workflow Execution Report');
    sections.push(`\nGenerated: ${new Date().toLocaleString()}`);
    sections.push(`Total Log Entries: ${this.logs.length}`);
    sections.push('\n' + '='.repeat(100) + '\n');

    const stepGroups = new Map<string, LogEntry[]>();
    this.logs.forEach(log => {
      if (!stepGroups.has(log.step)) {
        stepGroups.set(log.step, []);
      }
      stepGroups.get(log.step)!.push(log);
    });

    stepGroups.forEach((logs, step) => {
      sections.push(`\n## ${step || 'Initialization'}\n`);
      
      const info = logs.filter(l => l.type === 'info');
      const navigation = logs.filter(l => l.type === 'navigation');
      const network = logs.filter(l => l.type === 'network');
      const actions = logs.filter(l => l.type === 'action');
      const errors = logs.filter(l => l.type === 'error');

      if (info.length > 0) {
        sections.push('### ℹ️ Information');
        info.forEach(log => {
          sections.push(`- ${log.timestamp}: ${JSON.stringify(log.details)}`);
        });
        sections.push('');
      }

      if (navigation.length > 0) {
        sections.push('### 🌐 Page Navigations');
        navigation.forEach(log => {
          sections.push(`- ${log.timestamp}: ${JSON.stringify(log.details)}`);
        });
        sections.push('');
      }

      if (actions.length > 0) {
        sections.push('### ⚡ Actions Performed');
        actions.forEach(log => {
          sections.push(`- ${log.timestamp}: ${JSON.stringify(log.details)}`);
        });
        sections.push('');
      }

      if (network.length > 0) {
        sections.push('### 📡 Network Requests');
        network.forEach(log => {
          sections.push(`- ${log.timestamp}: ${JSON.stringify(log.details)}`);
        });
        sections.push('');
      }

      if (errors.length > 0) {
        sections.push('### ❌ Errors');
        errors.forEach(log => {
          sections.push(`- ${log.timestamp}: ${JSON.stringify(log.details)}`);
        });
        sections.push('');
      }

      sections.push('---\n');
    });

    sections.push('\n## 📊 Summary Statistics\n');
    sections.push(`- Total Navigations: ${this.logs.filter(l => l.type === 'navigation').length}`);
    sections.push(`- Total Actions: ${this.logs.filter(l => l.type === 'action').length}`);
    sections.push(`- Total Network Requests: ${this.logs.filter(l => l.type === 'network').length}`);
    sections.push(`- Total Errors: ${this.logs.filter(l => l.type === 'error').length}`);

    return sections.join('\n');
  }

  saveReport(filename: string) {
    const reportPath = path.join('test-results', filename);
    fs.mkdirSync(path.dirname(reportPath), { recursive: true });
    fs.writeFileSync(reportPath, this.getReport(), 'utf-8');
    console.log(`\n📄 Report saved to: ${reportPath}`);
  }
}

async function setupPageLogging(page: Page, logger: TestLogger) {
  page.on('framenavigated', (frame) => {
    if (frame === page.mainFrame()) {
      logger.log('navigation', {
        url: frame.url(),
        title: 'Page navigation'
      });
    }
  });

  page.on('request', (request) => {
    const url = request.url();
    if (url.includes('/api/') || url.includes('localhost:8010')) {
      logger.log('network', {
        method: request.method(),
        url: url,
        resourceType: request.resourceType()
      });
    }
  });
}

async function selectBranch(page: Page, logger: TestLogger, branchName: string) {
  try {
    logger.log('action', { action: 'selecting branch', branch: branchName });
    
    // Find and click the branch switcher button (shows current branch with Building icon)
    const branchSwitcherBtn = page.locator('button').filter({ hasText: /Switch branch|Select Branch|All Branches|E2E Test Business/ }).first();
    await branchSwitcherBtn.waitFor({ state: 'visible', timeout: 10000 });
    await branchSwitcherBtn.click();
    
    // Now click the specific branch in the dropdown
    const branchOption = page.getByRole('button', { name: new RegExp(branchName, 'i') });
    await branchOption.waitFor({ state: 'visible', timeout: 10000 });
    await branchOption.click();
    await page.waitForLoadState('domcontentloaded');
    
    logger.log('info', `Branch "${branchName}" selected successfully`);
  } catch (error: any) {
    logger.log('error', { action: 'branch selection failed', error: error.message });
    throw error;
  }
}

test('Business Owner 1 - Branch 2 - Complete Workflow (Create Branch, Customers, Taxonomy, Products, Subscriptions, Suppliers)', async () => {
  test.setTimeout(900000); // 15 minutes
  
  const logger = new TestLogger();
  const browser = await chromium.launch({ 
    headless: false,
    args: ['--start-maximized']
  });
  const context = await browser.newContext({
    viewport: { width: 1366, height: 768 } // Standard screen size
  });
  const page = await context.newPage();
  
  await setupPageLogging(page, logger);
  
  try {
    // =============== STEP 1: Login as Business Owner 1 ===============
    logger.setStep('Login as Business Owner 1');
    logger.log('action', { action: 'navigating', url: 'http://localhost:3000/login' });
    await page.goto('http://localhost:3000/login', { waitUntil: 'networkidle' });
    
    logger.log('action', { action: 'filling phone number', value: '9000000001' });
    await page.getByRole('textbox', { name: /Enter your phone number/i }).fill('9000000001');
    
    logger.log('action', { action: 'filling password' });
    await page.getByRole('textbox', { name: /Enter your password/i }).fill('Password@123');
    
    logger.log('action', { action: 'clicking sign in button' });
    await page.getByRole('button', { name: /Sign in/i }).click();
    
    await page.waitForURL(/dashboard/, { timeout: 15000 });
    await page.waitForLoadState('networkidle');
    logger.log('info', 'Business Owner 1 logged in successfully');

    // =============== STEP 2: Create New Branch ===============
    logger.setStep('Create Branch 2');
    
    // Navigate to branches through sidebar menu
    logger.log('action', { action: 'expanding System Administration menu' });
    // Find the button that contains "System Administration" text
    const systemAdminButton = page.getByRole('button', { name: /System Administration/i });
    await systemAdminButton.waitFor({ state: 'visible', timeout: 10000 });
    await systemAdminButton.click();
    
    logger.log('action', { action: 'clicking Branches menu item' });
    // Wait a moment for menu to expand
    await page.waitForTimeout(500);
    const branchesMenuItem = page.getByRole('link', { name: /Branches/i });
    await branchesMenuItem.waitFor({ state: 'visible', timeout: 10000 });
    await branchesMenuItem.click();
    
    // Wait for navigation to branches page
    await page.waitForURL(/branches/, { timeout: 10000 });
    await page.waitForLoadState('networkidle');
    logger.log('info', 'Successfully navigated to branches page via sidebar');
    
    logger.log('action', { action: 'clicking Add Branch button' });
    const addBranchBtn = page.getByRole('button', { name: /Add Branch/i });
    await addBranchBtn.waitFor({ state: 'visible', timeout: 15000 });
    await addBranchBtn.click();
    
    // Fill branch form
    logger.log('action', { action: 'filling branch name' });
    const branchNameInput = page.getByPlaceholder(/Enter branch name/i);
    await branchNameInput.waitFor({ state: 'visible', timeout: 10000 });
    await branchNameInput.fill('E2E Test Business 1 - Branch 2');
    
    logger.log('action', { action: 'filling branch code' });
    const branchCodeInput = page.getByPlaceholder(/Enter branch code/i);
    await branchCodeInput.waitFor({ state: 'visible', timeout: 10000 });
    await branchCodeInput.fill('BRANCH2');
    
    logger.log('action', { action: 'filling branch address' });
    const branchAddressInput = page.getByPlaceholder(/Enter branch address/i);
    await branchAddressInput.waitFor({ state: 'visible', timeout: 10000 });
    await branchAddressInput.fill('Branch 2 Location, Test City, State');
    
    logger.log('action', { action: 'filling branch phone' });
    const branchPhoneInput = page.getByPlaceholder(/Enter phone number/i).last();
    await branchPhoneInput.waitFor({ state: 'visible', timeout: 10000 });
    await branchPhoneInput.fill('9876543210');
    
    logger.log('action', { action: 'submitting branch creation form' });
    const createBranchBtn = page.getByRole('button', { name: 'Create Branch', exact: true });
    await createBranchBtn.waitFor({ state: 'visible', timeout: 10000 });
    await createBranchBtn.click();
    await page.waitForLoadState('networkidle', { timeout: 15000 });
    logger.log('info', 'Branch 2 created successfully');

    // =============== STEP 3: Select Branch 2 ===============
    logger.setStep('Select Branch 2');
    await page.goto('http://localhost:3000/dashboard', { waitUntil: 'networkidle' });
    await selectBranch(page, logger, 'E2E Test Business 1 - Branch 2');

    // =============== STEP 4: Create Customers ===============
    logger.setStep('Create Customers (8) for Branch 2 (B1B2)');
    
    for (let i = 1; i <= 8; i++) {
      logger.log('action', { action: `creating customer ${i}`, name: `Customer B1B2-${i}` });
      await page.goto('http://localhost:3000/customers', { waitUntil: 'networkidle' });
      
      const addBtn = page.getByRole('button', { name: /Add Customer/i }).first();
      await addBtn.waitFor({ state: 'visible', timeout: 10000 });
      await addBtn.click();
      
      const nameField = page.getByPlaceholder(/customer name|name/i).first();
      await nameField.waitFor({ state: 'visible', timeout: 10000 });
      await nameField.fill(`Customer B1B2-${i}`);
      
      const phoneField = page.getByPlaceholder(/phone|mobile/i).first();
      await phoneField.waitFor({ state: 'visible', timeout: 10000 });
      await phoneField.fill(`900110${i.toString().padStart(4, '0')}`);
      
      const addressField = page.getByPlaceholder(/address|location/i).first();
      await addressField.waitFor({ state: 'visible', timeout: 10000 });
      await addressField.fill(`Customer Address B1B2-${i}, City`);
      
      const submitBtn = page.getByRole('button', { name: /Submit|Save|Create|Add/i }).first();
      await submitBtn.waitFor({ state: 'visible', timeout: 10000 });
      await submitBtn.click();
      await page.waitForLoadState('networkidle', { timeout: 15000 });
      logger.log('info', `Customer B1B2-${i} created successfully`);
    }

    // =============== STEP 5: Create Taxonomy ===============
    logger.setStep('Create Taxonomy (Brands, Categories, Subcategories) for Branch 2 (B1B2)');
    
    // Navigate to taxonomy page (all managed in one place)
    await page.goto('http://localhost:3000/taxonomy', { waitUntil: 'networkidle' });
    
    // Create brands first - Dairy brands
    const brands = ['Brand B1B2-Amul', 'Brand B1B2-Mother Dairy'];
    for (const brandName of brands) {
      logger.log('action', { action: 'creating brand', name: brandName });
      
      const addBrandBtn = page.getByRole('button', { name: /Add Brand/i }).first();
      await addBrandBtn.waitFor({ state: 'visible', timeout: 15000 });
      await addBrandBtn.click();
      
      // Wait for name field to appear (modal opened)
      const nameField = page.getByPlaceholder(/Enter.*name/i).last();
      await nameField.waitFor({ state: 'visible', timeout: 15000 });
      await nameField.click();
      await nameField.fill(brandName);
      
      // Click Create button (wait for it to be enabled)
      const createBtn = page.getByRole('button', { name: 'Create', exact: true });
      await createBtn.waitFor({ state: 'visible', timeout: 10000 });
      await expect(createBtn).toBeEnabled({ timeout: 5000 });
      await createBtn.click();
      await page.waitForLoadState('domcontentloaded');
      logger.log('info', `${brandName} created successfully`);
    }
    
    // Create categories (each associated with brands) - Dairy categories
    const categoryData = [
      { name: 'Category B1B2-Milk Products', brands: ['Brand B1B2-Amul'] },
      { name: 'Category B1B2-Dairy Products', brands: ['Brand B1B2-Amul'] },
      { name: 'Category B1B2-Fresh Milk', brands: ['Brand B1B2-Mother Dairy'] },
      { name: 'Category B1B2-Frozen Desserts', brands: ['Brand B1B2-Mother Dairy'] }
    ];
    
    for (const catData of categoryData) {
      logger.log('action', { action: 'creating category', name: catData.name, brands: catData.brands });
      
      const addCategoryBtn = page.getByRole('button', { name: /Add Category/i }).first();
      await addCategoryBtn.waitFor({ state: 'visible', timeout: 10000 });
      await addCategoryBtn.click();
      
      // Select brands for this category (checkboxes)
      for (const brandName of catData.brands) {
        const brandLabel = page.locator(`label:has-text("${brandName}")`).first();
        await brandLabel.waitFor({ state: 'visible', timeout: 15000 });
        const brandCheckbox = brandLabel.locator('input[type="checkbox"]');
        await brandCheckbox.check();
      }
      
      // Fill category name
      const nameField = page.getByPlaceholder(/Enter.*name/i).last();
      await nameField.waitFor({ state: 'visible', timeout: 10000 });
      await nameField.click();
      await nameField.fill(catData.name);
      
      // Click Create button (wait for it to be enabled)
      const createBtn = page.getByRole('button', { name: 'Create', exact: true });
      await createBtn.waitFor({ state: 'visible', timeout: 10000 });
      await expect(createBtn).toBeEnabled({ timeout: 5000 });
      await createBtn.click();
      await page.waitForLoadState('domcontentloaded');
      logger.log('info', `${catData.name} created successfully`);
    }
    
    // Create subcategories (each linked to brand and category) - Dairy subcategories
    const subcategoryData = [
      { name: 'SubCategory B1B2-Butter', brand: 'Brand B1B2-Amul', category: 'Category B1B2-Milk Products' },
      { name: 'SubCategory B1B2-Cheese', brand: 'Brand B1B2-Amul', category: 'Category B1B2-Dairy Products' },
      { name: 'SubCategory B1B2-Toned Milk', brand: 'Brand B1B2-Mother Dairy', category: 'Category B1B2-Fresh Milk' },
      { name: 'SubCategory B1B2-Ice Cream', brand: 'Brand B1B2-Mother Dairy', category: 'Category B1B2-Frozen Desserts' }
    ];
    
    for (const subCatData of subcategoryData) {
      logger.log('action', { action: 'creating subcategory', name: subCatData.name });
      
      const addSubcategoryBtn = page.getByRole('button', { name: /Add Subcategory/i }).first();
      await addSubcategoryBtn.waitFor({ state: 'visible', timeout: 10000 });
      await addSubcategoryBtn.click();
      
      // Select brand dropdown (first select)
      const brandSelect = page.locator('select').first();
      await brandSelect.waitFor({ state: 'visible', timeout: 15000 });
      await brandSelect.selectOption({ label: subCatData.brand });
      
      // Select category dropdown (second select)
      const categorySelect = page.locator('select').nth(1);
      await categorySelect.waitFor({ state: 'visible', timeout: 10000 });
      await categorySelect.selectOption({ label: subCatData.category });
      
      // Fill subcategory name
      const nameField = page.getByPlaceholder(/Enter.*name/i).last();
      await nameField.waitFor({ state: 'visible', timeout: 10000 });
      await nameField.click();
      await nameField.fill(subCatData.name);
      
      // Click Create button (wait for it to be enabled)
      const createBtn = page.getByRole('button', { name: 'Create', exact: true });
      await createBtn.waitFor({ state: 'visible', timeout: 10000 });
      await expect(createBtn).toBeEnabled({ timeout: 5000 });
      await createBtn.click();
      await page.waitForLoadState('domcontentloaded');
      logger.log('info', `${subCatData.name} created successfully`);
    }

    // =============== STEP 6: Create Products ===============
    logger.setStep('Create Products for Branch 2 (B1B2)');
    
    // Create one product for each subcategory (4 products total)
    const productData = [
      { 
        name: 'Product B1B2-Amul-Butter-500g', 
        brand: 'Brand B1B2-Amul',
        category: 'Category B1B2-Milk Products',
        subcategory: 'SubCategory B1B2-Butter',
        retail: '280', 
        wholesale: '260'
      },
      { 
        name: 'Product B1B2-Amul-Cheese-200g', 
        brand: 'Brand B1B2-Amul',
        category: 'Category B1B2-Dairy Products',
        subcategory: 'SubCategory B1B2-Cheese',
        retail: '95', 
        wholesale: '85'
      },
      { 
        name: 'Product B1B2-MotherDairy-Toned-Milk-1L', 
        brand: 'Brand B1B2-Mother Dairy',
        category: 'Category B1B2-Fresh Milk',
        subcategory: 'SubCategory B1B2-Toned Milk',
        retail: '56', 
        wholesale: '52'
      },
      { 
        name: 'Product B1B2-MotherDairy-Ice-Cream-500ml', 
        brand: 'Brand B1B2-Mother Dairy',
        category: 'Category B1B2-Frozen Desserts',
        subcategory: 'SubCategory B1B2-Ice Cream',
        retail: '150', 
        wholesale: '140'
      }
    ];
    
    await page.goto('http://localhost:3000/products', { waitUntil: 'networkidle' });
    
    for (const product of productData) {
      logger.log('action', { action: 'creating product', name: product.name });
      
      const createBtn = page.getByRole('button', { name: /Create Products/i }).first();
      await createBtn.waitFor({ state: 'visible', timeout: 10000 });
      await createBtn.click();
      
      // Select Brand (required)
      const brandSelect = page.getByTestId('brand-select');
      await brandSelect.waitFor({ state: 'visible', timeout: 10000 });
      await brandSelect.selectOption({ label: product.brand });
      
      // Select Category (required)
      const categorySelect = page.getByTestId('category-select');
      await categorySelect.waitFor({ state: 'visible', timeout: 10000 });
      await categorySelect.selectOption({ label: product.category });
      
      // Select Subcategory (required)
      const subcategorySelect = page.getByTestId('subcategory-select');
      await subcategorySelect.waitFor({ state: 'visible', timeout: 10000 });
      await subcategorySelect.selectOption({ label: product.subcategory });
      
      // Fill variant name (required)
      const nameInput = page.getByPlaceholder('e.g., Amul Gold Milk 1L');
      await nameInput.waitFor({ state: 'visible', timeout: 10000 });
      await nameInput.click();
      await nameInput.fill(product.name);
      
      // Fill retail price (required)
      const retailLabel = page.locator('label:has-text("Retail Price")').first();
      const retailInput = retailLabel.locator('..').locator('input[type="number"]');
      await retailInput.waitFor({ state: 'visible', timeout: 10000 });
      await retailInput.click();
      await retailInput.fill(product.retail);
      
      // Fill wholesale price (required)
      const wholesaleLabel = page.locator('label:has-text("Wholesale Price")').first();
      const wholesaleInput = wholesaleLabel.locator('..').locator('input[type="number"]');
      await wholesaleInput.waitFor({ state: 'visible', timeout: 10000 });
      await wholesaleInput.click();
      await wholesaleInput.fill(product.wholesale);
      
      // Click submit button (text: "Create 1 Product")
      const submitBtn = page.getByRole('button', { name: /Create.*Product/i });
      await submitBtn.waitFor({ state: 'visible', timeout: 10000 });
      await submitBtn.click();
      await page.waitForLoadState('networkidle', { timeout: 15000 });
      logger.log('info', `${product.name} created successfully`);
    }

    // =============== STEP 7: Create Subscriptions (1 for each customer) ===============
    logger.setStep('Create Subscriptions for Customers in Branch 2 (B1B2)');
    
    // Note: Creating 1 subscription for each of the 8 customers - distributed across 4 products
    const customers = [
      { name: 'Customer B1B2-1', product: 'Product B1B2-Amul-Butter-500g' },
      { name: 'Customer B1B2-2', product: 'Product B1B2-Amul-Butter-500g' },
      { name: 'Customer B1B2-3', product: 'Product B1B2-Amul-Cheese-200g' },
      { name: 'Customer B1B2-4', product: 'Product B1B2-Amul-Cheese-200g' },
      { name: 'Customer B1B2-5', product: 'Product B1B2-MotherDairy-Toned-Milk-1L' },
      { name: 'Customer B1B2-6', product: 'Product B1B2-MotherDairy-Toned-Milk-1L' },
      { name: 'Customer B1B2-7', product: 'Product B1B2-MotherDairy-Ice-Cream-500ml' },
      { name: 'Customer B1B2-8', product: 'Product B1B2-MotherDairy-Ice-Cream-500ml' },
    ];
    
    await page.goto('http://localhost:3000/subscriptions', { waitUntil: 'networkidle' });
    
    for (const customer of customers) {
      logger.log('action', { action: 'creating subscription', customer: customer.name });
      
      // Click "New Subscription" button
      const newSubBtn = page.getByRole('button', { name: /New Subscription/i });
      await newSubBtn.waitFor({ state: 'visible', timeout: 10000 });
      await newSubBtn.click();
      
      // Search and select customer
      const customerSearchInput = page.getByPlaceholder(/Search customer by name or phone/i);
      await customerSearchInput.waitFor({ state: 'visible', timeout: 10000 });
      await customerSearchInput.click();
      await customerSearchInput.fill(customer.name);
      
      // Click on the customer from dropdown
      const customerOption = page.locator('button').filter({ hasText: customer.name }).first();
      await customerOption.waitFor({ state: 'visible', timeout: 10000 });
      await customerOption.click();
      
      // Search and select product
      const productSearchInput = page.getByPlaceholder(/Search product/i);
      await productSearchInput.waitFor({ state: 'visible', timeout: 10000 });
      await productSearchInput.click();
      await productSearchInput.fill(customer.product);
      
      // Click on the product from dropdown
      const productOption = page.locator('button').filter({ hasText: customer.product }).first();
      await productOption.waitFor({ state: 'visible', timeout: 10000 });
      await productOption.click();
      
      // Quantity is already set to 1 by default, keep it
      
      // Billing Type - keep default (postpaid)
      
      // Price Type - keep default (retail)
      
      // Delivery Schedule - keep default (daily)
      
      // Delivery Slot - keep default (morning)
      
      // Start Date - keep default (today)
      
      // Auto-renew - keep default (checked)
      
      // Click "Create Subscription" button (use type=submit selector)
      const createBtn = page.locator('button[type="submit"]').filter({ hasText: 'Create' });
      await createBtn.waitFor({ state: 'visible', timeout: 10000 });
      await createBtn.click();
      await page.waitForLoadState('domcontentloaded');
      
      logger.log('info', `Subscription created for ${customer.name}`);
    }

    // =============== STEP 8: Create Suppliers ===============
    logger.setStep('Create Suppliers for Branch 2 (B1B2)');
    
    for (let i = 1; i <= 2; i++) {
      logger.log('action', { action: `creating supplier ${i}`, name: `Supplier B1B2-${i}` });
      
      // Navigate to suppliers page
      await page.goto('http://localhost:3000/purchase/suppliers', { waitUntil: 'networkidle' });
      
      // Click Add Supplier link (navigates to /purchase/suppliers/new)
      const addLink = page.getByRole('link', { name: /Add Supplier/i });
      await addLink.waitFor({ state: 'visible', timeout: 10000 });
      await addLink.click();
      
      // Wait for form page to load
      await page.waitForURL('**/purchase/suppliers/new');
      await page.waitForLoadState('networkidle');
      
      // Fill supplier_code (optional, tests explicit value)
      const codeInput = page.getByPlaceholder(/auto-generated if left blank/);
      await codeInput.waitFor({ state: 'visible', timeout: 10000 });
      await codeInput.click();
      await codeInput.fill(`SUP-B1B2-${i}`);
      
      // Fill name (required) - Dairy supplier names
      const nameInput = page.getByPlaceholder('ABC Dairy Farm');
      await nameInput.waitFor({ state: 'visible', timeout: 10000 });
      await nameInput.click();
      await nameInput.fill(`Dairy Farm B1B2-${i}`);
      
      // Fill phone (required)
      const phoneInput = page.getByPlaceholder('1234567890');
      await phoneInput.waitFor({ state: 'visible', timeout: 10000 });
      await phoneInput.click();
      await phoneInput.fill(`98000010${i}${i}`);
      
      // Fill address (required, textarea)
      const addressTextarea = page.getByPlaceholder(/Street, City, State/i);
      await addressTextarea.waitFor({ state: 'visible', timeout: 10000 });
      await addressTextarea.click();
      await addressTextarea.fill(`Farm Address B1B2-${i}, Village, District - 123456`);
      
      // Click Create Supplier button
      const submitBtn = page.getByRole('button', { name: 'Create Supplier' });
      await submitBtn.waitFor({ state: 'visible', timeout: 10000 });
      await submitBtn.click();
      await page.waitForLoadState('networkidle', { timeout: 15000 });
      logger.log('info', `Dairy Farm B1B2-${i} created successfully`);
    }

    // =============== STEP 9: Logout ===============
    logger.setStep('Logout Business Owner 1');
    await page.goto('http://localhost:3000/dashboard', { waitUntil: 'networkidle' });
    
    logger.log('action', { action: 'clicking logout button' });
    const logoutBtn = page.getByRole('button', { name: /Logout/i });
    await logoutBtn.waitFor({ state: 'visible', timeout: 10000 });
    await logoutBtn.click();
    await page.waitForURL(/login/, { timeout: 10000 });
    await page.waitForLoadState('networkidle');
    logger.log('info', 'Business Owner 1 logged out successfully');

    logger.log('info', '✅ ✅ ✅ BUSINESS OWNER 1 - BRANCH 2 - ALL OPERATIONS COMPLETED SUCCESSFULLY ✅ ✅ ✅');
    
  } catch (error: any) {
    logger.log('error', {
      message: error.message,
      stack: error.stack?.substring(0, 500)
    });
    await page.screenshot({ path: `test-results/business-owner-1-branch-2-error-${Date.now()}.png` });
    throw error;
  } finally {
    logger.saveReport('BUSINESS_OWNER_1_BRANCH_2_DETAILED_REPORT.md');
    await context.close();
    await browser.close();
  }
});
});
