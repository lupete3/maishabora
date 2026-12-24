<?php

namespace App\Observers;

use App\Models\Transaction;
use App\Services\MemberNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Throwable;

/**
 * Prévient le membre d'un dépôt ou d'un retrait, quel que soit l'écran qui
 * l'a enregistré. S'exécute après la validation en base (commit) : une
 * opération annulée ne notifie personne.
 */
class TransactionObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Transaction $transaction): void
    {
        try {
            app(MemberNotifier::class)->transactionCreated($transaction);
        } catch (Throwable $e) {
            // L'opération est déjà enregistrée : l'agent ne doit pas voir d'erreur
            report($e);
        }
    }
}
