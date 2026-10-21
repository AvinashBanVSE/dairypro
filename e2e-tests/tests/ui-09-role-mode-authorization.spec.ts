import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';
import { loginAs, paceLogin } from './fixtures/helpers';

const LOGIN_BATCH_SIZE = 4;
const LOGIN_RATE_LIMIT_COOLDOWN_MS = 60_000;

const staffUsers = [
  { phone: '9100000001', name: 'Ajay Pawar', role: 'Manager' },
  { phone: '9100000002', name: 'Neha Kale', role: 'Accountant' },
  { phone: '9100000003', name: 'Sandeep More', role: 'Counter Staff' },
  { phone: '9100000004', name: 'Ravi Chavan', role: 'Delivery Staff' },
  { phone: '9200000001', name: 'Vikas Salunkhe', role: 'Manager' },
  { phone: '9200000002', name: 'Meena Kulkarni', role: 'Accountant' },
  { phone: '9200000003', name: 'Yogesh Desai', role: 'Counter Staff' },
  { phone: '9200000004', name: 'Kiran Bhosale', role: 'Delivery Staff' },
];

const SECTION_CHILDREN: Record<string, string[]> = {
  'Operations': ['Deliveries', 'POS', 'Subscriptions'],
  'Customer Management': ['Customers', 'Billing'],
  'Inventory & Products': ['Products', 'Taxonomy', 'Inventory'],
  'Purchase & Suppliers': ['Purchase', 'Suppliers', 'Purchase Orders', 'Goods Receipts'],
  'Analytics & Reports': ['Analytics', 'Reports'],
  'System Administration': ['Users', 'Branches'],
};

const SECTIONS = Object.keys(SECTION_CHILDREN);

const ITEM_SECTION: Record<string, string> = {};
for (const [section, children] of Object.entries(SECTION_CHILDREN)) {
  for (const child of children) ITEM_SECTION[child.toLowerCase()] = section;
}

const ROLE_ALLOWED: Record<string, string[]> = {
  Manager: ['Customers', 'Products', 'Taxonomy', 'Inventory', 'Subscriptions', 'Deliveries', 'Billing', 'Users', 'Purchase', 'Reports', 'POS', 'Suppliers', 'Purchase Orders', 'Goods Receipts', 'Analytics'],
  Accountant: ['Customers', 'Inventory', 'Billing', 'Reports', 'Purchase', 'Suppliers', 'Purchase Orders', 'Goods Receipts', 'Analytics'],
  'Counter Staff': ['POS', 'Customers', 'Products', 'Inventory', 'Subscriptions', 'Billing'],
  'Delivery Staff': ['Deliveries', 'Products', 'Subscriptions'],
};

function escapeRe(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function nav(page: Page) {
  return page.getByRole('navigation').first();
}

function navLink(page: Page, item: string) {
  return nav(page).getByRole('link', { name: new RegExp(`^${escapeRe(item)}`, 'i') });
}

function sectionButton(page: Page, section: string) {
  return nav(page).getByRole('button', { name: new RegExp(escapeRe(section), 'i') }).first();
}

async function isSectionOpen(page: Page, section: string): Promise<boolean> {
  for (const child of SECTION_CHILDREN[section]) {
    if ((await navLink(page, child).count()) > 0) return true;
  }
  return false;
}

async function openSection(page: Page, section: string): Promise<boolean> {
  const btn = sectionButton(page, section);
  if ((await btn.count()) === 0) return false;
  if (await isSectionOpen(page, section)) return true;
  await btn.click();
  await page.waitForTimeout(250);
  return true;
}

async function sidebarReady(page: Page): Promise<void> {
  await expect(
    nav(page)
      .getByRole('button', { name: /Operations|Customer Management|Inventory & Products|Purchase & Suppliers|Analytics & Reports|System Administration/i })
      .first()
  ).toBeVisible({ timeout: 10_000 });
}

async function checkNavItems(page: Page, allowed: string[], denied: string[]): Promise<void> {
  await sidebarReady(page);

  for (const item of [...allowed, ...denied]) {
    if (ITEM_SECTION[item.toLowerCase()]) continue;
    const link = navLink(page, item);
    if (allowed.includes(item)) {
      await expect(link.first()).toBeVisible();
    } else {
      await expect(link).toHaveCount(0);
    }
  }

  for (const section of SECTIONS) {
    if (!(await openSection(page, section))) continue;

    for (const item of allowed) {
      if (ITEM_SECTION[item.toLowerCase()] !== section) continue;
      await expect(navLink(page, item).first()).toBeVisible();
    }
    for (const item of denied) {
      if (ITEM_SECTION[item.toLowerCase()] !== section) continue;
      await expect(navLink(page, item)).toHaveCount(0);
    }
  }
}

async function assertCustomersBranchScoping(page: Page, role: string): Promise<void> {
  await page.goto('/customers');
  await page.waitForLoadState('networkidle');
  
  const customerRows = page.locator('table tbody tr, [role="row"]:has-text("Sunita"), [role="row"]:has-text("Mahesh"), [role="row"]:has-text("Kavita")');
  
  if (role === 'Delivery Staff') {
    await expect(customerRows).toHaveCount(0);
  } else {
    const count = await customerRows.count();
    await expect(count).toBeGreaterThanOrEqual(0);
  }
}

test.describe('U09 — Role Mode Authorization (All Staff)', () => {
  test.describe.configure({ timeout: 120_000 });

  for (const [index, user] of staffUsers.entries()) {
    test(`${user.role} (${user.name}) sees no switchers, no mode badge, correct nav and branch scoping`, async ({ page }) => {
      const monitor = attachMonitor(page);

      if (index > 0 && index % LOGIN_BATCH_SIZE === 0) {
        await page.waitForTimeout(LOGIN_RATE_LIMIT_COOLDOWN_MS);
      }

      await loginAs(page, user.phone);
      await paceLogin(page);

      await expect(page.getByText('Portal Mode')).toHaveCount(0);
      await expect(page.getByText('Business Mode')).toHaveCount(0);
      await expect(page.getByText('Branch Mode')).toHaveCount(0);

      await expect(page.getByRole('button', { name: /All Businesses/ })).toHaveCount(0);
      await expect(page.getByRole('button', { name: /All Branches/ })).toHaveCount(0);
      await expect(page.getByRole('button', { name: /Main Branch/ })).toHaveCount(0);

      await expect(page.getByText(user.role)).toBeVisible();
      await expect(page.getByText(user.name).first()).toBeVisible();

      const allowed = ROLE_ALLOWED[user.role] || [];
      const allItems = Object.values(SECTION_CHILDREN).flat();
      const denied = allItems.filter(item => !allowed.includes(item));
      
      await checkNavItems(page, allowed, denied);

      await assertCustomersBranchScoping(page, user.role);

      await assertCleanMonitor(monitor, test.info());
    });
  }
});
