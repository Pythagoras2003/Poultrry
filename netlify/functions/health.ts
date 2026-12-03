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

  const requiredVariables = ['SUPABASE_URL', 'SUPABASE_ANON_KEY'];
  const missing = requiredVariables.filter((name) => !process.env[name]?.trim());

  return {
    statusCode: missing.length === 0 ? 200 : 503,
    headers: jsonHeaders,
    body: JSON.stringify({ ok: missing.length === 0, missing }),
  };
};

export { handler };
