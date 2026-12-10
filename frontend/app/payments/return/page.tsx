'use client';

import { Suspense, useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';
import AppHeader from '@/components/AppHeader';
import { api, loadSession, type Invoice, type MeResponse } from '@/lib/api';

function formatXof(amount: number): string {
  return `${amount.toLocaleString('fr-FR')} FCFA`;
}

function ReturnContent() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const invoiceId = searchParams.get('invoice');
  const [session, setSession] = useState<MeResponse | null>(null);
  const [invoice, setInvoice] = useState<Invoice | null>(null);
  const [message, setMessage] = useState('');

  async function refreshInvoice() {
    if (!invoiceId) return;
    const response = await api.invoices();
    setInvoice(response.data.find((item) => item.id === Number(invoiceId)) ?? null);
  }

  useEffect(() => {
    (async () => {
      try {
        const me = await loadSession();
        setSession(me);
        await refreshInvoice();
      } catch {
        router.replace('/login');
      }
    })();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [router]);

  if (!session) {
    return <p className="loading">Vérification du paiement…</p>;
  }

  return (
    <>
      <AppHeader organizationName={session.organization?.name ?? null} roleLabel={session.user.role_label} />
      <main className="dashboard">
        <section className="card">
          <h1>Retour du prestataire de paiement</h1>
          <p className="stat-hint">
            Le statut définitif d’un paiement est confirmé par le **webhook signé** du prestataire, jamais
            par les paramètres de cette page. Rechargez le statut si le webhook prend quelques secondes.
          </p>
          {invoice ? (
            <>
              <p>
                Facture <strong>{invoice.number}</strong> — statut : <strong>{invoice.status}</strong>
              </p>
              <p>
                Total : {formatXof(invoice.total_amount_xof)} · Payé : {formatXof(invoice.amount_paid_xof)} ·
                Reste : {formatXof(invoice.remaining_xof)}
              </p>
            </>
          ) : (
            <p>Facture introuvable dans votre organisation.</p>
          )}
          {message && <p role="status">{message}</p>}
          <div className="form-actions">
            <button
              type="button"
              className="btn btn-primary-inline"
              onClick={() => void refreshInvoice().then(() => setMessage('Statut actualisé.'))}
            >
              Actualiser le statut
            </button>
            <Link className="btn" href="/billing">
              Retour à la facturation
            </Link>
            <Link className="btn" href="/dashboard">
              Tableau de bord
            </Link>
          </div>
        </section>
      </main>
    </>
  );
}

export default function PaymentReturnPage() {
  return (
    <Suspense fallback={<p className="loading">Vérification du paiement…</p>}>
      <ReturnContent />
    </Suspense>
  );
}
