import type { Metadata } from 'next';
import './globals.css';

export const metadata: Metadata = {
  title: 'CareHub — Gestion de clinique',
  description:
    'CareHub : plateforme SaaS multi-tenant pour cliniques et cabinets — patients, rendez-vous, facturation et paiements locaux.',
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="fr">
      <body>{children}</body>
    </html>
  );
}
