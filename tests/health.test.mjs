import assert from 'node:assert/strict';
import { test } from 'node:test';
import { handler } from '../netlify/functions/health.ts';

test('health endpoint reports configuration without exposing values', async (t) => {
  const originalUrl = process.env.SUPABASE_URL;
  const originalKey = process.env.SUPABASE_ANON_KEY;
  const originalFetch = globalThis.fetch;

  t.after(() => {
    if (originalUrl === undefined) {
      delete process.env.SUPABASE_URL;
    } else {
      process.env.SUPABASE_URL = originalUrl;
    }

    if (originalKey === undefined) {
      delete process.env.SUPABASE_ANON_KEY;
    } else {
      process.env.SUPABASE_ANON_KEY = originalKey;
    }
    globalThis.fetch = originalFetch;
  });

  delete process.env.SUPABASE_URL;
  delete process.env.SUPABASE_ANON_KEY;

  const missingConfig = await handler({ httpMethod: 'GET' }, {});
  assert.equal(missingConfig.statusCode, 503);
  assert.deepEqual(JSON.parse(missingConfig.body ?? ''), {
    ok: false,
    missing: ['SUPABASE_URL', 'SUPABASE_ANON_KEY'],
  });

  process.env.SUPABASE_URL = 'https://farm.example.invalid';
  process.env.SUPABASE_ANON_KEY = 'sb_publishable_test-key-not-a-secret';
  let healthRequestUrl = '';
  globalThis.fetch = async (input) => {
    healthRequestUrl = String(input);
    return new Response('true', {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    });
  };

  const ready = await handler({ httpMethod: 'GET' }, {});
  assert.equal(ready.statusCode, 200);
  assert.deepEqual(JSON.parse(ready.body ?? ''), { ok: true, database: 'connected' });
  assert.match(healthRequestUrl, /\/rest\/v1\/rpc\/app_health$/);
  assert.equal(ready.body?.includes('sb_publishable_test-key-not-a-secret'), false);

  globalThis.fetch = async () => new Response('{"message":"function missing"}', {
    status: 404,
    headers: { 'Content-Type': 'application/json' },
  });
  const unavailable = await handler({ httpMethod: 'GET' }, {});
  assert.equal(unavailable.statusCode, 503);
  assert.deepEqual(JSON.parse(unavailable.body ?? ''), {
    ok: false,
    database: 'unavailable',
  });

  const rejectedMethod = await handler({ httpMethod: 'POST' }, {});
  assert.equal(rejectedMethod.statusCode, 405);

  process.env.SUPABASE_ANON_KEY = 'sb_secret_do-not-use';
  const rejectedSecretKey = await handler({ httpMethod: 'GET' }, {});
  assert.equal(rejectedSecretKey.statusCode, 503);
  assert.deepEqual(JSON.parse(rejectedSecretKey.body ?? ''), {
    ok: false,
    invalid: ['SUPABASE_ANON_KEY'],
  });
});
