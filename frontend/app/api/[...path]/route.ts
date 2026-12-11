import type { NextRequest } from 'next/server';
import { NextResponse } from 'next/server';

/**
 * Proxy same-origin vers le backend Laravel.
 *
 * Le navigateur ne parle qu'au frontend (cookies first-party, pas de CORS) ;
 * ce handler relaie la requête au backend. L'adresse est lue au runtime :
 * 1. INTERNAL_API_URL (réseau privé, ex. `carehub-api:10000` sur Render)
 * 2. BACKEND_PUBLIC_URL (repli public, ex. hostname Render du backend)
 * 3. http://localhost:8000 (dev hors Docker)
 */
function normalize(raw: string | undefined, preferHttps: boolean): string | null {
  if (!raw) return null;
  if (raw.startsWith('http://') || raw.startsWith('https://')) return raw;
  // host:port sans domaine public → réseau privé (http) ; hostname public → https.
  const hasPort = /:\d+$/.test(raw);
  const scheme = hasPort && !raw.includes('.onrender.com') ? 'http' : preferHttps ? 'https' : 'http';
  return `${scheme}://${raw}`;
}

function backendCandidates(): string[] {
  const candidates = [
    normalize(process.env.INTERNAL_API_URL, false),
    normalize(process.env.BACKEND_PUBLIC_URL, true),
  ].filter((value): value is string => Boolean(value));

  return [...new Set([...candidates, 'http://localhost:8000'])];
}

async function proxy(request: NextRequest): Promise<NextResponse> {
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

  const tried: string[] = [];
  for (const base of backendCandidates()) {
    const target = new URL(`${request.nextUrl.pathname}${request.nextUrl.search}`, base);
    tried.push(target.host);
    let upstream: Response;
    try {
      upstream = await fetch(target, {
        method: request.method,
        headers,
        body: body && body.byteLength > 0 ? body : undefined,
        redirect: 'manual',
      });
    } catch {
      continue; // réseau injoignable : essayer le candidat suivant
    }

    const responseBody = await upstream.arrayBuffer();
    const responseHeaders = new Headers();
    const responseContentType = upstream.headers.get('content-type');
    if (responseContentType) responseHeaders.set('content-type', responseContentType);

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

  return NextResponse.json(
    { message: `Backend indisponible via le proxy (hôtes essayés : ${tried.join(', ')}).` },
    { status: 502 },
  );
}

export const GET = proxy;
export const POST = proxy;
export const PATCH = proxy;
export const PUT = proxy;
export const DELETE = proxy;
