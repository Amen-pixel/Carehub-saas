'use client';

import { useCallback, useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import AppHeader from '@/components/AppHeader';
import {
  api,
  ApiError,
  loadSession,
  type MeResponse,
  type Patient,
  type PatientFormValues,
} from '@/lib/api';

const EMPTY_FORM: PatientFormValues = {
  first_name: '',
  last_name: '',
  phone: '',
  email: '',
  birth_date: '',
  gender: '',
  address: '',
  notes: '',
};

export default function PatientsPage() {
  const router = useRouter();
  const [session, setSession] = useState<MeResponse | null>(null);
  const [patients, setPatients] = useState<Patient[]>([]);
  const [form, setForm] = useState<PatientFormValues>(EMPTY_FORM);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [search, setSearch] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const canManage = session
    ? session.permissions.includes('patients.manage') || session.permissions.includes('*')
    : false;

  const loadPatients = useCallback(async (q = '') => {
    const response = await api.patients(q);
    setPatients(response.data);
  }, []);

  useEffect(() => {
    (async () => {
      try {
        const me = await loadSession();
        setSession(me);
        await loadPatients();
      } catch {
        router.replace('/login');
      }
    })();
  }, [loadPatients, router]);

  const set = (key: keyof PatientFormValues) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) =>
    setForm((current) => ({ ...current, [key]: e.target.value }));

  async function onSubmit(event: React.FormEvent) {
    event.preventDefault();
    setError('');
    setLoading(true);
    try {
      if (editingId !== null) {
        await api.updatePatient(editingId, form);
      } else {
        await api.createPatient(form);
      }
      setForm(EMPTY_FORM);
      setEditingId(null);
      await loadPatients(search);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Enregistrement impossible.');
    } finally {
      setLoading(false);
    }
  }

  function startEdit(patient: Patient) {
    setEditingId(patient.id);
    setForm({
      first_name: patient.first_name,
      last_name: patient.last_name,
      phone: patient.phone,
      email: patient.email ?? '',
      birth_date: patient.birth_date ?? '',
      gender: patient.gender ?? '',
      address: patient.address ?? '',
      notes: patient.notes ?? '',
    });
    setError('');
  }

  async function remove(patient: Patient) {
    if (!window.confirm(`Supprimer ${patient.full_name} ? Cette action est impossible s’il a des rendez-vous.`)) return;
    setError('');
    try {
      await api.deletePatient(patient.id);
      await loadPatients(search);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Suppression impossible.');
    }
  }

  if (!session) {
    return <p className="loading">Chargement de votre espace…</p>;
  }

  return (
    <>
      <AppHeader organizationName={session.organization?.name ?? null} roleLabel={session.user.role_label} />
      <main className="dashboard">
        <h1>Patients</h1>
        <p className="subtitle">
          Dossiers patients de <strong>{session.organization?.name}</strong> — isolation par organisation
          garantie côté serveur.
        </p>

        {error && (
          <p className="form-error" role="alert">
            {error}
          </p>
        )}

        {canManage ? (
          <section className="card form-card">
            <h2>{editingId !== null ? 'Modifier le patient' : 'Nouveau patient'}</h2>
            <form onSubmit={onSubmit}>
              <div className="form-grid">
                <div>
                  <label htmlFor="first_name">Prénom</label>
                  <input id="first_name" value={form.first_name} onChange={set('first_name')} required />
                </div>
                <div>
                  <label htmlFor="last_name">Nom</label>
                  <input id="last_name" value={form.last_name} onChange={set('last_name')} required />
                </div>
                <div>
                  <label htmlFor="phone">Téléphone</label>
                  <input id="phone" value={form.phone} onChange={set('phone')} required placeholder="+229 …" />
                </div>
                <div>
                  <label htmlFor="email">Email (optionnel)</label>
                  <input id="email" type="email" value={form.email} onChange={set('email')} />
                </div>
                <div>
                  <label htmlFor="birth_date">Date de naissance</label>
                  <input id="birth_date" type="date" value={form.birth_date} onChange={set('birth_date')} />
                </div>
                <div>
                  <label htmlFor="gender">Sexe</label>
                  <select id="gender" value={form.gender} onChange={set('gender')}>
                    <option value="">—</option>
                    <option value="F">Femme</option>
                    <option value="M">Homme</option>
                    <option value="Autre">Autre</option>
                  </select>
                </div>
              </div>
              <div className="form-actions">
                <button type="submit" className="btn btn-primary-inline" disabled={loading}>
                  {editingId !== null ? 'Enregistrer' : 'Ajouter le patient'}
                </button>
                {editingId !== null && (
                  <button
                    type="button"
                    className="btn"
                    onClick={() => {
                      setEditingId(null);
                      setForm(EMPTY_FORM);
                    }}
                  >
                    Annuler
                  </button>
                )}
              </div>
            </form>
          </section>
        ) : (
          <p className="card stat-hint">
            Votre rôle ({session.user.role_label}) peut consulter les patients mais pas les modifier (RBAC).
          </p>
        )}

        <section className="card">
          <div className="toolbar">
            <div className="toolbar-field grow-field">
              <label htmlFor="search">Rechercher (nom, téléphone, email)</label>
              <input
                id="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Ex. Bello ou 97 00…"
              />
            </div>
            <button
              type="button"
              className="btn"
              onClick={() => void loadPatients(search).catch(() => setError('Recherche impossible.'))}
            >
              Rechercher
            </button>
          </div>

          {patients.length === 0 ? (
            <p className="stat-hint">Aucun patient trouvé.</p>
          ) : (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Patient</th>
                    <th>Téléphone</th>
                    <th>Email</th>
                    <th>Naissance</th>
                    {canManage && <th>Actions</th>}
                  </tr>
                </thead>
                <tbody>
                  {patients.map((patient) => (
                    <tr key={patient.id}>
                      <td>
                        <strong>{patient.full_name}</strong>
                      </td>
                      <td>{patient.phone}</td>
                      <td>{patient.email ?? '—'}</td>
                      <td>{patient.birth_date ?? '—'}</td>
                      {canManage && (
                        <td>
                          <div className="row-actions">
                            <button type="button" className="btn btn-small" onClick={() => startEdit(patient)}>
                              Modifier
                            </button>
                            <button
                              type="button"
                              className="btn btn-small btn-danger-ghost"
                              onClick={() => void remove(patient)}
                            >
                              Supprimer
                            </button>
                          </div>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      </main>
    </>
  );
}
