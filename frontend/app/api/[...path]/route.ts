import type { NextRequest } from 'next/server';
import { NextResponse } from 'next/server';

/**
 * Proxy same-origin vers le backend Laravel.
 *
 * Le navigateur ne parle qu'au frontend (cookies first-party, pas de CORS) ;
 * ce handler relaie la requête au backend en réseau privé.
 * L'adresse backend est lue au runtime (INTERNAL_API_URL), contrairement
 * aux `rewrites` Next.js qui sont figés au moment du build.
 */
function backendBase(): string {
  const internal = process.env.INTERNAL_API_URL;
  if (internal) {
    return internal.startsWith('http') ? internal : `http://${internal}`;
  }
  return 'http://localhost:8000';
}

async function proxy(request: NextRequest): Promise<NextResponse> {
  const target = new URL(
    `${request.nextUrl.pathname}${request.nextUrl.search}`,
    backendBase(),
  );

  const headers = new Headers();
  const cookie = request.headers.get('cookie');
  if (cookie) headers.set('cookie', cookie);
  const contentType = request.headers.get('content-type');
  if (contentType) headers.set('content-type', contentType);
  const authorization = request.headers.get('authorization');
  if (authorization) headers.set('authorization', authorization);
  headers.set('x-forwarded-host', request.nextUrl.host);
  headers.set('x-forwarded-proto', request.nextUrl.protocol.replace(':', ''));

  const hasBody = request.method !== 'GET' && request.method !== 'HEAD';
  const body = hasBody ? await request.arrayBuffer() : undefined;

  let upstream: Response;
  try {
    upstream = await fetch(target, {
      method: request.method,
      headers,
      body: body && body.byteLength > 0 ? body : undefined,
      redirect: 'manual',
    });
  } catch {
    return NextResponse.json(
      { message: 'Backend indisponible (proxy CareHub).' },
      { status: 502 },
    );
  }

  const responseBody = await upstream.arrayBuffer();
  const responseHeaders = new Headers();
  const responseContentType = upstream.headers.get('content-type');
  if (responseContentType) responseHeaders.set('content-type', responseContentType);

  // Transférer chaque Set-Cookie (access + refresh) au navigateur.
  const setCookies = upstream.headers.getSetCookie?.() ?? [];
  if (setCookies.length > 0) {
    for (const setCookie of setCookies) {
      responseHeaders.append('set-cookie', setCookie);
    }
  } else {
    const single = upstream.headers.get('set-cookie');
    if (single) responseHeaders.set('set-cookie', single);
  }

  return new NextResponse(responseBody, {
    status: upstream.status,
    headers: responseHeaders,
  });
}

export const GET = proxy;
export const POST = proxy;
export const PATCH = proxy;
export const PUT = proxy;
export const DELETE = proxy;
