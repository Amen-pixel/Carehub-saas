'use client';

import { useCallback, useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import AppHeader from '@/components/AppHeader';
import {
  api,
  ApiError,
  invoicePdfUrl,
  loadSession,
  type Appointment,
  type Invoice,
  type MeResponse,
  type Patient,
} from '@/lib/api';

interface LineForm {
  description: string;
  quantity: string;
  unit_amount: string;
}

const EMPTY_LINE: LineForm = { description: '', quantity: '1', unit_amount: '' };

function formatXof(amount: number): string {
  return `${amount.toLocaleString('fr-FR')} FCFA`;
}

function invoiceStatusLabel(status: string): string {
  return {
    issued: 'Impayée',
    partially_paid: 'Partiellement payée',
    paid: 'Payée',
    cancelled: 'Annulée',
  }[status] ?? status;
}

export default function BillingPage() {
  const router = useRouter();
  const [session, setSession] = useState<MeResponse | null>(null);
  const [invoices, setInvoices] = useState<Invoice[]>([]);
  const [patients, setPatients] = useState<Patient[]>([]);
  const [appointments, setAppointments] = useState<Appointment[]>([]);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const [patientId, setPatientId] = useState('');
  const [appointmentId, setAppointmentId] = useState('');
  const [dueDate, setDueDate] = useState('');
  const [lines, setLines] = useState<LineForm[]>([{ ...EMPTY_LINE }]);

  const [payingInvoiceId, setPayingInvoiceId] = useState<number | null>(null);
  const [payAmount, setPayAmount] = useState('');
  const [provider, setProvider] = useState('mock');
  const [channel, setChannel] = useState('mtn');
  const [phone, setPhone] = useState('');
  const [simulateOutcome, setSimulateOutcome] = useState('success');

  const canManageInvoices = session
    ? session.permissions.includes('invoices.manage') || session.permissions.includes('*')
    : false;
  const canPay = session
    ? session.permissions.includes('payments.manage') || session.permissions.includes('*')
    : false;

  const totalPreview = lines.reduce((sum, line) => {
    const qty = Number(line.quantity.replace(',', '.')) || 0;
    const unit = Number(line.unit_amount) || 0;
    return sum + Math.round(qty * unit);
  }, 0);

  const loadInvoices = useCallback(async () => {
    const response = await api.invoices();
    setInvoices(response.data);
  }, []);

  useEffect(() => {
    (async () => {
      try {
        const me = await loadSession();
        setSession(me);
        const [patientsResponse, appointmentsResponse] = await Promise.all([
          api.patients(''),
          api.appointments(),
        ]);
        setPatients(patientsResponse.data);
        setAppointments(appointmentsResponse.data);
        await loadInvoices();
      } catch {
        router.replace('/login');
      }
    })();
  }, [loadInvoices, router]);

  const setLine = (index: number, key: keyof LineForm) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setLines((current) => current.map((line, i) => (i === index ? { ...line, [key]: e.target.value } : line)));

  async function onCreateInvoice(event: React.FormEvent) {
    event.preventDefault();
    setError('');
    setNotice('');
    try {
      const created = await api.createInvoice({
        patient_id: Number(patientId),
        appointment_id: appointmentId ? Number(appointmentId) : null,
        due_date: dueDate || null,
        items: lines.map((line) => ({
          description: line.description,
          quantity: Number(line.quantity.replace(',', '.')),
          unit_amount_xof: Number(line.unit_amount),
        })),
      });
      setNotice(`Facture ${created.data.number} créée pour ${formatXof(created.data.total_amount_xof)}.`);
      setLines([{ ...EMPTY_LINE }]);
      setAppointmentId('');
      setDueDate('');
      await loadInvoices();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Création de la facture impossible.');
    }
  }

  function startPayment(invoice: Invoice) {
    setError('');
    setNotice('');
    setPayingInvoiceId(invoice.id);
    setPayAmount(String(invoice.remaining_xof));
    setPhone(invoice.patient?.phone ?? '');
    setProvider('mock');
    setChannel('mtn');
    setSimulateOutcome('success');
  }

  async function onInitiatePayment(event: React.FormEvent) {
    event.preventDefault();
    if (payingInvoiceId === null) return;
    setError('');
    setNotice('');
    try {
      const response = await api.initiatePayment(payingInvoiceId, {
        amount_xof: Number(payAmount),
        provider,
        channel,
        phone_number: phone,
        simulate_outcome: simulateOutcome,
      });
      if (response.data.provider_payment_url) {
        window.open(response.data.provider_payment_url, '_blank', 'noopener');
        setNotice('Page de paiement du prestataire ouverte dans un nouvel onglet. Le statut sera confirmé par webhook.');
      } else if (response.widget) {
        setNotice(`Paiement KKiaPay préparé (référence ${response.widget.reference}). Intégrez le widget KKiaPay ou confirmez via l’API avec vos clés sandbox.`);
      } else if (response.data.status === 'successful') {
        setNotice(`Paiement démo confirmé : facture ${response.invoice_status === 'paid' ? 'payée' : 'partiellement payée'} (reste ${formatXof(response.remaining_xof)}).`);
      } else {
        setNotice(`Paiement démo refusé (simulation) : statut ${response.data.status}.`);
      }
      setPayingInvoiceId(null);
      await loadInvoices();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Initiation du paiement impossible.');
    }
  }

  async function cancelInvoice(invoice: Invoice) {
    if (!window.confirm(`Annuler la facture ${invoice.number} ?`)) return;
    setError('');
    try {
      await api.cancelInvoice(invoice.id);
      await loadInvoices();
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
        <h1>Facturation & paiements</h1>
        <p className="subtitle">
          Factures, encaissements Mobile Money (FedaPay/KKiaPay ou démo simulée) et reçus PDF — montants en
          francs CFA.
        </p>

        {error && (
          <p className="form-error" role="alert">
            {error}
          </p>
        )}
        {notice && <p className="feedback feedback-success" role="status">{notice}</p>}

        {canManageInvoices && (
          <section className="card form-card">
            <h2>Nouvelle facture</h2>
            <form onSubmit={onCreateInvoice}>
              <div className="form-grid">
                <div>
                  <label htmlFor="inv-patient">Patient</label>
                  <select id="inv-patient" value={patientId} onChange={(e) => setPatientId(e.target.value)} required>
                    <option value="">Choisir un patient…</option>
                    {patients.map((patient) => (
                      <option key={patient.id} value={patient.id}>
                        {patient.full_name} — {patient.phone}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label htmlFor="inv-appointment">Rendez-vous lié (optionnel)</label>
                  <select id="inv-appointment" value={appointmentId} onChange={(e) => setAppointmentId(e.target.value)}>
                    <option value="">Aucun</option>
                    {appointments.map((appointment) => (
                      <option key={appointment.id} value={appointment.id}>
                        {new Date(appointment.starts_at).toLocaleString('fr-FR')} — {appointment.patient?.full_name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label htmlFor="inv-due">Échéance (optionnel)</label>
                  <input id="inv-due" type="date" value={dueDate} onChange={(e) => setDueDate(e.target.value)} />
                </div>
              </div>

              <h3 className="lines-title">Lignes de la facture</h3>
              {lines.map((line, index) => (
                <div className="invoice-line" key={index}>
                  <div className="line-desc">
                    <label htmlFor={`line-desc-${index}`}>Description</label>
                    <input
                      id={`line-desc-${index}`}
                      value={line.description}
                      onChange={setLine(index, 'description')}
                      required
                      placeholder="Consultation, analyses…"
                    />
                  </div>
                  <div className="line-qty">
                    <label htmlFor={`line-qty-${index}`}>Qté</label>
                    <input
                      id={`line-qty-${index}`}
                      type="number"
                      min="0.01"
                      step="0.01"
                      value={line.quantity}
                      onChange={setLine(index, 'quantity')}
                      required
                    />
                  </div>
                  <div className="line-unit">
                    <label htmlFor={`line-unit-${index}`}>Prix unitaire (FCFA)</label>
                    <input
                      id={`line-unit-${index}`}
                      type="number"
                      min="0"
                      step="1"
                      value={line.unit_amount}
                      onChange={setLine(index, 'unit_amount')}
                      required
                    />
                  </div>
                  <button
                    type="button"
                    className="btn btn-small btn-danger-ghost line-remove"
                    disabled={lines.length === 1}
                    onClick={() => setLines((current) => current.filter((_, i) => i !== index))}
                    aria-label="Retirer la ligne"
                  >
                    Retirer
                  </button>
                </div>
              ))}
              <div className="form-actions">
                <button
                  type="button"
                  className="btn"
                  onClick={() => setLines((current) => [...current, { ...EMPTY_LINE }])}
                >
                  + Ajouter une ligne
                </button>
                <span className="total-preview">Total : <strong>{formatXof(totalPreview)}</strong></span>
                <button type="submit" className="btn btn-primary-inline">
                  Émettre la facture
                </button>
              </div>
            </form>
          </section>
        )}

        {payingInvoiceId !== null && canPay && (
          <section className="card form-card payment-panel">
            <h2>Encaisser un paiement Mobile Money</h2>
            <form onSubmit={onInitiatePayment}>
              <div className="form-grid">
                <div>
                  <label htmlFor="pay-provider">Prestataire</label>
                  <select id="pay-provider" value={provider} onChange={(e) => setProvider(e.target.value)}>
                    <option value="mock">Démo simulée (aucune clé requise)</option>
                    <option value="fedapay">FedaPay (clés sandbox requises)</option>
                    <option value="kkiapay">KKiaPay (clés sandbox requises)</option>
                  </select>
                </div>
                <div>
                  <label htmlFor="pay-channel">Canal</label>
                  <select id="pay-channel" value={channel} onChange={(e) => setChannel(e.target.value)}>
                    <option value="mtn">MTN MoMo</option>
                    <option value="moov">Moov Money</option>
                    <option value="card">Carte bancaire</option>
                    <option value="cash">Espèces</option>
                  </select>
                </div>
                <div>
                  <label htmlFor="pay-phone">Numéro du payeur</label>
                  <input id="pay-phone" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+229 …" />
                </div>
                <div>
                  <label htmlFor="pay-amount">Montant (FCFA)</label>
                  <input id="pay-amount" type="number" min="1" step="1" value={payAmount} onChange={(e) => setPayAmount(e.target.value)} required />
                </div>
                {provider === 'mock' && (
                  <div>
                    <label htmlFor="pay-outcome">Résultat simulé</label>
                    <select id="pay-outcome" value={simulateOutcome} onChange={(e) => setSimulateOutcome(e.target.value)}>
                      <option value="success">Paiement réussi</option>
                      <option value="failure">Paiement refusé</option>
                    </select>
                  </div>
                )}
              </div>
              <div className="form-actions">
                <button type="submit" className="btn btn-primary-inline">
                  {provider === 'mock' ? 'Simuler le paiement' : 'Initier le paiement'}
                </button>
                <button type="button" className="btn" onClick={() => setPayingInvoiceId(null)}>
                  Fermer
                </button>
              </div>
              {provider !== 'mock' && (
                <p className="stat-hint">
                  Sans clés sandbox configurées côté backend, le prestataire répondra une erreur explicite —
                  la facture ne sera jamais marquée payée sans webhook vérifié.
                </p>
              )}
            </form>
          </section>
        )}

        <section className="card">
          <h2>Factures de {session.organization?.name}</h2>
          {invoices.length === 0 ? (
            <p className="stat-hint">Aucune facture pour le moment.</p>
          ) : (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Facture</th>
                    <th>Patient</th>
                    <th>Total</th>
                    <th>Payé / Reste</th>
                    <th>Statut</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {invoices.map((invoice) => (
                    <tr key={invoice.id}>
                      <td>
                        <strong>{invoice.number}</strong>
                        <br />
                        <span className="stat-hint">{invoice.issued_at}</span>
                      </td>
                      <td>{invoice.patient?.full_name}</td>
                      <td>{formatXof(invoice.total_amount_xof)}</td>
                      <td>
                        {formatXof(invoice.amount_paid_xof)} / <strong>{formatXof(invoice.remaining_xof)}</strong>
                      </td>
                      <td>
                        <span className={`status-pill inv-status-${invoice.status}`}>{invoiceStatusLabel(invoice.status)}</span>
                      </td>
                      <td>
                        <div className="row-actions">
                          <a className="btn btn-small" href={invoicePdfUrl(invoice.id)} target="_blank" rel="noreferrer">
                            Reçu PDF
                          </a>
                          {canPay && invoice.remaining_xof > 0 && invoice.status !== 'cancelled' && (
                            <button type="button" className="btn btn-small btn-primary-inline" onClick={() => startPayment(invoice)}>
                              Encaisser
                            </button>
                          )}
                          {canManageInvoices && invoice.status === 'issued' && invoice.amount_paid_xof === 0 && (
                            <button type="button" className="btn btn-small btn-danger-ghost" onClick={() => void cancelInvoice(invoice)}>
                              Annuler
                            </button>
                          )}
                        </div>
                      </td>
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
