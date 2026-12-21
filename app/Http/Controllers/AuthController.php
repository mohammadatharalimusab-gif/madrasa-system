<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\MadrasaRoles;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function loginForm()
    {
        return Auth::check() ? redirect()->route('dashboard') : Inertia::render('Login');
    }
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string|max:255',
            'remember' => 'nullable|boolean']);
        if (!Auth::attempt(['email' => $data['email'], 'password' => $data['password']], (bool) ($data['remember'] ?? false))) {
            MadrasaRoles::audit(null, null, 'auth.login_failed', ['email' => $data['email'], 'ip' => $request->ip()]);
            return back()->withErrors(['email' => 'ইমেইল বা পাসওয়ার্ড ঠিক নেই।']);
        }
        $request->session()->regenerate();
        MadrasaRoles::audit(null, Auth::id(), 'auth.login', ['ip' => $request->ip()]);
        $user = Auth::user();
        if (!$user->is_super_admin) {
            $m = $user->madrasas()->get()->first(fn ($x) => $x->isActive())
                ?? $user->madrasas()->first();
            if ($m) $request->session()->put('current_madrasa_id', $m->id);
        }
        return redirect()->route('dashboard');
    }
    public function logout(Request $request)
    {
        MadrasaRoles::audit(null, $request->user()?->id, 'auth.logout', ['ip' => $request->ip()]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
    public function switchMadrasa(Request $request)
    {
        $data = $request->validate(['madrasa_id' => 'required|integer']);
        $user = $request->user();
        if ($user->is_super_admin) {
            abort_unless(\App\Models\Madrasa::whereKey($data['madrasa_id'])->exists(), 404);
        } elseif (!$user->madrasas()->where('madrasas.id', $data['madrasa_id'])->exists()) {
            abort(403);
        }
        $request->session()->put('current_madrasa_id', (int) $data['madrasa_id']);
        return back();
    }
}
