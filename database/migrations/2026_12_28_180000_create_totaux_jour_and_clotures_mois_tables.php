<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Totaux par jour et clôture des mois. Migration additive : aucune table existante n'est modifiée. */
return new class extends Migration
{
    private array $permissions = [
        'cloturer-periode' => ['Admin', 'Comptable'],
        'rouvrir-periode' => ['Admin'],
    ];

    public function up(): void
    {
        Schema::create('totaux_jour', function (Blueprint $table) {
            $table->date('jour');
            // 0 = institution : une valeur vide ne peut pas entrer dans la clé primaire
            $table->unsignedBigInteger('agent_id')->default(0);
            $table->string('code', 40);
            $table->string('devise', 3)->default('');
            $table->decimal('valeur', 18, 3);
            // Clé primaire sans numéro : les lignes d'une période sont rangées ensemble, donc lues d'un trait
            $table->primary(['agent_id', 'jour', 'code', 'devise']);
            $table->index('jour');
        });

        // Un jour sans opération est aussi un jour calculé
        Schema::create('jours_calcules', function (Blueprint $table) {
            $table->date('jour')->primary();
            $table->unsignedSmallInteger('version_regles');
            $table->dateTime('calcule_a');
        });

        Schema::create('clotures_mois', function (Blueprint $table) {
            $table->id();
            $table->date('mois')->index(); // premier jour du mois
            $table->foreignId('capture_id')->nullable()->constrained('captures');
            $table->unsignedSmallInteger('version_regles');
            $table->longText('chiffres'); // totaux de l'institution au moment de la clôture (JSON)
            $table->string('note', 500)->nullable();
            $table->dateTime('close_a');
            $table->unsignedBigInteger('close_par')->nullable();
            $table->string('close_par_nom', 150)->nullable();
            $table->dateTime('rouverte_a')->nullable();
            $table->string('rouverte_par_nom', 150)->nullable();
            $table->string('motif_reouverture', 500)->nullable();
        });

        foreach ($this->permissions as $nom => $roles) {
            DB::table('permissions')->insertOrIgnore(['name' => $nom, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $id = DB::table('permissions')->where('name', $nom)->where('guard_name', 'web')->value('id');
            foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $role) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $role]);
            }
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['clotures_mois', 'jours_calcules', 'totaux_jour'] as $table) {
            Schema::dropIfExists($table);
        }
        $ids = DB::table('permissions')->whereIn('name', array_keys($this->permissions))->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
