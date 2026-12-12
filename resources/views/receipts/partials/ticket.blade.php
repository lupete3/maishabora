{{-- Contenu d'un ticket (58 mm). $mention : « ORIGINAL… », « DUPLICATA… » ou null (un seul exemplaire). --}}
@if ($mention)
    <div class="mention">{{ $mention }}</div>
@endif

    @php
        $logoPath = public_path('assets/img/logo.jpg');
        $logoData = file_exists($logoPath) ? base64_encode(file_get_contents($logoPath)) : '';
    @endphp
    @if($logoData)
        <img src="data:image/png;base64,{{ $logoData }}" width="100px" alt="logo" class="img-center">
    @endif
    <!-- En-tête -->
    <div class="center bold">{{ strtoupper($company?->name ?? config('app.name')) }}</div>
    <div class="center" style="font-size: 10px;">
        N° ID : {{ $company?->rccm ?? env('APP_RCCM', '000-000-000') }}<br>
        Adresse : {{ $company?->address ?? env('APP_ADRESS', 'Adresse non définie') }}<br>
        Tél : {{ $company?->phone ?? env('APP_PHONE', '+243 000 000 000') }}
    </div>
    <div class="line"></div>

    <!-- Titre -->
    <div class="center bold">REÇU DE TRANSACTION</div>
    <div class="center">{{ now()->format('d/m/Y H:i') }}</div>
    <div class="line"></div>

    <!-- Informations client -->
    <div><strong>Client:</strong> {{ $member->name }} {{ $member->postnom }} {{ $member->prenom }}</div>
    <div><strong>Tél:</strong> {{ $member->telephone }}</div>
    <div><strong>Code Client:</strong> {{ $member->code }}</div>
    <div class="line"></div>

    <!-- Détails transaction -->
    <div class="row">
        <div>Type</div>
        <div class="bold">{{ ucfirst($transaction->type) }}</div>
    </div>
    <div class="row">
        <div>Montant</div>
        <div class="bold">
            @if($transaction->type == 'retrait') - @endif
            {{ number_format($transaction->amount, 2, ',', ' ') }} {{ $transaction->currency }}
        </div>
    </div>
    <div class="row">
        <div>Date</div>
        <div>{{ $transaction->created_at->format('d/m/Y H:i') }}</div>
    </div>
    <div class="row">
        <div>Réf.</div>
        <div>#{{ $transaction->id }}</div>
    </div>
    <div class="row">
        <div>Agent</div>
        <div>{{ $agent->name }}</div>
    </div>

    <div class="line"></div>
    <div class="center">Merci pour votre confiance</div>

    <!-- Pied de page -->
    <div class="footer">
        Ce reçu est valable comme preuve de transaction. Aucun remboursement ne sera effectué sans ce document.

        <!-- Ajout du QR Code -->
        <div class="center" style="margin-top: 10px;">
            {!! $qrCodeDataUri !!}
        </div>

        <div class="row">
            <div>Signature Client.</div>
            <div>Signature Agent</div>
        </div>

    </div>
