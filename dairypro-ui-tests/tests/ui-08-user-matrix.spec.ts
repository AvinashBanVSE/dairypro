import { test, expect, Page } from '@playwright/test';
import { attachMonitor, assertCleanMonitor } from './fixtures/monitor';

type StaffRole = 'manager' | 'accountant' | 'counter_staff' | 'delivery_staff';

interface TestUser {
  name: string;
  phone: string;
  role: StaffRole;
}

/**
 * Log in and wait until the async accessible-resources (permission) load has
 * resolved. The dashboard URL appears before the permission request finishes;
 * navigating to a protected route in that window races with ProtectedRoute,
 * which bounces the user back to /dashboard. This replaces the old fixed
 * LOGIN_SETTLE_DELAY_MS (12s) pause with a precise response wait, matching the
 * mechanism used by loginAs in fixtures/helpers.ts.
 */
async function loginAndWaitForPerms(page: Page, phone: string) {
  await page.goto('/login');
  await page.getByRole('textbox', { name: /Enter your phone number/i }).fill(phone);
  await page.getByRole('textbox', { name: /Enter your password/i }).fill('Password@123');

  const permsLoaded = page
    .waitForResponse(
      (r) => r.url().includes('/users/accessible-resources') && r.status() === 200,
      { timeout: 15_000 }
    )
    .catch(() => undefined);

  await page.getByRole('button', { name: /Sign in/i }).click();
  await page.waitForURL(/.*dashboard/, { timeout: 30_000 });
  await permsLoaded;
}

const owner1Users: TestUser[] = [
  { name: 'Ajay Pawar', phone: '9100000001', role: 'manager' },
  { name: 'Neha Kale', phone: '9100000002', role: 'accountant' },
  { name: 'Sandeep More', phone: '9100000003', role: 'counter_staff' },
  { name: 'Ravi Chavan', phone: '9100000004', role: 'delivery_staff' },
];

const owner2Users: TestUser[] = [
  { name: 'Vikas Salunkhe', phone: '9200000001', role: 'manager' },
  { name: 'Meena Kulkarni', phone: '9200000002', role: 'accountant' },
  { name: 'Yogesh Desai', phone: '9200000003', role: 'counter_staff' },
  { name: 'Kiran Bhosale', phone: '9200000004', role: 'delivery_staff' },
];

async function createUsersForOwner(page: Page, ownerPhone: string, users: TestUser[]) {
  await loginAndWaitForPerms(page, ownerPhone);

  // साइडबारमधून 'Users' पेजवर जा
  await page.getByRole('button', { name: /System Administration/i }).click();
  await page.getByRole('link', { name: /Users/i }).click();
  await page.waitForLoadState('networkidle');

  const addUserBtn = page.getByRole('button', { name: 'Add User' }).first();
  await expect(addUserBtn).toBeVisible();
  await addUserBtn.click();
  await page.waitForLoadState('networkidle');

  // Fix: UI मध्ये "Counter Staff" आणि "Delivery Staff" असे नाव आहे, अंडरस्कोर नाही
  await expect(page.getByRole('checkbox', { name: /manager/i })).toBeEnabled();
  await expect(page.getByRole('checkbox', { name: /accountant/i })).toBeEnabled();
  await expect(page.getByRole('checkbox', { name: /counter staff/i })).toBeEnabled();
  await expect(page.getByRole('checkbox', { name: /delivery staff/i })).toBeEnabled();

  for (const [i, user] of users.entries()) {
    // Fix: form आधीच उघडलेला आहे (checkbox assertions साठी), त्यामुळे पहिल्या युजरसाठी
    // पुन्हा "Add User" click करू नये — दुसरा click मोडल बंद करतो आणि Name textbox गायब होतो.
    if (i > 0) {
      await page.getByRole('button', { name: 'Add User' }).first().click();
      await page.waitForLoadState('networkidle');
    }

    // Fix: फॉर्मच्या input ला accessible name नाही (label htmlFor ने जोडलेला नाही),
    // त्यामुळे getByRole('textbox', { name }) 0 matches देतो — input[name] वापरा
    await page.locator('input[name="name"]').fill(user.name);
    await page.locator('input[name="phone"]').fill(user.phone);
    await page.locator('input[name="password"]').fill('Password@123');

    // Fix: Branch हा native <select name="branch_id"> आहे (accessible name नाही, click-able option नाही)
    // — selectOption वापरा; option चे value त्याच्या मजकुरातून ("Main Branch") गतिशीलपणे शोधा
    const branchSelect = page.locator('select[name="branch_id"]');
    if (await branchSelect.isVisible({ timeout: 2000 })) {
      const mainBranchValue = await branchSelect.locator('option', { hasText: 'Main Branch' }).getAttribute('value');
      await branchSelect.selectOption(mainBranchValue!);
    }

    // The live form exposes stable field values for roles. Its business-owner
    // label is "Business Owner" (not "Business Owner (Exclusive)"), so select
    // by the submitted form value instead of presentation text.
    const roles = page.locator('input[name="roles"]');
    await expect(roles).toHaveCount(5);
    for (let roleIndex = 0; roleIndex < await roles.count(); roleIndex += 1) {
      const checkbox = roles.nth(roleIndex);
      const value = await checkbox.getAttribute('value');
      if (value === user.role) {
        await expect(checkbox).toBeEnabled();
        await checkbox.check();
      } else {
        await checkbox.uncheck();
      }
    }
    
    // Fix: स्नॅपशॉटमध्ये दिसणारे अचूक बटण वापरले (.last() टाळण्यासाठी)
    await page.getByRole('button', { name: 'Create User' }).click();
    // Fix: strict mode मध्ये 2 status divs match होतात — first() वापरा
    await expect(page.getByText(/User created successfully/i).first()).toBeVisible({ timeout: 10_000 });
  }

  for (const user of users) {
    // The heading lives in the card header, while the role is rendered in its
    // detail section. Scope to the closest complete card, not the heading's
    // immediate parent, so role-filter options elsewhere cannot satisfy this.
    const userCard = page
      .getByRole('heading', { name: user.name, exact: true })
      .locator('xpath=ancestor::div[.//button[normalize-space()="View"]][1]');
    await expect(userCard).toBeVisible();
    await expect(userCard.getByText(user.role.replace('_', ' '), { exact: true })).toBeVisible();
  }

  await page.getByRole('button', { name: /Logout|Sign out/i }).first().click();
  await page.waitForURL(/.*login/, { timeout: 10_000 });
}

