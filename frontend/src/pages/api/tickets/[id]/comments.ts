import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const POST: APIRoute = async ({ params, request, cookies, locals }) => {
  const body = await request.json().catch(() => null);
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/tickets/${encodeURIComponent(params.id ?? '')}/comments`,
    {
      method: 'POST',
      body,
    },
  );
};
