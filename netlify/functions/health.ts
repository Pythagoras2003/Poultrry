import type { Handler } from '@netlify/functions';
import { createClient } from '@supabase/supabase-js';

const jsonHeaders: Record<string, string> = {
  'Cache-Control': 'no-store',
  'Content-Type': 'application/json; charset=utf-8',
};

const unavailableResponse = () => ({
  statusCode: 503,
  headers: jsonHeaders,
  body: JSON.stringify({ ok: false, database: 'unavailable' }),
});

const handler: Handler = async (event) => {
  if (event.httpMethod !== 'GET') {
    return {
      statusCode: 405,
      headers: { ...jsonHeaders, Allow: 'GET' },
      body: JSON.stringify({ ok: false, error: 'Method not allowed.' }),
    };
  }

  const supabaseUrl = process.env.SUPABASE_URL?.trim();
  const supabaseKey = process.env.SUPABASE_ANON_KEY?.trim();

  if (!supabaseUrl || !supabaseKey) {
    const missing = [
      ...(!supabaseUrl ? ['SUPABASE_URL'] : []),
      ...(!supabaseKey ? ['SUPABASE_ANON_KEY'] : []),
    ];
    return {
      statusCode: 503,
      headers: jsonHeaders,
      body: JSON.stringify({ ok: false, missing }),
    };
  }

  if (!supabaseKey.startsWith('sb_publishable_')) {
    return {
      statusCode: 503,
      headers: jsonHeaders,
      body: JSON.stringify({ ok: false, invalid: ['SUPABASE_ANON_KEY'] }),
    };
  }

  try {
    const supabase = createClient(
      supabaseUrl,
      supabaseKey,
      {
        auth: {
          autoRefreshToken: false,
          detectSessionInUrl: false,
          persistSession: false,
        },
      },
    );
    const { data, error } = await supabase.rpc('app_health');

    if (error || data !== true) {
      console.error('Supabase readiness check failed.', error?.message ?? 'Health RPC returned an unexpected result.');
      return unavailableResponse();
    }

    return {
      statusCode: 200,
      headers: jsonHeaders,
      body: JSON.stringify({ ok: true, database: 'connected' }),
    };
  } catch (error) {
    console.error(
      'Supabase readiness check failed.',
      error instanceof Error ? error.message : 'Unknown error.',
    );
    return unavailableResponse();
  }
};

export { handler };
