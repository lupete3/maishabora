<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Reçu #{{ $transaction->id }}</title>
    <style>
        /* Format du ticket */
        @media print {
            @page {
                margin: 0;
                size: 58mm auto;
            }

            body {
                margin: 0;
                font-family: 'Courier New', monospace;
                font-size: 12px;
            }

            .no-print {
                display: none !important;
            }
        }

        /* Marge gauche : la tête d'impression ne couvre pas le bord du papier (58 mm).
           Cette règle vient après le bloc @media print : c'est elle qui fixe largeur et marges. */
        body {
            width: 47mm;
            margin: 0;
            font-family: monospace, 'Courier New';
            padding: 0 2mm 0 7mm;
            line-height: 1;
        }

        .img-center {
            display: block;
            margin-left: auto;
            margin-right: auto;
        }

        .center {
            text-align: center;
        }

        .bold {
            font-weight: bold;
        }

        .line {
            border-top: 1px dashed #000;
            margin: 4px 0;
        }

        .row {
            display: flex;
            justify-content: space-between;
        }

        .footer {
            font-size: 10px;
            text-align: center;
            margin-top: 10px;
            margin-bottom: 30px;
        }

        .mention {
            text-align: center;
            font-weight: bold;
            font-size: 11px;
            border: 1px solid #000;
            padding: 2px;
            margin-bottom: 4px;
        }

        .coupe {
            text-align: center;
            font-size: 11px;
            margin: 6px 0;
        }

        .saut {
            page-break-after: always;
            break-after: page;
        }
    </style>
</head>

<body>

    @foreach ($exemplaires as $i => $mention)
        @if ($i > 0)
            {{-- Ligne de coupe puis nouvelle page : l'imprimante coupe ou l'agent déchire ici --}}
            <div class="coupe">&#9986; - - - - - - - - - - - - - -</div>
            <div class="saut"></div>
        @endif
        @include('receipts.partials.ticket', ['mention' => $mention])
    @endforeach

    <!-- Script d'impression -->
    <script>
        // Ouvert par l'application (fenêtre d'impression) : c'est elle qui lance l'impression.
        // Ouvert seul dans un onglet : la page s'imprime, puis passe au duplicata s'il y en a un.
        window.onload = function () {
            if (window.opener) {
                return;
            }
            var suivant = @json($suivant ?? null);
            setTimeout(function () {
                window.print();
                if (suivant) {
                    window.location.replace(suivant);
                }
            }, 500);
        };
    </script>

</body>

</html>
