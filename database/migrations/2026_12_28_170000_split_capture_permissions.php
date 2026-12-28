<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sépare « capturer-situation » en trois : voir, prendre une capture, saisir l'argent compté.
 * Les rôles et personnes qui avaient tout reçoivent les deux nouvelles permissions : personne ne perd d'accès.
 */
return new class extends Migration
{
    private array $nouvelles = ['voir-captures', 'saisir-argent-compte'];

    public function up(): void
    {
        $source = DB::table('permissions')->where('name', 'capturer-situation')->where('guard_name', 'web')->value('id');

        foreach ($this->nouvelles as $nom) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $nom, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $id = DB::table('permissions')->where('name', $nom)->where('guard_name', 'web')->value('id');

            foreach (['role_has_permissions', 'model_has_permissions'] as $table) {
                foreach (DB::table($table)->where('permission_id', $source)->get() as $ligne) {
                    DB::table($table)->insertOrIgnore(['permission_id' => $id] + (array) $ligne);
                }
            }
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', $this->nouvelles)->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
