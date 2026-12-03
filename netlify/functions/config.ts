import type { Handler } from '@netlify/functions';

const jsonHeaders: Record<string, string> = {
  'Cache-Control': 'no-store',
  'Content-Type': 'application/json; charset=utf-8',
};

const handler: Handler = async (event) => {
  if (event.httpMethod !== 'GET') {
    return {
      statusCode: 405,
      headers: { ...jsonHeaders, Allow: 'GET' },
      body: JSON.stringify({ ok: false, error: 'Method not allowed.' }),
    };
  }

  const url = process.env.SUPABASE_URL?.trim();
  const publishableKey = process.env.SUPABASE_ANON_KEY?.trim();

  if (!url || !publishableKey) {
    const missing = [
      ...(!url ? ['SUPABASE_URL'] : []),
      ...(!publishableKey ? ['SUPABASE_ANON_KEY'] : []),
    ];
    return {
      statusCode: 503,
      headers: jsonHeaders,
      body: JSON.stringify({ ok: false, missing }),
    };
  }

  if (!publishableKey.startsWith('sb_publishable_')) {
    return {
      statusCode: 503,
      headers: jsonHeaders,
      body: JSON.stringify({ ok: false, invalid: ['SUPABASE_ANON_KEY'] }),
    };
  }

  return {
    statusCode: 200,
    headers: jsonHeaders,
    body: JSON.stringify({ url, publishableKey }),
  };
};

export { handler };
