'use client';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { api } from '@/lib/api';
import ThemeToggle from '@/components/ThemeToggle';

interface Props {
  organizationName: string | null;
  roleLabel: string;
}

const NAV_ITEMS = [
  { href: '/dashboard', label: 'Accueil' },
  { href: '/patients', label: 'Patients' },
  { href: '/appointments', label: 'Rendez-vous' },
  { href: '/billing', label: 'Facturation' },
] as const;

function isActive(pathname: string | null, href: string): boolean {
  if (!pathname) return false;
  return pathname === href || pathname.startsWith(`${href}/`);
}

export default function AppHeader({ organizationName, roleLabel }: Props) {
  const router = useRouter();
  const pathname = usePathname();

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
          <img src="/logo-icon.png" alt="" className="brand-logo" />
          Care<span>Hub</span>
        </span>
        <nav className="nav-links" aria-label="Navigation principale">
          {NAV_ITEMS.map((item) => {
            const active = isActive(pathname, item.href);
            return (
              <Link
                key={item.href}
                href={item.href}
                className={active ? 'nav-active' : undefined}
                aria-current={active ? 'page' : undefined}
              >
                {item.label}
              </Link>
            );
          })}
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
