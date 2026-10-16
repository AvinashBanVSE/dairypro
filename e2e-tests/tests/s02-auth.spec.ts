import { test, expect } from '@playwright/test';

/**
 * S02: Authentication & Session
 *
 * Purpose: Verify login/logout, token management, profile.
 *
 * Operations:
 * 1. Login success (portal owner) + /auth/me + logout + token revocation
 * 2. Login failure (wrong password -> 422)
 * 3. Profile update + revert
 *
 * Duration: ~2 minutes
 * Dependencies: S01
 *
 * NOTE: Login route is rate-limited to 5 attempts/minute (throttle:5,1),
 * keyed by IP. This suite performs exactly 3 login attempts so that S01 + S02
 * stay under the limit when run back-to-back.
 *
 * NOTE: The "inactive account" case is intentionally NOT covered here because
 * the seed data contains no inactive user. It is deferred to S14 (Users, Roles
 * & Permissions), which creates users with is_active=false.
 */

test.describe.configure({ mode: 'serial' });

test.describe('S02 - Authentication & Session', () => {
  const API_BASE = 'http://localhost:8010/api/v1';
  const PORTAL_OWNER = { phone: '7507980750', password: 'Avinash@1003' };

  test('Login success, /auth/me, logout, and token revocation', async ({ request }) => {
    test.setTimeout(60000);

    // --- 1. Login ---
    console.log('🔐 [S02] Logging in as portal owner...');
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: PORTAL_OWNER.phone, password: PORTAL_OWNER.password }
    });

    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    expect(loginData).toHaveProperty('success', true);
    expect(loginData).toHaveProperty('message', 'Login successful');
    expect(loginData.data).toHaveProperty('token');
    expect(loginData.data).toHaveProperty('user');
    expect(loginData.data.user).toHaveProperty('phone', PORTAL_OWNER.phone);
    expect(loginData.data.user).toHaveProperty('roles');

    const token = loginData.data.token as string;
    expect(token.length).toBeGreaterThan(20);
    console.log(`✅ Login successful — token: ${token.substring(0, 16)}...`);

    // --- 2. /auth/me with the token ---
    console.log('🔍 [S02] Verifying /auth/me with the issued token...');
    const meRes = await request.get(`${API_BASE}/auth/me`, {
      headers: { Authorization: `Bearer ${token}` }
    });

    expect(meRes.status()).toBe(200);
    const meData = await meRes.json();
    expect(meData).toHaveProperty('success', true);
    expect(meData.data.user).toHaveProperty('phone', PORTAL_OWNER.phone);
    console.log('✅ /auth/me returns the authenticated user');

    // --- 3. Logout (revokes the current token) ---
    console.log('🔓 [S02] Logging out...');
    const logoutRes = await request.post(`${API_BASE}/auth/logout`, {
      headers: { Authorization: `Bearer ${token}` }
    });

    expect(logoutRes.status()).toBe(200);
    const logoutData = await logoutRes.json();
    expect(logoutData).toHaveProperty('success', true);
    console.log('✅ Logout successful');

    // --- 4. Revoked token must no longer authenticate ---
    console.log('🔒 [S02] Verifying the revoked token is rejected...');
    const revokedRes = await request.get(`${API_BASE}/auth/me`, {
      headers: { Authorization: `Bearer ${token}` }
    });

    expect(revokedRes.status()).toBe(401);
    console.log('✅ Revoked token correctly rejected with 401');
  });

  test('Login failure with wrong password returns 422', async ({ request }) => {
    test.setTimeout(30000);

    console.log('❌ [S02] Attempting login with a wrong password...');
    const res = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: PORTAL_OWNER.phone, password: 'WrongPassword@1' }
    });

    expect(res.status()).toBe(422);
    const data = await res.json();
    expect(data).toHaveProperty('errors');
    expect(data.errors).toHaveProperty('phone');
    expect(data.errors.phone[0]).toContain('credentials are incorrect');
    console.log('✅ Wrong password correctly rejected with 422');
  });

  test('Profile update succeeds and is reverted', async ({ request }) => {
    test.setTimeout(60000);

    // Login to obtain a token
    const loginRes = await request.post(`${API_BASE}/auth/login`, {
      data: { phone: PORTAL_OWNER.phone, password: PORTAL_OWNER.password }
    });
    expect(loginRes.status()).toBe(200);
    const loginData = await loginRes.json();
    const token = loginData.data.token as string;
    const originalName = loginData.data.user.name as string;

    const headers = { Authorization: `Bearer ${token}` };

    // --- 1. Update the display name ---
    const tempName = 'Portal Owner S02 Temp';
    console.log(`✏️  [S02] Updating profile name to "${tempName}"...`);
    const updateRes = await request.put(`${API_BASE}/auth/profile`, {
      headers,
      data: { name: tempName }
    });

    expect(updateRes.status()).toBe(200);
    const updateData = await updateRes.json();
    expect(updateData).toHaveProperty('success', true);
    expect(updateData.data.user).toHaveProperty('name', tempName);
    console.log('✅ Profile name updated');

    // --- 2. Revert the name so later suites see the original value ---
    console.log(`↩️  [S02] Reverting profile name to "${originalName}"...`);
    const revertRes = await request.put(`${API_BASE}/auth/profile`, {
      headers,
      data: { name: originalName }
    });

    expect(revertRes.status()).toBe(200);
    const revertData = await revertRes.json();
    expect(revertData.data.user).toHaveProperty('name', originalName);
    console.log('✅ Profile name reverted');

    // --- 3. Logout to keep the session clean ---
    await request.post(`${API_BASE}/auth/logout`, { headers });
  });
});
