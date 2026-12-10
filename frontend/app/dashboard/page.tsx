'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { api, loadSession, type MeResponse, type OrgUser } from '@/lib/api';

const MODULES = [
  {
    title: 'Patients',
    text: 'Dossiers patients, historique et recherche rapide pour l’accueil.',
    detail: 'Phase B',
  },
  {
    title: 'Rendez-vous',
    text: 'Agenda des praticiens, réservation et rappels pour réduire les absences.',
    detail: 'Phase B',
  },
  {
    title: 'Facturation & paiements',
    text: 'Factures, paiements Mobile Money (FedaPay/KKiaPay) et reçus PDF automatiques.',
    detail: 'Phase C',
  },
];

export default function DashboardPage() {
  const router = useRouter();
  const [session, setSession] = useState<MeResponse | null>(null);
  const [users, setUsers] = useState<OrgUser[] | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    (async () => {
      try {
        const me = await loadSession();
        setSession(me);
        if (me.permissions.includes('users.view') || me.permissions.includes('*')) {
          try {
            const response = await api.users();
            setUsers(response.data);
          } catch {
            setUsers(null);
          }
        }
      } catch {
        router.replace('/login');
      }
    })();
  }, [router]);

  async function logout() {
    try {
      await api.logout();
    } catch {
      // Même en cas d'échec réseau, on revient à l'écran de connexion.
    }
    router.push('/login');
  }

  if (!session) {
    return <p className="loading">Chargement de votre espace…</p>;
  }

  const { user, organization, permissions } = session;

  return (
    <>
      <header className="topbar">
        <div>
          <span className="brand">
            Care<span>Hub</span>
          </span>{' '}
          <span className="session-info">
            {organization?.name ?? 'Plateforme'} — {user.role_label}
          </span>
        </div>
        <button type="button" className="btn" onClick={logout}>
          Se déconnecter
        </button>
      </header>

      <main className="dashboard">
        <h1>Bonjour, {user.name}</h1>
        <p className="subtitle">
          Vous êtes connecté à <strong>{organization?.name}</strong> ({organization?.slug}) avec le rôle{' '}
          <strong>{user.role_label}</strong>. Vos données sont isolées des autres organisations.
        </p>

        {error && <p className="form-error">{error}</p>}

        <section className="stats-grid" aria-label="Résumé">
          <article className="card">
            <p className="stat-label">Organisation</p>
            <p className="stat-value" style={{ fontSize: '1.2rem' }}>{organization?.type === 'clinic' ? 'Clinique' : organization?.type}</p>
            <p className="stat-hint">{organization?.city ?? 'Ville non renseignée'}</p>
          </article>
          <article className="card">
            <p className="stat-label">Votre rôle</p>
            <p className="stat-value" style={{ fontSize: '1.2rem' }}>{user.role_label}</p>
            <p className="stat-hint">{user.email}</p>
          </article>
          <article className="card">
            <p className="stat-label">Permissions actives</p>
            <p className="stat-value">{permissions.includes('*') ? 'Toutes' : permissions.length}</p>
            <p className="stat-hint">Contrôlées côté serveur (RBAC)</p>
          </article>
          <article className="card">
            <p className="stat-label">Équipe de l’espace</p>
            <p className="stat-value">{users ? users.length : '—'}</p>
            <p className="stat-hint">{users ? 'Comptes de votre organisation uniquement' : 'Non visible avec votre rôle'}</p>
          </article>
        </section>

        <section className="modules-grid" aria-label="Modules">
          {MODULES.map((module) => (
            <article className="card module-card" key={module.title}>
              <span className="badge">{module.detail}</span>
              <h2>{module.title}</h2>
              <p className="stat-hint">{module.text}</p>
            </article>
          ))}
        </section>

        <section className="card" aria-label="Équipe">
          <h2>Équipe de votre organisation</h2>
          {users ? (
            <table>
              <thead>
                <tr>
                  <th>Nom</th>
                  <th>Email</th>
                  <th>Rôle</th>
                  <th>Statut</th>
                </tr>
              </thead>
              <tbody>
                {users.map((member) => (
                  <tr key={member.id}>
                    <td>{member.name}</td>
                    <td>{member.email}</td>
                    <td>
                      <span className="role-pill">{member.role_label}</span>
                    </td>
                    <td>{member.is_active ? 'Actif' : 'Inactif'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : (
            <p className="stat-hint">
              Votre rôle ({user.role_label}) n’inclut pas la permission <code>users.view</code> : la liste de
              l’équipe est refusée par le serveur (403), même si vous modifiez l’interface. C’est le RBAC.
            </p>
          )}
        </section>
      </main>
    </>
  );
}
