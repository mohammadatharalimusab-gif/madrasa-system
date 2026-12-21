<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;

/** Resolve current madrasa from session; verify membership (super admin may enter any). */
class ResolveMadrasa
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && !$user->is_super_admin) {
            $id = (int) $request->session()->get('current_madrasa_id', 0);
            $member = $id ? $user->madrasas()->where('madrasas.id', $id)->first() : null;
            if (!$member || !$member->isActive()) {
                // Current madrasa disabled: fall back to another active one
                // the user belongs to instead of locking them out entirely.
                $active = $user->madrasas()->get()->first(fn ($x) => $x->isActive());
                if ($active) {
                    $member = $active;
                    $id = $active->id;
                    $request->session()->put('current_madrasa_id', $id);
                }
            }
            if ($member && !$member->isActive()) {
                abort(403, 'এই মাদ্রাসার অ্যাক্সেস বন্ধ আছে।');
            }
            if ($id) {
                app()->instance('current_madrasa_id', (int) $id);
                setPermissionsTeamId((int) $id);
            }
        } elseif ($user?->is_super_admin) {
            $id = (int) $request->session()->get('current_madrasa_id', 0);
            if ($id) {
                app()->instance('current_madrasa_id', $id);
                setPermissionsTeamId($id);
            }
        }
        return $next($request);
    }
}
