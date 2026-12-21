<?php
namespace App\Services;
use App\Models\Madrasa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class MadrasaRoles
{
    public const PERMISSIONS = [
        'students.view', 'students.manage', 'attendance.view', 'attendance.manage',
        'money.view', 'money.manage', 'progress.view', 'progress.manage',
        'exams.view', 'exams.manage', 'staff.manage', 'notices.manage', 'guardian.view-own',
        // ভর্তি: view = principal/office/treasurer, manage = enter application
        // (principal/office), approve = both approvals + দাখিলা (principal only).
        // Recording the fee reuses money.manage (treasurer/principal).
        'admissions.view', 'admissions.manage', 'admissions.approve',
    ];
    public const ROLE_PERMISSIONS = [
        'madrasa_admin' => self::PERMISSIONS,
        'treasurer' => ['money.view', 'money.manage', 'admissions.view'],
        'teacher' => ['students.view', 'attendance.view', 'attendance.manage', 'progress.view', 'progress.manage', 'exams.view', 'exams.manage'],
        'office' => ['students.view', 'students.manage', 'notices.manage', 'admissions.view', 'admissions.manage'],
        'guardian' => ['guardian.view-own'],
    ];
    public const ROLE_LABELS = [
        'super_admin' => 'সুপার অ্যাডমিন', 'madrasa_admin' => 'মাদ্রাসা প্রধান',
        'treasurer' => 'কোষাধ্যক্ষ', 'teacher' => 'শিক্ষক', 'office' => 'অফিস স্টাফ', 'guardian' => 'গার্জিয়ান',
    ];

    public static function ensurePermissions(): void
    {
        foreach (self::PERMISSIONS as $p) Permission::findOrCreate($p);
    }
    /** Create roles for a madrasa (team) and attach user with role. */
    public static function attach(Madrasa $madrasa, User $user, string $role): void
    {
        self::ensurePermissions();
        setPermissionsTeamId($madrasa->id);
        foreach (self::ROLE_PERMISSIONS as $r => $perms) {
            Role::findOrCreate($r)->syncPermissions($perms);
        }
        $madrasa->users()->syncWithoutDetaching([$user->id => ['role' => $role]]);
        // Replace (not add to) the role in THIS madrasa: a demoted treasurer
        // must lose money permissions here, other madrasas stay untouched.
        // (syncRoles would detach roles in every madrasa, so scope by team.)
        foreach (['model_has_roles', 'model_has_permissions'] as $table) {
            DB::table($table)->where('madrasa_id', $madrasa->id)
                ->where('model_type', User::class)->where('model_id', $user->id)->delete();
        }
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public static function audit(?int $madrasaId, ?int $userId, string $action, array $meta = []): void
    {
        DB::table('audit_logs')->insert([
            'madrasa_id' => $madrasaId, 'user_id' => $userId, 'action' => $action,
            'meta' => json_encode($meta), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
