{{-- Contenu d'un ticket POS (PDF). $mention : « ORIGINAL… », « DUPLICATA… » ou null (un seul exemplaire). --}}
@if ($mention)
  <div class="mention">{{ $mention }}</div>
@endif

  <!-- Logo & En-tête -->
  @php
      $logoPath = public_path('assets/img/logo.jpg');
      $logoData = file_exists($logoPath) ? base64_encode(file_get_contents($logoPath)) : '';
  @endphp
  @if($logoData)
      <div class="center">
          <img src="data:image/png;base64,{{ $logoData }}" width="80px" alt="logo" />
      </div>
  @endif
  <div class="center bold">{{ strtoupper($company?->name ?? config('app.name')) }}</div>
  <div class="center" style="font-size: 25px; line-height: 1.5;">
    N° ID : {{ $company?->rccm ?? env('APP_RCCM', '000-000-000') }}<br>
    Adresse : {{ $company?->address ?? env('APP_ADRESS', 'Adresse non définie') }}<br>
    Tél : {{ $company?->phone ?? env('APP_PHONE', '+243 000 000 000') }}
  </div>

  <div class="line"></div>

  <!-- Titre -->
  <div class="center bold" style="font-size: 40px; margin: 6px 0;">REÇU DE TRANSACTION</div>
  <div class="center" style="margin-bottom: 10px;">{{ now()->format('d/m/Y H:i') }}</div>

  <div class="line"></div>

  <!-- Client -->
  <div class="info-item"><strong>Client:</strong> {{ $member->name }} {{ $member->postnom }} {{ $member->prenom }}</div>
  <div class="info-item"><strong>Tél:</strong> {{ $member->telephone }}</div>
  <div class="info-item"><strong>Code:</strong> {{ $member->code }}</div>

  <div class="line"></div>

  <!-- Transaction (Erreurs HTML fermées correctement) -->
  <div class="row">
    <div>Type: <strong>{{ ucfirst($transaction->type) }}</strong></div>
  </div>
  <div class="row">
    <div>Montant: <strong>
      @if($transaction->type == 'retrait') - @endif
      {{ number_format($transaction->amount, 2, ',', ' ') }} {{ $transaction->currency }}
    </strong></div>
  </div>
  <div class="row">
    <div>Date: <strong>{{ $transaction->created_at->format('d/m/Y H:i') }}</strong></div>
  </div>
  <div class="row">
    <div>Réf: <strong>#{{ $transaction->id }}</strong></div>
  </div>
  <div class="row">
    <div>Agent: <strong>{{ $agent->name }}</strong></div>
  </div>

  <div class="line"></div>
  <div class="center bold" style="margin: 15px 0;">Merci pour votre confiance</div>
  <!-- Pied de page -->
  <!-- Signatures Client et Agent alignées côte à côte via Tableau HTML -->
  <table class="signatures-table">
    <tr>
      <td style="text-align: left; width: 50%;">
        Sig. Client:<br>
        <strong>{{ $member->name }} {{ $member->postnom }}</strong>
      </td>
      <td style="text-align: right; width: 50%;">
        Sig. Agent:<br>
        <strong>{{ $agent->name }}</strong>
      </td>
    </tr>
  </table>
