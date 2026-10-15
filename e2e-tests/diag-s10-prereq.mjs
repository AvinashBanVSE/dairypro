// Diagnostic: check whether S03-S08 prerequisite data exists for S10.
// Logs in as business owner 1 (Ramesh Patil) and probes products/customers/subscriptions.
const API_BASE = 'http://localhost:8000/api/v1';

async function main() {
  const login = await fetch(`${API_BASE}/auth/login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ phone: '9000000001', password: 'Password@123' }),
  });
  const loginBody = await login.json();
  if (login.status !== 200) {
    console.log(`LOGIN FAILED (${login.status}):`, JSON.stringify(loginBody));
    process.exit(1);
  }
  const token = loginBody.data.token;
  const businessId = loginBody.data.user.business?.id;
  console.log('Login OK, business:', businessId);
  const headers = { Authorization: `Bearer ${token}`, 'X-Business-Context': businessId, Accept: 'application/json' };

  const probe = async (label, url) => {
    const res = await fetch(`${API_BASE}${url}`, { headers });
    const body = await res.json();
    const list = body.data?.data ?? body.data ?? [];
    const count = Array.isArray(list) ? list.length : 0;
    console.log(`${label}: HTTP ${res.status}, count=${count}${Array.isArray(list) && list[0] ? `, sample=${JSON.stringify(list[0]).slice(0, 180)}` : ''}`);
  };

  await probe('S03 branches (available)', '/branches/available');
  await probe('S05 products (Amul)', '/products?search=Amul%20Pure%20Cow%20Ghee');
  await probe('S06 customers (Vitthal)', '/customers?search=Vitthal%20Patil');
  await probe('S07 subscriptions', '/subscriptions');
  await probe('S08 inventory', '/inventory');

  const logout = await fetch(`${API_BASE}/auth/logout`, { method: 'POST', headers: { Authorization: `Bearer ${token}` } }).catch(() => {});
  console.log('done');
}

main().catch((e) => { console.error('FATAL', e.message); process.exit(1); });
