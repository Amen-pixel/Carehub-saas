/** @type {import('next').NextConfig} */
const internalApi = process.env.INTERNAL_API_URL;
const backendBase = internalApi
  ? internalApi.startsWith('http')
    ? internalApi
    : `http://${internalApi}`
  : 'http://localhost:8000';

const nextConfig = {
  // Same-origin proxy: le navigateur ne parle qu'au frontend (cookies first-party),
  // Next relaie /api/* vers le backend (réseau privé Docker / Render).
  async rewrites() {
    return [
      {
        source: '/api/:path*',
        destination: `${backendBase}/api/:path*`,
      },
    ];
  },
};

export default nextConfig;
