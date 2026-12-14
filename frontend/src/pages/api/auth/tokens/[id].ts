import type { APIRoute } from 'astro';
import { authenticatedProxy } from '@/lib/bff';

export const DELETE: APIRoute = async ({ params, cookies, locals }) => {
  return authenticatedProxy(
    cookies,
    locals.locale,
    `/api/v1/auth/tokens/${encodeURIComponent(params.id ?? '')}`,
    { method: 'DELETE' },
  );
};
