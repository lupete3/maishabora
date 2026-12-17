<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Carnets non renouvelés - justification des agents</title>
    <style>
        @page { margin: 22px 22px 35px 22px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #222; line-height: 1.3; }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .muted { color: #666; }
        .bold { font-weight: bold; }

        .filtres { margin: 6px 0 10px; padding: 6px 8px; background: #f8f9fa; border: 1px solid #e3e3e3; }
        .filtres span { margin-right: 14px; }

        .agent-titre {
            font-size: 10.5px; font-weight: bold; padding: 5px 8px; margin: 4px 0 6px;
            background: #fff4d6; border-left: 4px solid #ed8d0f;
        }
        .consigne { font-size: 8px; color: #444; margin-bottom: 6px; }

        .table { width: 100%; border-collapse: collapse; }
        .table th, .table td { border: 1px solid #bbb; padding: 4px 4px; vertical-align: top; }
        .table th { background: #f1c206; color: #000; font-size: 7.5px; text-transform: uppercase; }
        .table tbody tr { page-break-inside: avoid; }
        .badge { display: inline-block; padding: 1px 4px; border-radius: 3px; font-size: 7px; font-weight: bold; }
        .b-success { background: #d4edda; color: #155724; }
        .b-warning { background: #fff3cd; color: #856404; }
        .b-danger { background: #f8d7da; color: #721c24; }
        .b-info { background: #d1ecf1; color: #0c5460; }

        .choix { font-size: 8px; line-height: 1.7; }
        .ligne { border-bottom: 1px dotted #888; height: 13px; }

        .signatures { width: 100%; margin-top: 14px; border-collapse: collapse; page-break-inside: avoid; }
        .signatures td { width: 50%; padding: 4px 10px 30px; font-size: 8.5px; }

        .page-break { page-break-after: always; }
        .footer { position: fixed; bottom: -22px; left: 0; right: 0; text-align: center; font-size: 7.5px; color: #777; border-top: 1px solid #eee; padding-top: 3px; }
    </style>
</head>
<body>
    @include('partials.pdf-header', ['reportTitle' => 'Carnets non renouvelés – justification des agents collecteurs'])

    <div class="filtres">
        <span><strong>Retraits :</strong> {{ $periode['label'] }}</span>
        <span><strong>Clients :</strong> {{ \App\Services\CardRenewalService::STATUTS[$filtres['statut']] }}</span>
        <span><strong>Carnet :</strong> {{ \App\Services\CardRenewalService::TYPES[$filtres['type']] }}</span>
        @if ($filtres['devise'])<span><strong>Devise :</strong> {{ $filtres['devise'] }}</span>@endif
        @if ($filtres['retard_min'])<span><strong>Retard min. :</strong> {{ $filtres['retard_min'] }} j</span>@endif
        <span><strong>Total à justifier :</strong> {{ $total }} client(s)</span>
    </div>

    @forelse ($parAgent as $agent => $lignes)
        <div class="agent-titre">Agent collecteur : {{ $agent }} — {{ $lignes->count() }} client(s)</div>
        <div class="consigne">
            Pour chaque client, cochez la situation et précisez dans le commentaire (date du rendez-vous, raison de l'abandon, nouveau numéro…).
            Les clients marqués « À rendre inactif » seront désactivés pour concentrer le suivi sur les clients actifs.
        </div>

        <table class="table">
            <thead>
                <tr>
                    <th style="width: 3%;">N°</th>
                    <th style="width: 17%;">Client</th>
                    <th style="width: 10%;">Téléphone</th>
                    <th style="width: 15%;">Carnet retiré</th>
                    <th style="width: 8%;">Retiré le</th>
                    <th style="width: 5%;">Depuis</th>
                    <th style="width: 15%;">Situation</th>
                    <th style="width: 27%;">Commentaire de l'agent</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lignes as $i => $c)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>
                            <strong>{{ $c->client }}</strong><br>
                            <span class="muted">{{ $c->client_code }} · {{ $c->carnets_termines }} carnet(s) terminé(s)</span>
                            @unless ($c->client_actif)<br><span class="badge b-info">Client inactif</span>@endunless
                            @if ($c->autre_actif)<br><span class="badge b-info">A encore un carnet actif</span>@endif
                        </td>
                        <td>{{ $c->telephone ?: '—' }}</td>
                        <td>
                            {{ $c->code }}<br>
                            <span class="muted">{{ $c->card_type === 'simple' ? 'Simple' : 'Épargne' }} · {{ number_format((float) $c->subscription_amount, 0, ',', ' ') }} {{ $c->currency }}/j<br>versé {{ number_format($c->mises, 0, ',', ' ') }} {{ $c->currency }}</span>
                        </td>
                        <td class="text-center">{{ $c->retire_le->format('d/m/Y') }}</td>
                        <td class="text-center"><span class="badge b-{{ \App\Services\CardRenewalService::niveau($c->jours) }}">{{ $c->jours }} j</span></td>
                        <td class="choix">
                            &#9744; RDV obtenu le ___/___/____<br>
                            &#9744; Va reprendre un carnet<br>
                            &#9744; Injoignable<br>
                            &#9744; À rendre inactif
                        </td>
                        <td>
                            <div class="ligne"></div>
                            <div class="ligne"></div>
                            <div class="ligne"></div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="signatures">
            <tr>
                <td>Nom et signature de l'agent collecteur :<br><br>{{ $agent }}</td>
                <td>Visa du superviseur et date :</td>
            </tr>
        </table>

        @unless ($loop->last)
            <div class="page-break"></div>
        @endunless
    @empty
        <p class="text-center muted" style="margin-top: 20px;">Aucun client à relancer pour ces filtres.</p>
    @endforelse

    <div class="footer">
        Généré le {{ now()->format('d/m/Y H:i') }} par {{ Auth::user()->name ?? 'Système' }} {{ Auth::user()->postnom ?? '' }} – {{ $company->name ?? config('app.name') }}
    </div>
</body>
</html>
