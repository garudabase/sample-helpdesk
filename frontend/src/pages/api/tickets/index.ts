import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const GET: APIRoute = async ({ url, cookies, locals }) => {
  const qs = url.searchParams.toString();
  const path = qs ? `/api/v1/tickets?${qs}` : '/api/v1/tickets';
  return authenticatedProxy(cookies, locals.locale, path);
};

export const POST: APIRoute = async ({ request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  const idemKey = request.headers.get('Idempotency-Key');
  const headers: Record<string, string> = {};
  if (idemKey) {
    headers['Idempotency-Key'] = idemKey;
  }
  return authenticatedProxy(cookies, locals.locale, '/api/v1/tickets', {
    method: 'POST',
    body,
    headers,
  });
};
