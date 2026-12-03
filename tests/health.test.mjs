import assert from 'node:assert/strict';
import { test } from 'node:test';
import { handler } from '../netlify/functions/health.ts';

test('health endpoint reports configuration without exposing values', async (t) => {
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

  const missingConfig = await handler({ httpMethod: 'GET' }, {});
  assert.equal(missingConfig.statusCode, 503);
  assert.deepEqual(JSON.parse(missingConfig.body ?? ''), {
    ok: false,
    missing: ['SUPABASE_URL', 'SUPABASE_ANON_KEY'],
  });

  process.env.SUPABASE_URL = 'https://farm.example.invalid';
  process.env.SUPABASE_ANON_KEY = 'test-key-not-a-secret';
  const ready = await handler({ httpMethod: 'GET' }, {});
  assert.equal(ready.statusCode, 200);
  assert.deepEqual(JSON.parse(ready.body ?? ''), { ok: true, missing: [] });
  assert.equal(ready.body?.includes('test-key-not-a-secret'), false);

  const rejectedMethod = await handler({ httpMethod: 'POST' }, {});
  assert.equal(rejectedMethod.statusCode, 405);
});
