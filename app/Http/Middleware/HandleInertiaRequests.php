<?php
namespace App\Http\Middleware;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';
    public function share(Request $request): array
    {
        $user = $request->user();
        $currentId = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
        return [
            ...parent::share($request),
            'auth' => ['user' => $user ? [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'is_super_admin' => (bool) $user->is_super_admin,
                'role' => $user->roleIn($currentId),
                'role_label' => MadrasaRoles::ROLE_LABELS[$user->roleIn($currentId)] ?? '',
                'permissions' => $user->is_super_admin ? MadrasaRoles::PERMISSIONS
                    : $user->getAllPermissions()->pluck('name')->values(),
                'madrasas' => $user->is_super_admin
                    ? \App\Models\Madrasa::get(['id', 'name', 'status'])
                    : $user->madrasas()->get(['madrasas.id', 'name', 'status']),
                'current_madrasa_id' => $currentId,
            ] : null],
            'flash' => ['success' => fn () => $request->session()->get('success')],
        ];
    }
}
