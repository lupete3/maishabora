<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permissions « mes données » pour les agents (Receptionniste, Recouvreur) :
 *  - voir-mes-objectifs : ses propres objectifs et performances (/objectifs) ;
 *  - voir-mes-carnets-non-renouveles : ses propres clients à relancer (/carnets-non-renouveles).
 * Le serveur impose l'agent connecté : ces permissions ne donnent jamais accès aux données d'un collègue.
 * Migration additive (insertOrIgnore) : aucune donnée existante n'est modifiée.
 */
return new class extends Migration
{
    private array $permissions = ['voir-mes-objectifs', 'voir-mes-carnets-non-renouveles'];

    private array $roles = ['Receptionniste', 'Recouvreur'];

    public function up(): void
    {
        $roleIds = DB::table('roles')->whereIn('name', $this->roles)->pluck('id');

        foreach ($this->permissions as $permission) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $permissionId = DB::table('permissions')->where('name', $permission)->value('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /** Ne supprime que les permissions créées par cette migration. */
    public function down(): void
    {
        foreach (DB::table('permissions')->whereIn('name', $this->permissions)->pluck('id') as $id) {
            DB::table('role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
