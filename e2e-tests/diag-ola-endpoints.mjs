// Diagnostic: inspect the ACTUAL responses of the three OLA-dependent mobile
// endpoints when invoked by a delivery_staff user, printing raw status+body.
const API_BASE = 'http://localhost:8000/api/v1';

async function main() {
  // Staff user 9500000001 exists from earlier S10 attempts (B1 Main branch).
  const login = await fetch(`${API_BASE}/auth/login`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ phone: '9500000001', password: 'Password@123' }),
  });
  const loginBody = await login.json();
  if (login.status !== 200) {
    console.log(`LOGIN FAILED (${login.status}):`, JSON.stringify(loginBody));
    process.exit(1);
  }
  const token = loginBody.data.token;
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' };

  // Pick two assigned deliveries assigned to this staff for today.
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
  const assigned = await fetch(`${API_BASE}/mobile/deliveries/assigned?date=${today}`, { headers });
  const assignedBody = await assigned.json();
  const list = assignedBody.data ?? [];
  if (list.length < 2) {
    console.log('WARN: fewer than 2 assigned deliveries; sample list:', JSON.stringify(list.slice(0, 2)));
  }
  const ids = list.slice(0, 2).map((d) => d.id);
  console.log(`Assigned deliveries (${list.length}):`, ids);

  const show = async (label, url, init) => {
    const res = await fetch(url, { headers, ...init });
    let bodyText = await res.text();
    let body = null;
    try { body = JSON.parse(bodyText); } catch { /* non-JSON */ }
    console.log(`\n===== ${label} → HTTP ${res.status} =====`);
    console.log('body:', bodyText.slice(0, 600));
  };

  await show('POST /mobile/routes/optimize', `${API_BASE}/mobile/routes/optimize`, {
    method: 'POST',
    body: JSON.stringify({
      delivery_ids: ids,
      start_location: { latitude: 18.5204, longitude: 73.8567 },
    }),
  });

  if (ids[0]) {
    await show('GET /mobile/routes/delivery/{id}', `${API_BASE}/mobile/routes/delivery/${ids[0]}`);
  }

  await show('GET /mobile/geocode/reverse', `${API_BASE}/mobile/geocode/reverse?latitude=18.5204&longitude=73.8567`);

  await fetch(`${API_BASE}/auth/logout`, { method: 'POST', headers: { Authorization: `Bearer ${token}` } }).catch(() => {});
  console.log('\ndone');
}

main().catch((e) => { console.error('FATAL', e.message); process.exit(1); });