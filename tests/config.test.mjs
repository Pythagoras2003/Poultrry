import assert from 'node:assert/strict';
import { test } from 'node:test';
import { handler } from '../netlify/functions/config.ts';

test('config endpoint only returns the public Supabase configuration', async (t) => {
  const originalUrl = process.env.SUPABASE_URL;
  const originalKey = process.env.SUPABASE_ANON_KEY;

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
  });

  delete process.env.SUPABASE_URL;
  delete process.env.SUPABASE_ANON_KEY;
  const missing = await handler({ httpMethod: 'GET' }, {});
  assert.equal(missing.statusCode, 503);
  assert.deepEqual(JSON.parse(missing.body ?? ''), {
    ok: false,
    missing: ['SUPABASE_URL', 'SUPABASE_ANON_KEY'],
  });

  process.env.SUPABASE_URL = 'https://farm.example.invalid';
  process.env.SUPABASE_ANON_KEY = 'sb_publishable_test-value';
  const configured = await handler({ httpMethod: 'GET' }, {});
  assert.equal(configured.statusCode, 200);
  assert.deepEqual(JSON.parse(configured.body ?? ''), {
    url: 'https://farm.example.invalid',
    publishableKey: 'sb_publishable_test-value',
  });

  process.env.SUPABASE_ANON_KEY = 'sb_secret_do-not-expose';
  const secretKey = await handler({ httpMethod: 'GET' }, {});
  assert.equal(secretKey.statusCode, 503);
  assert.deepEqual(JSON.parse(secretKey.body ?? ''), {
    ok: false,
    invalid: ['SUPABASE_ANON_KEY'],
  });

  const rejectedMethod = await handler({ httpMethod: 'POST' }, {});
  assert.equal(rejectedMethod.statusCode, 405);
});
