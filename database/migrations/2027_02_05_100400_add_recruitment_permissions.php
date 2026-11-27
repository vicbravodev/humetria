<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Reclutamiento: its seven permissions and the template «Reclutamiento» (recruiter), who runs vacancies, reviews candidates
 * and approves requisitions and offers, but neither the settings nor the privacy of candidates (owner and hr).
 */
return new class extends Migration
{
    private const array PERMISSIONS = [
        'view-recruitment' => ['owner', 'hr', 'viewer', 'recruiter'],
        'manage-vacancies' => ['owner', 'hr', 'recruiter'],
        'review-candidates' => ['owner', 'hr', 'recruiter'],
        'approve-requisitions' => ['owner', 'hr', 'recruiter'],
        'approve-offers' => ['owner', 'hr', 'recruiter'],
        'manage-recruitment-settings' => ['owner', 'hr'],
        'manage-candidate-privacy' => ['owner', 'hr'],
    ];

    public function up(): void
    {
        $now = now();
        DB::table('roles')->insert(['name' => 'recruiter', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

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
        $recruiter = DB::table('roles')->where('name', 'recruiter')->whereNull('tenant_id')->select('id');
        DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->delete();
        DB::table('model_has_roles')->whereIn('role_id', $recruiter)->delete();
        // An open invitation must name a role: those to the template go with it, as the complaints role's did.
        DB::table('tenant_invitations')->whereIn('role_id', $recruiter)->delete();
        DB::table('roles')->where('name', 'recruiter')->whereNull('tenant_id')->delete();
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
