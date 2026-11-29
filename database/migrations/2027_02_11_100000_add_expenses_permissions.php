<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gastos: view-expenses (owner, hr, viewer and accounting), manage-expenses (owner and hr) and approve-expenses-accounting
 * (owner and accounting). The Contabilidad template (accounting) is new and holds only view-expenses and the approval.
 */
return new class extends Migration
{
    private const array PERMISSIONS = [
        'view-expenses' => ['owner', 'hr', 'viewer', 'accounting'],
        'manage-expenses' => ['owner', 'hr'],
        'approve-expenses-accounting' => ['owner', 'accounting'],
    ];

    public function up(): void
    {
        $now = now();

        DB::table('roles')->insert(['name' => 'accounting', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

        foreach (self::PERMISSIONS as $name => $roles) {
            $permission = DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

            foreach (DB::table('roles')->whereIn('name', $roles)->whereNull('tenant_id')->pluck('id') as $role) {
                DB::table('role_has_permissions')->insert(['role_id' => $role, 'permission_id' => $permission]);
            }
        }

        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $template = DB::table('roles')->where('name', 'accounting')->whereNull('tenant_id')->select('id');

        // An open invitation must name a role: one to Contabilidad is cancelled before the template goes.
        DB::table('tenant_invitations')->whereIn('role_id', $template)->whereNull('accepted_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
        DB::table('roles')->where('based_on', 'accounting')->update(['based_on' => null]);
        DB::table('model_has_roles')->whereIn('role_id', $template)->delete();
        DB::table('roles')->where('name', 'accounting')->whereNull('tenant_id')->delete();
        DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->delete();
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
