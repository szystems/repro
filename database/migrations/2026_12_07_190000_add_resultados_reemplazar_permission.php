<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permiso individual para volver a subir el informe final de una orden ya entregada.
 * No se entrega al rol repro: el administrador lo marca en la ficha de cada persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'resultados.reemplazar'],
            [
                'display_name' => 'Reemplazar informe final de una orden entregada',
                'module' => 'resultados',
                'description' => 'Volver a cargar el PDF final cuando la orden ya está entregada.',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $permId = DB::table('permissions')->where('name', 'resultados.reemplazar')->value('id');
        $adminId = DB::table('roles')->where('name', 'admin')->value('id');
        if (! $permId || ! $adminId) {
            return;
        }

        DB::table('role_permission')->updateOrInsert(
            ['role_id' => $adminId, 'permission_id' => $permId],
            ['role_id' => $adminId, 'permission_id' => $permId, 'created_at' => $now, 'updated_at' => $now]
        );
    }

    public function down(): void
    {
        $permId = DB::table('permissions')->where('name', 'resultados.reemplazar')->value('id');
        if (! $permId) {
            return;
        }

        DB::table('role_permission')->where('permission_id', $permId)->delete();
        DB::table('permissions')->where('id', $permId)->delete();
    }
};
