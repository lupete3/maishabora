<?php

namespace App\Services;

use App\Http\Middleware\EnsureActiveClient;
use App\Models\MemberNotification;
use App\Models\Repayment;
use App\Models\Transaction;
use App\Models\User;
use App\Support\CreditSituation;
use App\Support\TransactionType;

/**
 * Crée les notifications des membres. L'envoi au téléphone est fait ensuite
 * par la commande mobile:send-push : une panne de Firebase ne peut donc
 * jamais gêner une opération de caisse.
 *
 * Le texte s'affiche sur l'écran verrouillé : il donne le montant de
 * l'opération, JAMAIS le solde du compte.
 */
class MemberNotifier
{
    /** type d'opération normalisé => [type de notification, titre, texte avant le montant, texte après] */
    private const TRANSACTIONS = [
        'depot' => ['deposit', 'Dépôt reçu', 'Un dépôt de', 'a été enregistré'],
        'mise_quotidienne' => ['deposit', 'Mise reçue', 'Une mise de', 'a été enregistrée'],
        // Montant versé sur le compte, retenue déjà déduite. Type « deposit » :
        // l'application déjà installée sait l'afficher.
        'paie_entrant' => ['deposit', 'Salaire reçu', 'Votre salaire net de', 'a été versé'],
        'retrait' => ['withdrawal', 'Retrait effectué', 'Un retrait de', 'a été effectué'],
        'retrait_carte_adhesion' => ['withdrawal', 'Retrait sur carnet', 'Un retrait sur carnet de', 'a été effectué'],
    ];

    public function transactionCreated(Transaction $transaction): ?MemberNotification
    {
        $message = self::TRANSACTIONS[TransactionType::normalize((string) $transaction->type)] ?? null;

        // Sans account_id, c'est l'écriture de caisse de l'agent
        if (! $message || ! $transaction->account_id) {
            return null;
        }

        $member = $transaction->account?->user;
        if (! $member) {
            return null;
        }

        [$type, $title, $intro, $verb] = $message;

        return $this->create(
            $member,
            $type,
            $title,
            $intro . ' ' . self::amount($transaction->amount, $transaction->currency)
                . " {$verb} sur votre compte le " . $transaction->created_at->format('d/m/Y à H:i') . '.',
            ['transaction_id' => $transaction->id],
            "transaction:{$transaction->id}",
        );
    }

    /**
     * Rappel d'échéance, au plus un par étape (3 jours avant, puis la veille).
     */
    public function repaymentDue(Repayment $repayment): ?MemberNotification
    {
        $remaining = CreditSituation::remaining($repayment)['total'];
        $days = (int) today()->diffInDays($repayment->due_date, false);
        $member = $repayment->credit?->user;

        if (! $member || $remaining <= 0 || $days < 1 || $days > 3) {
            return null;
        }

        $when = $days === 1 ? 'demain' : "dans {$days} jours";
        $stage = $days === 1 ? 'j1' : 'j3';

        return $this->create(
            $member,
            'repayment_due',
            'Échéance de crédit ' . $when,
            'Votre échéance de ' . self::amount($remaining, $repayment->credit->currency)
                . ' est prévue le ' . $repayment->due_date->format('d/m/Y') . '.',
            ['credit_id' => $repayment->credit_id],
            "repayment:{$repayment->id}:{$repayment->due_date->toDateString()}:{$stage}",
        );
    }

    private function create(User $member, string $type, string $title, string $body, array $data, string $key): ?MemberNotification
    {
        // Seuls les membres qui utilisent l'application sont concernés
        if (! EnsureActiveClient::canUseMobile($member)) {
            return null;
        }

        return MemberNotification::firstOrCreate(['dedupe_key' => $key], [
            'user_id' => $member->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);
    }

    private static function amount(float|string $amount, string $currency): string
    {
        return number_format(abs((float) $amount), 2, ',', ' ') . ' ' . ($currency === 'USD' ? '$' : 'FC');
    }
}
