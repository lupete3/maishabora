<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Captures : photo datée des crédits, comptes, caisses et chiffres clés.
 *
 * Migration additive : aucune table existante n'est modifiée. Les lignes copient les valeurs
 * du moment (agent, statut, solde...) sans clé étrangère vers les tables vivantes, pour qu'une
 * modification ou une suppression ultérieure ne change jamais une capture.
 * Les dates utilisent dateTime et non timestamp, qui s'arrête en 2038.
 */
return new class extends Migration
{
    private string $permission = 'capturer-situation';

    private array $roles = ['Admin', 'Comptable', 'SUPER IT'];

    public function up(): void
    {
        Schema::create('captures', function (Blueprint $table) {
            $table->id();
            $table->date('date_situation')->index();
            $table->string('libelle', 150);
            $table->dateTime('prise_a');
            $table->unsignedBigInteger('prise_par')->nullable();
            $table->string('prise_par_nom', 150)->nullable();
            $table->unsignedSmallInteger('version_regles');
            $table->decimal('taux_usd_cdf', 15, 4)->nullable();
            $table->dateTime('taux_date')->nullable();
            $table->unsignedInteger('nb_credits')->default(0);
            $table->unsignedInteger('nb_comptes')->default(0);
            $table->unsignedInteger('nb_caisses')->default(0);
        });

        Schema::create('capture_indicateurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capture_id')->constrained('captures');
            $table->unsignedBigInteger('agent_id')->nullable(); // null = institution
            $table->string('periode', 10); // situation | mois | annee
            $table->string('code', 40);
            $table->string('devise', 3)->nullable(); // null = nombre sans devise
            $table->decimal('valeur', 20, 3);
            $table->index(['capture_id', 'agent_id', 'periode']);
            $table->index(['code', 'devise', 'capture_id']);
        });

        Schema::create('capture_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capture_id')->constrained('captures');
            $table->unsignedBigInteger('credit_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agent_id')->nullable();
            $table->string('devise', 3);
            $table->decimal('montant', 15, 3);
            $table->date('date_octroi')->nullable();
            $table->decimal('capital_restant', 15, 3);
            $table->decimal('interet_restant', 15, 3);
            $table->decimal('penalite_restante', 15, 3);
            $table->date('plus_ancien_impaye')->nullable();
            $table->unsignedInteger('jours_retard')->default(0);
            $table->unsignedInteger('echeances_retard')->default(0);
            $table->unique(['capture_id', 'credit_id']);
        });

        Schema::create('capture_comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capture_id')->constrained('captures');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('agent_id')->nullable();
            $table->string('devise', 3);
            $table->string('type', 30)->nullable();
            $table->decimal('solde', 15, 3);
            $table->string('statut_compte', 30)->nullable();
            $table->string('role_titulaire', 30)->nullable();
            $table->string('categorie_titulaire', 30)->nullable();
            $table->boolean('titulaire_actif')->default(true);
            $table->boolean('titulaire_suspendu')->default(false);
            $table->unique(['capture_id', 'account_id']);
        });

        Schema::create('capture_caisses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capture_id')->constrained('captures');
            $table->string('nature', 10); // centrale | agent
            $table->unsignedBigInteger('caisse_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('nom', 200);
            $table->string('devise', 3);
            $table->decimal('solde', 15, 3);
            $table->decimal('ecart', 15, 3)->default(0);
            $table->unique(['capture_id', 'nature', 'caisse_id']);
        });

        // Montants constatés hors de l'application : argent compté, banques, mobile money
        Schema::create('capture_releves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('capture_id')->constrained('captures');
            $table->string('nature', 20);
            $table->string('libelle', 150);
            $table->string('devise', 3);
            $table->decimal('montant', 15, 3);
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('saisi_par')->nullable();
            $table->string('saisi_par_nom', 150)->nullable();
            $table->dateTime('saisi_a');
            $table->dateTime('annule_a')->nullable();
            $table->string('annule_par_nom', 150)->nullable();
        });

        DB::table('permissions')->insertOrIgnore([
            'name' => $this->permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->where('name', $this->permission)->value('id');
        foreach (DB::table('roles')->whereIn('name', $this->roles)->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['capture_releves', 'capture_caisses', 'capture_comptes', 'capture_credits', 'capture_indicateurs', 'captures'] as $table) {
            Schema::dropIfExists($table);
        }

        $id = DB::table('permissions')->where('name', $this->permission)->value('id');
        if ($id) {
            DB::table('role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
