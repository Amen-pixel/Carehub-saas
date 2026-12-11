'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { api } from '@/lib/api';
import ThemeToggle from '@/components/ThemeToggle';

interface Props {
  organizationName: string | null;
  roleLabel: string;
}

export default function AppHeader({ organizationName, roleLabel }: Props) {
  const router = useRouter();

  async function logout() {
    try {
      await api.logout();
    } catch {
      // Même en cas d'échec réseau, on revient à l'écran de connexion.
    }
    router.push('/login');
  }

  return (
    <header className="topbar">
      <div className="topbar-left">
        <span className="brand">
          Care<span>Hub</span>
        </span>
        <nav className="nav-links" aria-label="Navigation principale">
          <Link href="/dashboard">Accueil</Link>
          <Link href="/patients">Patients</Link>
          <Link href="/appointments">Rendez-vous</Link>
          <Link href="/billing">Facturation</Link>
        </nav>
      </div>
      <div className="topbar-right">
        <span className="session-info">
          {organizationName} — {roleLabel}
        </span>
        <ThemeToggle />
        <button type="button" className="btn" onClick={logout}>
          Se déconnecter
        </button>
      </div>
    </header>
  );
}
