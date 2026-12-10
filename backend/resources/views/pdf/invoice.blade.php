<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 13px; margin: 24px; }
  .header { border-bottom: 3px solid #0f766e; padding-bottom: 12px; margin-bottom: 20px; }
  .clinic { font-size: 22px; font-weight: bold; color: #0f766e; }
  .muted { color: #64748b; }
  .title { font-size: 26px; font-weight: bold; margin: 18px 0 4px; }
  .paid-stamp { display: inline-block; border: 3px solid #16a34a; color: #16a34a; font-weight: bold;
    padding: 6px 14px; border-radius: 8px; transform: rotate(-6deg); float: right; margin-top: 10px; }
  table { width: 100%; border-collapse: collapse; margin: 16px 0; }
  th { background: #f0fdfa; text-align: left; padding: 8px; border-bottom: 2px solid #0f766e; }
  td { padding: 8px; border-bottom: 1px solid #e2e8f0; }
  .num { text-align: right; }
  .total-row td { font-weight: bold; border-top: 2px solid #0f766e; border-bottom: none; }
  .summary { width: 320px; float: right; margin-top: 8px; }
  .summary td { border: none; padding: 4px 8px; }
  .footer { clear: both; margin-top: 48px; color: #94a3b8; font-size: 11px; text-align: center; }
</style>
</head>
<body>
  <div class="header">
    <div class="clinic">{{ $organization?->name ?? 'CareHub' }}</div>
    <div class="muted">
      {{ $organization?->city ?? '' }}
      @if($organization?->phone) — Tél : {{ $organization->phone }} @endif
      @if($organization?->email) — {{ $organization->email }} @endif
    </div>
  </div>

  @if($invoice->status === 'paid')
    <div class="paid-stamp">PAYÉE</div>
  @endif
  <div class="title">Facture {{ $invoice->number }}</div>
  <div class="muted">
    Émise le {{ $invoice->issued_at?->format('d/m/Y') }}
    @if($invoice->due_date) — Échéance : {{ $invoice->due_date->format('d/m/Y') }} @endif
  </div>

  <p>
    <strong>Patient :</strong> {{ $invoice->patient?->fullName() }}<br>
    @if($invoice->patient?->phone)<span class="muted">Téléphone : {{ $invoice->patient->phone }}</span>@endif
  </p>

  <table>
    <thead>
      <tr><th>Description</th><th class="num">Qté</th><th class="num">Prix unitaire (FCFA)</th><th class="num">Total (FCFA)</th></tr>
    </thead>
    <tbody>
      @foreach($invoice->items as $item)
        <tr>
          <td>{{ $item->description }}</td>
          <td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ' '), '0'), '.') }}</td>
          <td class="num">{{ number_format((int) $item->unit_amount_xof, 0, ',', ' ') }}</td>
          <td class="num">{{ number_format($item->lineTotalXof(), 0, ',', ' ') }}</td>
        </tr>
      @endforeach
      <tr class="total-row">
        <td colspan="3">Total de la facture</td>
        <td class="num">{{ number_format((int) $invoice->total_amount_xof, 0, ',', ' ') }} FCFA</td>
      </tr>
    </tbody>
  </table>

  <table class="summary">
    <tr><td>Montant payé</td><td class="num">{{ number_format($invoice->amountPaidXof(), 0, ',', ' ') }} FCFA</td></tr>
    <tr><td><strong>Reste à payer</strong></td><td class="num"><strong>{{ number_format($invoice->remainingXof(), 0, ',', ' ') }} FCFA</strong></td></tr>
  </table>

  @if($invoice->payments->where('status', 'successful')->count() > 0)
    <h3 style="clear: both;">Paiements reçus</h3>
    <table>
      <thead><tr><th>Date</th><th>Montant (FCFA)</th><th>Prestataire</th><th>Référence</th></tr></thead>
      <tbody>
        @foreach($invoice->payments->where('status', 'successful') as $payment)
          <tr>
            <td>{{ $payment->paid_at?->format('d/m/Y H:i') }}</td>
            <td>{{ number_format((int) $payment->amount_xof, 0, ',', ' ') }}</td>
            <td>{{ $payment->provider }}</td>
            <td>{{ $payment->provider_transaction_id }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  @if($invoice->notes)
    <p class="muted">Notes : {{ $invoice->notes }}</p>
  @endif

  <div class="footer">Document généré électroniquement par CareHub — {{ $invoice->number }}</div>
</body>
</html>
