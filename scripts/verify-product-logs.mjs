// Exercise real API routes without printing credentials, tokens, or response bodies.
const base = process.env.API_BASE_URL || 'http://localhost:8000/api';
let token;
let productId;

async function request(method, path, body, expected) {
  const response = await fetch(`${base}${path}`, {
    method,
    signal: AbortSignal.timeout(10000),
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
  });
  console.log(`${method} ${path}: HTTP ${response.status}`);
  if (response.status !== expected) {
    throw new Error(`Expected HTTP ${expected}; response body withheld.`);
  }
  return response.json();
}

try {
  const login = await request('POST', '/login', {
    email: process.env.DEMO_EMAIL || 'admin@toko.local',
    password: process.env.DEMO_PASSWORD || 'password123',
  }, 200);
  token = login.access_token;
  if (!token) throw new Error('Login did not return an access token.');

  const product = await request('POST', '/products', {
    name: 'Produk Uji Log',
    sku: `T6-LOG-${crypto.randomUUID()}`,
    category: 'Pengujian',
    price: 1000,
    stock: 2,
    status: 'available',
  }, 201);
  productId = product.data.id;
  await request('PUT', `/products/${productId}`, { stock: 3 }, 200);
  await request('POST', '/products', {}, 422);
  console.log('Three real log events triggered: created, updated, validation_failed.');
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
} finally {
  if (token) {
    try {
      if (productId) await request('DELETE', `/products/${productId}`, undefined, 200);
    } catch {
      console.error('Demo product cleanup failed; inspect demo data before repeating.');
      process.exitCode = 1;
    }
    try {
      await request('POST', '/logout', undefined, 200);
    } catch {
      console.error('Demo token logout failed.');
      process.exitCode = 1;
    }
  }
}
