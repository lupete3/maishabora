<?php

use App\Services\RemboursementsRecusService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L'argent reçu sur les crédits, à la date où il est reçu (paiements partiels compris),
 * réparti en capital, intérêt et pénalité. Voir docs/regles-de-calcul.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remboursements_recus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_id')->constrained()->cascadeOnDelete();
            // Vide pour l'historique, reconstitué par crédit et par jour
            $table->foreignId('repayment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('recu_le');
            $table->string('devise', 3);
            // Peut être négatif : clôture d'une échéance (la pénalité est reportée) ou correction
            $table->decimal('capital', 15, 3)->default(0);
            $table->decimal('interet', 15, 3)->default(0);
            $table->decimal('penalite', 15, 3)->default(0);
            $table->timestamp('created_at')->nullable();

            $table->index(['devise', 'recu_le']);
            $table->index(['credit_id', 'recu_le']);
        });

        app(RemboursementsRecusService::class)->reconstruire();
    }

    public function down(): void
    {
        Schema::dropIfExists('remboursements_recus');
    }
};
