import type { MetadataRoute } from 'next';

// Manifest PWA CareHub : installable sur téléphone (Android/Chrome, iOS via
// « Sur l'écran d'accueil ») et sur ordinateur (Chrome/Edge/Brave).
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: 'CareHub — Gestion de clinique',
    short_name: 'CareHub',
    description:
      'CareHub : plateforme de gestion pour cliniques et cabinets — patients, rendez-vous, facturation et encaissements Mobile Money.',
    start_url: '/dashboard',
    scope: '/',
    display: 'standalone',
    orientation: 'any',
    lang: 'fr',
    background_color: '#EEF2FF',
    theme_color: '#4F46E5',
    categories: ['business', 'medical', 'productivity'],
    icons: [
      { src: '/icon-192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
      { src: '/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
      { src: '/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
    ],
  };
}
