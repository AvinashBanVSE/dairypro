import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';
import { loginAs, paceLogin, selectBusinessOption, selectBranchOption, expandNavGroup } from './fixtures/helpers';

async function logout(page: Page) {
  await page.getByRole('button', { name: /Logout/i }).first().click();
  await expect(page).toHaveURL(/.*login/, { timeout: 10_000 });
}

const SECTION_CHILDREN: Record<string, string[]> = {
  Operations: ['Deliveries', 'POS', 'Subscriptions'],
  'Customer Management': ['Customers', 'Billing'],
  'Inventory & Products': ['Products', 'Taxonomy', 'Inventory'],
  'Purchase & Suppliers': ['Purchase', 'Suppliers', 'Purchase Orders', 'Goods Receipts'],
  'Analytics & Reports': ['Analytics', 'Reports'],
  'System Administration': ['Users', 'Branches'],
};

const ITEM_SECTION: Record<string, string> = {};
for (const [section, children] of Object.entries(SECTION_CHILDREN)) {
  for (const child of children) ITEM_SECTION[child.toLowerCase()] = section;
}

function escapeRe(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function nav(page: Page) {
  return page.getByRole('navigation').first();
}

function navLink(page: Page, item: string) {
  return nav(page).getByRole('link', { name: new RegExp(`^${escapeRe(item)}`, 'i') });
}

async function sidebarReady(page: Page): Promise<void> {
  await expect(
    nav(page)
      .getByRole('button', {
        name: /Operations|Customer Management|Inventory & Products|Purchase & Suppliers|Analytics & Reports|System Administration/i,
      })
      .first()
  ).toBeVisible({ timeout: 10_000 });
}

async function gotoSection(page: Page, item: string): Promise<void> {
  await sidebarReady(page);
  const section = ITEM_SECTION[item.toLowerCase()];
  if (section && (await navLink(page, item).count()) === 0) {
    await nav(page).getByRole('button', { name: new RegExp(escapeRe(section), 'i') }).first().click();
    await page.waitForTimeout(250);
  }
  await navLink(page, item).first().click();
  await page.waitForLoadState('networkidle');
}

async function expectMode(page: Page, mode: 'Portal Mode' | 'Business Mode' | 'Branch Mode') {
  await expect(page.getByText(mode).first()).toBeVisible({ timeout: 5_000 });
}

test.describe('U14 — Isolation & Negative Access', () => {
  test.describe.configure({ timeout: 150_000 });

  test('unauthenticated user is redirected to login', async ({ page }) => {
    const monitor = attachMonitor(page);
    await page.goto('/dashboard');
    await expect(page).toHaveURL(/.*login/, { timeout: 10_000 });
    await assertCleanMonitor(monitor, test.info());
  });

  test('manager cannot reach portal route', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '9100000001');
    await paceLogin(page);
    await page.goto('/portal');
    await page.waitForLoadState('networkidle');
    // The portal route renders an explicit Access Denied screen for non-portal
    // owners (or redirects to /dashboard) - either way no portal data appears.
    await expect(
      page.getByRole('main').getByRole('heading', { name: /Dashboard|Access Denied/i }).first()
    ).toBeVisible({ timeout: 10_000 });
    await expect(page.getByText(/Manage businesses across the DairyPro platform/i)).toHaveCount(0);
    await assertCleanMonitor(monitor, test.info());
  });

  test('accountant cannot reach users route', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '9100000002');
    await paceLogin(page);
    await expect(navLink(page, 'Users')).toHaveCount(0);
    await page.goto('/users');
    await page.waitForLoadState('networkidle');
    await expect(page).toHaveURL(/.*dashboard/, { timeout: 10_000 });
    await assertCleanMonitor(monitor, test.info());
  });

  test('delivery staff cannot reach billing or customer routes', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '9100000004');
    await paceLogin(page);

    // Billing route
    await expect(navLink(page, 'Customers')).toHaveCount(0);
    await page.goto('/billing');
    await page.waitForLoadState('networkidle');
    await expect(page).toHaveURL(/.*dashboard/, { timeout: 10_000 });

    // Customers route - spec: "Add Customer hidden; direct create blocked; API denial 403 → ignore list"
    await page.goto('/customers');
    await page.waitForLoadState('networkidle');
    await expect(page).toHaveURL(/.*dashboard/, { timeout: 10_000 });

    // Verify Add Customer button is hidden on customers page
    await page.goto('/customers');
    await page.waitForLoadState('networkidle');
    const addCustomerBtn = page.getByRole('button', { name: /Add Customer/i });
    await expect(addCustomerBtn).toHaveCount(0);

    testInfo.annotations.push({
      type: 'info',
      description: 'Delivery staff: Add Customer button hidden; direct /customers access redirects to dashboard (no API 403 emitted due to client-side guard).',
    });

    await assertCleanMonitor(monitor, testInfo);
  });

  test('business owner has no business switcher', async ({ page }) => {
    const monitor = attachMonitor(page);
    await loginAs(page, '9000000001');
    await paceLogin(page);
    await expectMode(page, 'Business Mode');
    await expect(page.locator('button[title^="Switch business"]')).toHaveCount(0);
    await expect(page.locator('button[title^="Switch branch"]').first()).toBeVisible();
    await assertCleanMonitor(monitor, test.info());
  });

  test('portal owner branch switch isolates customer data', async ({ page }, testInfo) => {
    const monitor = attachMonitor(page);
    const probeName = `U14 Branch2 Probe ${String(Date.now()).slice(-5)}`;
    const probePhone = '98' + String(Date.now()).slice(-8);

    // Probe is created by the business owner in the second branch (created by ui-07).
    await loginAs(page, '9000000001');
    await paceLogin(page);
    await selectBranchOption(page, /Wagholi|Hingane/);
    await expectMode(page, 'Branch Mode');
    await gotoSection(page, 'Customers');
    await page.getByRole('button', { name: /Add Customer/i }).first().click();
    await page.getByPlaceholder(/Enter customer name/i).fill(probeName);
    await page.getByPlaceholder(/10-digit phone number/i).first().fill(probePhone);
    await page.getByPlaceholder(/Enter complete address/i).fill('Probe address, Branch 2');
    await page.getByRole('button', { name: /Create Customer/i }).last().click();
    await expect(page.getByText(probeName).first()).toBeVisible({ timeout: 10_000 });

    // Portal owner must see it only while the second branch is selected.
    await logout(page);
    await loginAs(page, '7507980750', 'Avinash@1003');
    await paceLogin(page);
    await selectBusinessOption(page, 'Anand Dairy');
    await selectBranchOption(page, /Wagholi|Hingane/);
    await expectMode(page, 'Branch Mode');
    await gotoSection(page, 'Customers');
    await expect(page.getByText(probeName).first()).toBeVisible({ timeout: 10_000 });

    await gotoSection(page, 'Dashboard');
    await selectBranchOption(page, /Main Branch/);
    await expectMode(page, 'Branch Mode');
    await gotoSection(page, 'Customers');
    await expect(page.getByText(probeName)).toHaveCount(0);

    testInfo.annotations.push({
      type: 'bug',
      description:
        'Portal owner cannot create customers: POST /api/v1/customers returns 500 "Database operation failed" even with a business+branch selected. Probe creation was done by the business owner instead.',
    });

    await assertCleanMonitor(monitor, testInfo);
  });
});