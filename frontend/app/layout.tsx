import type { Metadata, Viewport } from 'next';
import Providers from '@/components/ThemeProvider';
import PwaRegister from '@/components/PwaRegister';
import ZoomLock from '@/components/ZoomLock';
import './globals.css';

export const metadata: Metadata = {
  title: 'CareHub — Gestion de clinique',
  description:
    'CareHub : plateforme SaaS multi-tenant pour cliniques et cabinets — patients, rendez-vous, facturation et paiements locaux.',
  applicationName: 'CareHub',
  // PWA : installation sur l'écran d'accueil (Android) et barre dédiée (iOS)
  appleWebApp: {
    capable: true,
    statusBarStyle: 'default',
    title: 'CareHub',
  },
  icons: {
    icon: [
      { url: '/icon-192.png', sizes: '192x192', type: 'image/png' },
      { url: '/icon-512.png', sizes: '512x512', type: 'image/png' },
    ],
    apple: [{ url: '/apple-touch-icon.png', sizes: '180x180', type: 'image/png' }],
  },
};

export const viewport: Viewport = {
  width: 'device-width',
  initialScale: 1,
  // Comportement d'application native installée : aucun zoom au pincement
  // ni au double-tap (complété par touch-action dans globals.css).
  maximumScale: 1,
  userScalable: false,
  viewportFit: 'cover',
  themeColor: '#4F46E5',
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="fr">
      <body>
        <Providers>{children}</Providers>
        <PwaRegister />
        <ZoomLock />
      </body>
    </html>
  );
}
