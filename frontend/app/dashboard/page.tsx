'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import AppHeader from '@/components/AppHeader';
import {
  api,
  ApiError,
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
  const [showAddForm, setShowAddForm] = useState(false);
  const [memberForm, setMemberForm] = useState({
    name: '',
    email: '',
    password: '',
    role: 'secretary',
  });
  const [memberError, setMemberError] = useState('');
  const [memberNotice, setMemberNotice] = useState('');

  const loadUsers = useCallback(async () => {
    const response = await api.users();
    setUsers(response.data);
  }, []);

  useEffect(() => {
    (async () => {
      try {
        const me = await loadSession();
        setSession(me);
        if (me.permissions.includes('users.view') || me.permissions.includes('*')) {
          try {
            await loadUsers();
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
  }, [loadUsers, router]);

  const canManageUsers = session
    ? session.permissions.includes('users.manage') || session.permissions.includes('*')
    : false;

  async function onAddMember(event: React.FormEvent) {
    event.preventDefault();
    setMemberError('');
    setMemberNotice('');
    try {
      await api.createUser(memberForm);
      setMemberNotice(`${memberForm.name} a été ajouté à votre équipe et peut se connecter immédiatement.`);
      setMemberForm({ name: '', email: '', password: '', role: 'secretary' });
      setShowAddForm(false);
      await loadUsers();
    } catch (err) {
      setMemberError(err instanceof ApiError ? err.message : 'Ajout du membre impossible.');
    }
  }

  async function toggleActive(member: OrgUser) {
    setMemberError('');
    setMemberNotice('');
    try {
      await api.updateUser(member.id, { is_active: !member.is_active });
      await loadUsers();
    } catch (err) {
      setMemberError(err instanceof ApiError ? err.message : 'Mise à jour impossible.');
    }
  }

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
          <div className="section-head-row">
            <h2>Équipe de votre organisation</h2>
            {canManageUsers && (
              <button
                type="button"
                className="btn btn-primary-inline"
                onClick={() => {
                  setShowAddForm((current) => !current);
                  setMemberError('');
                }}
              >
                {showAddForm ? 'Fermer le formulaire' : '+ Ajouter un membre'}
              </button>
            )}
          </div>

          {memberNotice && (
            <p className="feedback feedback-success" role="status">
              {memberNotice}
            </p>
          )}
          {memberError && (
            <p className="form-error" role="alert">
              {memberError}
            </p>
          )}

          {canManageUsers && showAddForm && (
            <form onSubmit={onAddMember} className="add-member-form">
              <div className="form-grid">
                <div>
                  <label htmlFor="member-name">Nom complet</label>
                  <input
                    id="member-name"
                    value={memberForm.name}
                    onChange={(e) => setMemberForm({ ...memberForm, name: e.target.value })}
                    required
                    placeholder="Ex. Awa Diop"
                  />
                </div>
                <div>
                  <label htmlFor="member-email">Email (identifiant de connexion)</label>
                  <input
                    id="member-email"
                    type="email"
                    value={memberForm.email}
                    onChange={(e) => setMemberForm({ ...memberForm, email: e.target.value })}
                    required
                  />
                </div>
                <div>
                  <label htmlFor="member-role">Rôle dans la clinique</label>
                  <select
                    id="member-role"
                    value={memberForm.role}
                    onChange={(e) => setMemberForm({ ...memberForm, role: e.target.value })}
                  >
                    <option value="secretary">Secrétaire</option>
                    <option value="practitioner">Praticien</option>
                    <option value="manager">Manager</option>
                    {user.role === 'platform_admin' && <option value="admin">Administrateur</option>}
                  </select>
                </div>
                <div>
                  <label htmlFor="member-password">Mot de passe provisoire (8 caractères min.)</label>
                  <input
                    id="member-password"
                    type="password"
                    value={memberForm.password}
                    onChange={(e) => setMemberForm({ ...memberForm, password: e.target.value })}
                    required
                    minLength={8}
                    autoComplete="new-password"
                  />
                </div>
              </div>
              <p className="stat-hint" style={{ marginTop: 10 }}>
                Le membre pourra se connecter immédiatement avec cet email et ce mot de passe — communiquez-le-lui
                en toute sécurité. Aucun email d’invitation n’est encore envoyé automatiquement.
              </p>
              <div className="form-actions">
                <button type="submit" className="btn btn-primary-inline">
                  Ajouter le membre à la clinique
                </button>
              </div>
            </form>
          )}

          {users ? (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Nom</th>
                    <th>Email</th>
                    <th>Rôle</th>
                    <th>Statut</th>
                    {canManageUsers && <th>Actions</th>}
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
                      {canManageUsers && (
                        <td>
                          {member.id === user.id ? (
                            <span className="stat-hint">Vous</span>
                          ) : (
                            <button
                              type="button"
                              className="btn btn-small"
                              onClick={() => void toggleActive(member)}
                            >
                              {member.is_active ? 'Désactiver' : 'Réactiver'}
                            </button>
                          )}
                        </td>
                      )}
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
