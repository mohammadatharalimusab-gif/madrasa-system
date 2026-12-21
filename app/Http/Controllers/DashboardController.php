<?php
namespace App\Http\Controllers;
use App\Models\AttendanceMark;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Madrasa;
use App\Models\Notice;
use App\Models\Student;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /** Integer paisa -> taka text, keeping paisa when present (never rounds). */
    private static function taka(int $paisa): string
    {
        $text = '৳' . number_format(intdiv($paisa, 100));
        if ($paisa % 100 !== 0) {
            $text .= '.' . str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
        }
        // Bengali numerals everywhere money is shown.
        return strtr($text, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $currentId = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
        $role = $user->roleIn($currentId);
        $stats = [];
        if ($user->is_super_admin) {
            $stats = [
                'madrasas' => Madrasa::count(),
                'active_madrasas' => Madrasa::where('status', 'active')->count(),
                'students' => Student::withoutGlobalScope('madrasa')->count(),
            ];
        } elseif ($currentId) {
            $stats = [
                'students' => Student::count(),
                'staff' => Madrasa::find($currentId)?->users()->count() ?? 0,
            ];
            if ($role === 'guardian') {
                $stats['children'] = Student::where('guardian_user_id', $user->id)->count();
            }
            if ($user->can('money.view')) {
                // Principal & treasurer see everything: month collection, total dues, defaulters.
                $month = now()->format('Y-m');
                $stats['collected_month'] = self::taka((int)
                    FeePayment::whereDate('paid_at', '>=', $month . '-01')
                        ->whereDate('paid_at', '<=', now()->endOfMonth()->toDateString())->sum('amount'));
                $due = FeeInvoice::dueSummary();
                $stats['due_total'] = self::taka($due['due_total']);
                $stats['defaulters'] = $due['defaulters'];
            }
            if ($user->can('attendance.view')) {
                $stats['present_today'] = AttendanceMark::where('date', now()->toDateString())
                    ->whereIn('status', ['present', 'late'])->count();
                $stats['absent_today'] = AttendanceMark::where('date', now()->toDateString())
                    ->where('status', 'absent')->count();
            }
        }
        $madrasa = $currentId ? Madrasa::find($currentId) : null;
        $notice = Notice::visibleTo($user, $currentId, false)
            ->orderByDesc('is_pinned')->latest('id')->first();
        $child = null;
        if ($role === 'guardian') {
            $c = Student::where('guardian_user_id', $user->id)->first();
            if ($c) {
                $child = [
                    'id' => $c->id, 'name' => $c->name, 'photo_url' => $c->photo_url,
                    'department' => $c->department, 'class_name' => $c->class_name,
                    'admission_no' => $c->admission_no, 'roll_no' => $c->roll_no,
                    'today_status' => AttendanceMark::withoutGlobalScope('madrasa')
                        ->where('student_id', $c->id)->where('date', now()->toDateString())->value('status'),
                    'due' => self::taka((int) FeeInvoice::withoutGlobalScope('madrasa')
                        ->withSum('payments', 'amount')->where('student_id', $c->id)
                        ->get()->sum(fn ($i) => $i->dueAmount())),
                ];
            }
        }
        return Inertia::render('Dashboard', [
            'role' => $role, 'stats' => $stats,
            'madrasaName' => $madrasa?->name,
            'latestNotice' => $notice ? ['title' => $notice->title, 'body' => $notice->body] : null,
            'child' => $child,
        ]);
    }

    // Super admin: madrasas
    public function madrasas()
    {
        abort_unless(request()->user()->is_super_admin, 403);
        return Inertia::render('Madrasas', [
            'madrasas' => Madrasa::withCount(['students', 'users'])->latest()->get(),
        ]);
    }
    public function storeMadrasa(Request $request)
    {
        abort_unless($request->user()->is_super_admin, 403);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30', 'types' => 'array',
            'types.*' => 'in:hifz,kitab,alia,nurani',
        ]);
        $m = Madrasa::create($data + ['slug' => Str::slug($data['name']) . '-' . Str::random(4), 'status' => 'active']);
        MadrasaRoles::audit($m->id, $request->user()->id, 'madrasa.created', ['name' => $m->name]);
        return back()->with('success', 'মাদ্রাসা যোগ হয়েছে।');
    }
    public function toggleMadrasa(Madrasa $madrasa)
    {
        abort_unless(request()->user()->is_super_admin, 403);
        $madrasa->update(['status' => $madrasa->status === 'active' ? 'suspended' : 'active']);
        MadrasaRoles::audit($madrasa->id, request()->user()->id, 'madrasa.status', ['status' => $madrasa->status]);
        return back();
    }
}
