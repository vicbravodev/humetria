<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Ingreso: its three permissions. Whoever sees recruitment sees the onboardings; reviewing the documents a person hands in
 * (sensitive: they are their identity papers) and adjusting the catalog are owner's and hr's.
 */
return new class extends Migration
{
    private const array PERMISSIONS = [
        'view-onboarding' => ['owner', 'hr', 'viewer', 'recruiter'],
        'review-onboarding-documents' => ['owner', 'hr'],
        'manage-onboarding-settings' => ['owner', 'hr'],
    ];

    public function up(): void
    {
        $now = now();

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
        DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->delete();
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
