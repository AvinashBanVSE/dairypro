import { APIRequestContext } from '@playwright/test';

/**
 * Tenant context resolution shared by the business-owner data suites (S05–S08).
 *
 * Each suite iterates over the 4 branch contexts (2 businesses × 2 branches)
 * and must authenticate as the owning user, then resolve the target branch
 * before sending tenant-scoped requests.
 */

export const OWNER_CREDENTIALS: Record<string, { phone: string; password: string }> = {
  '9000000001': { phone: '9000000001', password: 'Password@123' }, // Ramesh Patil — Anand Dairy
  '9000000002': { phone: '9000000002', password: 'Password@123' }, // Suresh Deshmukh — Gokul Dairy Farm
};

export interface TenantHeaders {
  Authorization: string;
  'X-Business-Context': string;
  'X-Branch-Context': string;
}

export interface TenantContext {
  token: string;
  businessId: string;
  branchId: string;
  branchCode: string;
  headers: TenantHeaders;
}

/**
 * Login as the given owner and resolve the named branch within their business.
 *
 * Returns the bearer token and tenant headers scoped to that branch.
 * Throws if the owner has no business (S03 not run) or the branch is missing
 * (S03/S04 not run).
 */
export async function resolveTenantContext(
  request: APIRequestContext,
  apiBase: string,
  ownerPhone: string,
  branchName: string
): Promise<TenantContext> {
  const credentials = OWNER_CREDENTIALS[ownerPhone];
  if (!credentials) {
    throw new Error(`Unknown owner phone: ${ownerPhone}`);
  }

  const loginRes = await request.post(`${apiBase}/auth/login`, {
    data: { phone: credentials.phone, password: credentials.password }
  });
  if (loginRes.status() !== 200) {
    throw new Error(`Login failed for owner ${ownerPhone} (${loginRes.status()}) — run S03 first`);
  }

  const loginData = await loginRes.json();
  const token = loginData.data.token as string;
  const businessId = loginData.data.user.business?.id as string;
  if (!businessId) {
    throw new Error(`Owner ${ownerPhone} has no business — run S03 first`);
  }

  const authHeaders = { Authorization: `Bearer ${token}`, 'X-Business-Context': businessId };
  const availRes = await request.get(`${apiBase}/branches/available`, { headers: authHeaders });
  if (availRes.status() !== 200) {
    throw new Error(`branches/available failed (${availRes.status()})`);
  }

  const availData = await availRes.json();
  const branch = (availData.data as any[]).find((b: any) => b.name === branchName);
  if (!branch) {
    throw new Error(`Branch "${branchName}" not found — run S03 + S04 first`);
  }

  return {
    token,
    businessId,
    branchId: branch.id,
    branchCode: branch.code,
    headers: {
      Authorization: `Bearer ${token}`,
      'X-Business-Context': businessId,
      'X-Branch-Context': branch.id,
    },
  };
}
