<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class ReceiptController extends Controller
{
    public function show($id)
    {
        $transaction = Transaction::with(['account.user'])->findOrFail($id);
        $member = $transaction->account->user;
        $agent = User::find(Auth::id());

        $data = compact('transaction', 'member', 'agent') + ['exemplaires' => [null], 'qrCodeDataUri' => ''];

        $pdf = Pdf::loadView('receipts.receipt', $data);

        return $pdf->stream("receipt_{$id}.pdf");
    }

    public function generate($id)
    {

        $transaction = Transaction::with(['account.user'])->findOrFail($id);
        $member = $transaction->account->user;
        $agent = User::find(Auth::id());

        $qrContent = "Reçu n°{$transaction->id}\nClient: {$member->name}\nMontant: {$transaction->amount} {$transaction->currency}\nDate: " . now()->format('d/m/Y H:i');

        $qrCodeDataUri = QrCode::size(100)->generate($qrContent);

        // Générer le QR code en base64


        $exemplaires = $this->exemplaires();

        // Ouvert seul dans un onglet sur l'original : la page enchaîne d'elle-même sur le duplicata,
        // en une deuxième impression, pour que l'imprimante coupe entre les deux tickets.
        $suivant = request('exemplaire') === 'original'
            ? route('receipt.generate', ['id' => $id, 'exemplaire' => 'duplicata'])
            : null;

        return view('receipts.receipt', compact('transaction', 'agent', 'member', 'qrCodeDataUri', 'exemplaires', 'suivant'));

    }

    public function generatePos($id)
    {

        $transaction = Transaction::with(['account.user'])->findOrFail($id);
        $member = $transaction->account->user;
        $agent = User::find(Auth::id());

        $qrContent = "Reçu n°{$transaction->id}\nClient: {$member->name}\nMontant: {$transaction->amount} {$transaction->currency}\nDate: " . now()->format('d/m/Y H:i');

        $qrCodeDataUri = QrCode::size(100)->generate($qrContent);

        // Générer le QR code en base64


        // return view('receipts.receipt', compact('transaction','agent', 'member', 'qrCodeDataUri'));

        $exemplaires = $this->exemplaires();
        $data = compact('transaction', 'agent', 'member', 'qrCodeDataUri', 'exemplaires');

        $pdf = Pdf::loadView('receipts.receipt_pos', $data);

        return $pdf->stream("receipt_{$id}.pdf");

    }

    public const ORIGINAL = 'ORIGINAL - Exemplaire agence';
    public const DUPLICATA = 'DUPLICATA - Exemplaire client';

    /**
     * Exemplaires du ticket demandé :
     * - « ?exemplaire=original » ou « ?exemplaire=duplicata » : un seul ticket, avec sa mention.
     *   L'application imprime ainsi l'original puis le duplicata en deux impressions séparées
     *   (l'imprimante coupe à la fin de chacune) ;
     * - « ?exemplaires=1 » : un seul ticket, sans mention (réimpression, comme avant) ;
     * - sans paramètre : les deux tickets dans une seule impression (ancien fonctionnement).
     */
    private function exemplaires(): array
    {
        if ((int) request('exemplaires') === 1) {
            return [null];
        }

        return match (request('exemplaire')) {
            'original' => [self::ORIGINAL],
            'duplicata' => [self::DUPLICATA],
            default => [self::ORIGINAL, self::DUPLICATA],
        };
    }
}
