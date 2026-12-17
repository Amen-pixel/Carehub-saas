/** @type {import('next').NextConfig} */
const nextConfig = {
  async headers() {
    return [
      {
        // Le service worker ne doit jamais être mis en cache par le
        // navigateur intermédiaire : sinon les mises à jour de la PWA
        // mettraient des jours à arriver chez les utilisateurs.
        source: '/sw.js',
        headers: [
          { key: 'Cache-Control', value: 'public, max-age=0, must-revalidate' },
          { key: 'Service-Worker-Allowed', value: '/' },
        ],
      },
      {
        source: '/manifest.webmanifest',
        headers: [{ key: 'Cache-Control', value: 'public, max-age=3600' }],
      },
    ];
  },
};

export default nextConfig;