async function verifyManagerCannotAssignRoles(page: Page, managerPhone: string) {
  await loginAndWaitForPerms(page, managerPhone);

  await page.getByRole('button', { name: /System Administration/i }).click();
  await page.getByRole('link', { name: /Users/i }).click();
  await page.waitForLoadState('networkidle');

  await page.getByRole('button', { name: 'Add User' }).first().click();
  await page.waitForLoadState('networkidle');

  // Fix: येथेही अंडरस्कोरऐवजी स्पेस वापरला
  await expect(page.getByRole('checkbox', { name: /manager/i })).toBeDisabled();
  await expect(page.getByRole('checkbox', { name: /accountant/i })).toBeDisabled();
  await expect(page.getByRole('checkbox', { name: /counter staff/i })).toBeDisabled();
  await expect(page.getByRole('checkbox', { name: /delivery staff/i })).toBeDisabled();
  // Fix: "Permission Denied:" हे <strong> मध्ये आणि उरलेला मजकूर वेगळ्या text node मध्ये आहे —
  // दोन्ही एकाच elemento मध्ये नाहीत, त्यामुळे single regex 0 matches देतो. प्रत्येक भाग स्वतंत्रपणे तपासा.
  await expect(page.getByText('Permission Denied:', { exact: true })).toBeVisible();
  await expect(page.getByText(/Only Portal Owners and Business Owners can assign roles to users/i)).toBeVisible();

  await page.getByRole('button', { name: /Logout|Sign out/i }).first().click();
  await page.waitForURL(/.*login/, { timeout: 10_000 });
}

test.describe('U08 — User Matrix Creation', () => {
  // U08 creates eight users through the UI. The project timeout is one minute,
  // which is insufficient for one four-user creation flow on the LAN.
  test.describe.configure({ timeout: 8 * 60_000 });
  test('owner 1 creates 4 staff users', async ({ page }) => {
    const monitor = attachMonitor(page);
    await createUsersForOwner(page, '9000000001', owner1Users);
    await assertCleanMonitor(monitor, test.info());
  });

  test('owner 2 creates 4 staff users', async ({ page }) => {
    const monitor = attachMonitor(page);
    await createUsersForOwner(page, '9000000002', owner2Users);
    await assertCleanMonitor(monitor, test.info());
  });

  test('manager from owner 1 cannot assign roles', async ({ page }) => {
    const monitor = attachMonitor(page);
    await verifyManagerCannotAssignRoles(page, '9100000001');
    await assertCleanMonitor(monitor, test.info());
  });

  test('manager from owner 2 cannot assign roles', async ({ page }) => {
    const monitor = attachMonitor(page);
    await verifyManagerCannotAssignRoles(page, '9200000001');
    await assertCleanMonitor(monitor, test.info());
  });
});
