'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import AppHeader from '@/components/AppHeader';
import {
  api,
  loadSession,
  type DashboardStats,
  type MeResponse,
  type OrgUser,
} from '@/lib/api';

export default function DashboardPage() {
  const router = useRouter();
  const [session, setSession] = useState<MeResponse | null>(null);
  const [users, setUsers] = useState<OrgUser[] | null>(null);
  const [stats, setStats] = useState<DashboardStats | null>(null);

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
        try {
          const response = await api.dashboardStats();
          setStats(response.data);
        } catch {
          setStats(null);
        }
      } catch {
        router.replace('/login');
      }
    })();
  }, [router]);

  if (!session) {
    return <p className="loading">Chargement de votre espace…</p>;
  }

  const { user, organization } = session;

  return (
    <>
      <AppHeader organizationName={organization?.name ?? null} roleLabel={user.role_label} />
      <main className="dashboard">
        <h1>Bonjour, {user.name}</h1>
        <p className="subtitle">
          Espace <strong>{organization?.name}</strong> ({organization?.slug}) — vos données sont isolées des
          autres organisations.
        </p>

        <section className="stats-grid" aria-label="Résumé">
          <article className="card">
            <p className="stat-label">Patients</p>
            <p className="stat-value">{stats ? stats.patients_total : '—'}</p>
            <p className="stat-hint">Dossiers dans votre organisation</p>
          </article>
          <article className="card">
            <p className="stat-label">Rendez-vous aujourd’hui</p>
            <p className="stat-value">{stats ? stats.appointments_today : '—'}</p>
            <p className="stat-hint">Hors annulations</p>
          </article>
          <article className="card">
            <p className="stat-label">À venir</p>
            <p className="stat-value">{stats ? stats.upcoming_appointments : '—'}</p>
            <p className="stat-hint">Prévus ou confirmés</p>
          </article>
          <article className="card">
            <p className="stat-label">Praticiens</p>
            <p className="stat-value">{stats ? stats.practitioners_total : '—'}</p>
            <p className="stat-hint">Comptes praticien actifs</p>
          </article>
        </section>

        <section className="modules-grid" aria-label="Modules">
          <Link href="/patients" className="module-link">
            <article className="card module-card">
              <span className="badge badge-live">Disponible</span>
              <h2>Patients</h2>
              <p className="stat-hint">Créer, rechercher et modifier les dossiers patients.</p>
            </article>
          </Link>
          <Link href="/appointments" className="module-link">
            <article className="card module-card">
              <span className="badge badge-live">Disponible</span>
              <h2>Rendez-vous</h2>
              <p className="stat-hint">Agenda, confirmations et suivi des consultations.</p>
            </article>
          </Link>
          <Link href="/billing" className="module-link">
            <article className="card module-card">
              <span className="badge badge-live">Disponible</span>
              <h2>Facturation & paiements</h2>
              <p className="stat-hint">
                Factures, Mobile Money (FedaPay/KKiaPay) et reçus PDF.
                {stats ? ` Reste à recouvrer : ${stats.outstanding_xof.toLocaleString('fr-FR')} FCFA.` : ''}
              </p>
            </article>
          </Link>
        </section>

        <section className="card" aria-label="Équipe">
          <h2>Équipe de votre organisation</h2>
          {users ? (
            <div className="table-wrap">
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
            </div>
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
