'use client';

import { useCallback, useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import AppHeader from '@/components/AppHeader';
import {
  api,
  ApiError,
  loadSession,
  type Appointment,
  type AppointmentStatus,
  type MeResponse,
  type Patient,
  type Practitioner,
} from '@/lib/api';

function todayIsoLocal(): string {
  const now = new Date();
  const local = new Date(now.getTime() - now.getTimezoneOffset() * 60_000);
  return local.toISOString().slice(0, 10);
}

function formatDateTime(iso: string): string {
  return new Intl.DateTimeFormat('fr-FR', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(iso));
}

export default function AppointmentsPage() {
  const router = useRouter();
  const [session, setSession] = useState<MeResponse | null>(null);
  const [patients, setPatients] = useState<Patient[]>([]);
  const [practitioners, setPractitioners] = useState<Practitioner[]>([]);
  const [appointments, setAppointments] = useState<Appointment[]>([]);
  const [error, setError] = useState('');

  const [dateFilter, setDateFilter] = useState(todayIsoLocal());
  const [statusFilter, setStatusFilter] = useState('');
  const [practitionerFilter, setPractitionerFilter] = useState('');

  const [patientId, setPatientId] = useState('');
  const [practitionerId, setPractitionerId] = useState('');
  const [startsAt, setStartsAt] = useState('');
  const [duration, setDuration] = useState(30);
  const [reason, setReason] = useState('');

  const canManage = session
    ? session.permissions.includes('appointments.manage') || session.permissions.includes('*')
    : false;

  const loadAppointments = useCallback(async () => {
    const response = await api.appointments({
      date: dateFilter || undefined,
      status: statusFilter || undefined,
      practitioner_id: practitionerFilter || undefined,
    });
    setAppointments(response.data);
  }, [dateFilter, statusFilter, practitionerFilter]);

  useEffect(() => {
    (async () => {
      try {
        const me = await loadSession();
        setSession(me);
        const [patientsResponse, practitionersResponse] = await Promise.all([
          api.patients(''),
          api.practitioners(),
        ]);
        setPatients(patientsResponse.data);
        setPractitioners(practitionersResponse.data);
      } catch {
        router.replace('/login');
      }
    })();
  }, [router]);

  useEffect(() => {
    if (session) {
      loadAppointments().catch(() => setError('Chargement des rendez-vous impossible.'));
    }
  }, [session, loadAppointments]);

  async function onCreate(event: React.FormEvent) {
    event.preventDefault();
    setError('');
    try {
      const start = new Date(startsAt);
      const end = new Date(start.getTime() + duration * 60_000);
      await api.createAppointment({
        patient_id: Number(patientId),
        practitioner_id: Number(practitionerId),
        starts_at: start.toISOString(),
        ends_at: end.toISOString(),
        reason,
      });
      setReason('');
      await loadAppointments();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Création impossible.');
    }
  }

  async function changeStatus(appointment: Appointment, status: AppointmentStatus) {
    setError('');
    try {
      await api.updateAppointment(appointment.id, { status });
      await loadAppointments();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Mise à jour impossible.');
    }
  }

  async function cancel(appointment: Appointment) {
    if (!window.confirm('Annuler ce rendez-vous ?')) return;
    setError('');
    try {
      await api.cancelAppointment(appointment.id);
      await loadAppointments();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Annulation impossible.');
    }
  }

  if (!session) {
    return <p className="loading">Chargement de votre espace…</p>;
  }

  return (
    <>
      <AppHeader organizationName={session.organization?.name ?? null} roleLabel={session.user.role_label} />
      <main className="dashboard">
        <h1>Rendez-vous</h1>
        <p className="subtitle">
          Agenda de <strong>{session.organization?.name}</strong> — les chevauchements praticien/patient sont
          refusés par le serveur.
        </p>

        {error && (
          <p className="form-error" role="alert">
            {error}
          </p>
        )}

        {canManage && (
          <section className="card form-card">
            <h2>Planifier un rendez-vous</h2>
            <form onSubmit={onCreate}>
              <div className="form-grid">
                <div>
                  <label htmlFor="patient">Patient</label>
                  <select id="patient" value={patientId} onChange={(e) => setPatientId(e.target.value)} required>
                    <option value="">Choisir un patient…</option>
                    {patients.map((patient) => (
                      <option key={patient.id} value={patient.id}>
                        {patient.full_name} — {patient.phone}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label htmlFor="practitioner">Praticien</label>
                  <select id="practitioner" value={practitionerId} onChange={(e) => setPractitionerId(e.target.value)} required>
                    <option value="">Choisir un praticien…</option>
                    {practitioners.map((practitioner) => (
                      <option key={practitioner.id} value={practitioner.id}>
                        {practitioner.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label htmlFor="starts_at">Date et heure</label>
                  <input
                    id="starts_at"
                    type="datetime-local"
                    value={startsAt}
                    onChange={(e) => setStartsAt(e.target.value)}
                    required
                  />
                </div>
                <div>
                  <label htmlFor="duration">Durée</label>
                  <select id="duration" value={duration} onChange={(e) => setDuration(Number(e.target.value))}>
                    <option value={15}>15 minutes</option>
                    <option value={30}>30 minutes</option>
                    <option value={60}>1 heure</option>
                  </select>
                </div>
                <div>
                  <label htmlFor="reason">Motif</label>
                  <input id="reason" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Consultation, contrôle…" />
                </div>
              </div>
              <div className="form-actions">
                <button type="submit" className="btn btn-primary-inline">
                  Planifier
                </button>
              </div>
            </form>
          </section>
        )}

        <section className="card">
          <div className="toolbar">
            <div className="toolbar-field">
              <label htmlFor="filter-date">Date</label>
              <input id="filter-date" type="date" value={dateFilter} onChange={(e) => setDateFilter(e.target.value)} />
            </div>
            <div className="toolbar-field">
              <label htmlFor="filter-practitioner">Praticien</label>
              <select id="filter-practitioner" value={practitionerFilter} onChange={(e) => setPractitionerFilter(e.target.value)}>
                <option value="">Tous</option>
                {practitioners.map((practitioner) => (
                  <option key={practitioner.id} value={practitioner.id}>
                    {practitioner.name}
                  </option>
                ))}
              </select>
            </div>
            <div className="toolbar-field">
              <label htmlFor="filter-status">Statut</label>
              <select id="filter-status" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)}>
                <option value="">Tous</option>
                <option value="scheduled">Prévu</option>
                <option value="confirmed">Confirmé</option>
                <option value="completed">Terminé</option>
                <option value="cancelled">Annulé</option>
                <option value="no_show">Absent</option>
              </select>
            </div>
            <button type="button" className="btn" onClick={() => { setDateFilter(''); setStatusFilter(''); setPractitionerFilter(''); }}>
              Réinitialiser
            </button>
          </div>

          {appointments.length === 0 ? (
            <p className="stat-hint">Aucun rendez-vous pour ces filtres.</p>
          ) : (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Horaire</th>
                    <th>Patient</th>
                    <th>Praticien</th>
                    <th>Motif</th>
                    <th>Statut</th>
                    {canManage && <th>Actions</th>}
                  </tr>
                </thead>
                <tbody>
                  {appointments.map((appointment) => (
                    <tr key={appointment.id}>
                      <td>{formatDateTime(appointment.starts_at)}</td>
                      <td>
                        <strong>{appointment.patient?.full_name}</strong>
                        <br />
                        <span className="stat-hint">{appointment.patient?.phone}</span>
                      </td>
                      <td>{appointment.practitioner?.name}</td>
                      <td>{appointment.reason ?? '—'}</td>
                      <td>
                        <span className={`status-pill status-${appointment.status}`}>{appointment.status_label}</span>
                      </td>
                      {canManage && (
                        <td>
                          <div className="row-actions">
                            {appointment.status === 'scheduled' && (
                              <button type="button" className="btn btn-small" onClick={() => void changeStatus(appointment, 'confirmed')}>
                                Confirmer
                              </button>
                            )}
                            {(appointment.status === 'scheduled' || appointment.status === 'confirmed') && (
                              <>
                                <button type="button" className="btn btn-small" onClick={() => void changeStatus(appointment, 'completed')}>
                                  Terminer
                                </button>
                                <button type="button" className="btn btn-small" onClick={() => void changeStatus(appointment, 'no_show')}>
                                  Absent
                                </button>
                                <button type="button" className="btn btn-small btn-danger-ghost" onClick={() => void cancel(appointment)}>
                                  Annuler
                                </button>
                              </>
                            )}
                            {appointment.status === 'no_show' && (
                              <button type="button" className="btn btn-small" onClick={() => void changeStatus(appointment, 'scheduled')}>
                                Reprogrammer
                              </button>
                            )}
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
