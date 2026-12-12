<!DOCTYPE html>
<html lang="fr">

<head>
  <meta charset="UTF-8">
  <title>Reçu #{{ $transaction->id }}</title>
  <style>
    @media print {
      @page {
        margin: 0;
      }

      body {
        margin: 0;
        padding: 0;
        font-family: 'Courier New', monospace;
        font-size: 35px;
      }
    }

    body {
      margin: 0;
      padding: 6px;
      font-family: 'Courier New', monospace;
      font-size: 35px;
      line-height: 1.2;
    }

    .center {
      text-align: center;
    }

    .bold {
      font-weight: bold;
    }

    .line {
      border-top: 4px dashed #000;
      margin: 14px 0;
    }

    .info-item {
      margin: 12px 0;
    }

    .row {
      display: flex;
      justify-content: space-between;
      margin: 6px 0;
    }

    .footer {
      font-size: 25px;
      text-align: center;
      margin-top: 25px;
      margin-bottom: 25px;
    }

    .img-center {
      display: block;
      margin: 0 auto 10px auto;
      max-width: 100px;
    }

    /* Table pour aligner parfaitement les signatures */
    .signatures-table {
      width: 100%;
      margin-top: 22px;
      margin-bottom: 10px;
      border-collapse: collapse;
    }

    .signatures-table td {
      vertical-align: top;
      font-size: 35px;
      line-height: 1.2;
    }

    .mention {
      text-align: center;
      font-weight: bold;
      font-size: 28px;
      border: 3px solid #000;
      padding: 2px;
      margin-bottom: 4px;
    }

    .saut {
      page-break-after: always;
    }
  </style>
</head>

<body>

  @foreach ($exemplaires as $i => $mention)
    @if ($i > 0)
      {{-- Nouvelle page du PDF : un ticket par page, la coupe se fait au changement de page --}}
      <div class="saut"></div>
    @endif
    @include('receipts.partials.ticket_pos', ['mention' => $mention])
  @endforeach

  <!-- Impression auto -->
  <script>
    window.onload = function () {
      window.print();
    };
  </script>

</body>

</html>
