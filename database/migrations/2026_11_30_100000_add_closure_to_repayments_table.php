<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clôture d'une échéance sur décision de la gérance (pénalité annulée) :
 *  - colonnes de traçabilité sur repayments (ajout uniquement, aucune donnée modifiée) ;
 *  - permission « cloturer-echeance-credit » pour Admin et SUPER IT (insertOrIgnore).
 */
return new class extends Migration
{
    private string $permission = 'cloturer-echeance-credit';

    private array $roles = ['Admin', 'SUPER IT'];

    public function up(): void
    {
        Schema::table('repayments', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('last_penalty_calculation_date');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->string('closure_reason', 500)->nullable()->after('closed_by');
            $table->decimal('closure_reallocated', 15, 3)->nullable()->after('closure_reason');
            $table->decimal('closure_penalty_cancelled', 15, 3)->nullable()->after('closure_reallocated');
            $table->json('closure_snapshot')->nullable()->after('closure_penalty_cancelled');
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
        Schema::table('repayments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['closed_at', 'closure_reason', 'closure_reallocated', 'closure_penalty_cancelled', 'closure_snapshot']);
        });

        $id = DB::table('permissions')->where('name', $this->permission)->value('id');
        if ($id) {
            DB::table('role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
