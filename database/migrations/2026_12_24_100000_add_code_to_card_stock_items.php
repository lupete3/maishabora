<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chaque carnet du stock reçoit un code unique dès sa réception :
 * EP-AAMM-0001 (épargne) ou SP-AAMM-0001 (simple / courant),
 * AAMM = année et mois de réception du lot.
 * Les codes des ventes déjà enregistrées (membership_cards.code) ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_stock_items', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->unique()->after('card_type');
        });

        // Codes déjà utilisés par des ventes (historiques ou liées au stock) : à éviter.
        $taken = array_flip(DB::table('membership_cards')->pluck('code')->filter()->map(fn ($c) => (string) $c)->all());
        $counters = [];

        DB::table('card_stock_items')
            ->join('card_batches', 'card_batches.id', '=', 'card_stock_items.card_batch_id')
            ->orderBy('card_stock_items.id')
            ->select('card_stock_items.id', 'card_stock_items.card_type', 'card_batches.received_at')
            ->chunk(500, function ($items) use (&$taken, &$counters) {
                foreach ($items as $item) {
                    $prefix = ($item->card_type === 'epargne' ? 'EP' : 'SP').'-'.date('ym', strtotime((string) $item->received_at)).'-';
                    do {
                        $counters[$prefix] = ($counters[$prefix] ?? 0) + 1;
                        $code = $prefix.str_pad((string) $counters[$prefix], 4, '0', STR_PAD_LEFT);
                    } while (isset($taken[$code]));
                    $taken[$code] = true;
                    DB::table('card_stock_items')->where('id', $item->id)->update(['code' => $code]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('card_stock_items', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
