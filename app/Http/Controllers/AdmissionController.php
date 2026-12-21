<?php
namespace App\Http\Controllers;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPayment;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use App\Models\User;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * ভর্তি (admission) inside the app — no public link.
 * আবেদন জমা → প্রাথমিক অনুমোদন (প্রধান, ভর্তি ফি ঠিক হয়) → টাকা পরিশোধ
 * (কোষাধ্যক্ষ/প্রধান) → চূড়ান্ত অনুমোদন (প্রধান দাখিলা দেন) → ছাত্র যোগ।
 */
class AdmissionController extends Controller
{
    private function currentMadrasa(): Madrasa
    {
        $id = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
        abort_unless($id, 403, 'আগে একটি মাদ্রাসা বেছে নিন।');
        return Madrasa::findOrFail($id);
    }
    private function can(Request $r, string $perm): void
    {
        abort_unless($r->user()->is_super_admin || $r->user()->can($perm), 403, 'এই কাজের অনুমতি নেই।');
    }
    private function own(Request $r, AdmissionApplication $application): Madrasa
    {
        $m = $this->currentMadrasa();
        // Route binding runs before tenant middleware: enforce tenant explicitly.
        abort_unless($application->madrasa_id === $m->id, 404);
        return $m;
    }
    private function paisa($taka): int { return (int) round(((float) $taka) * 100); }
    private function amountRule(string $min): array
    {
        return ['required', 'numeric', 'decimal:0,2', "min:$min", 'max:1000000'];
    }
    private function lockMadrasa(Madrasa $m): void { Madrasa::lockForUpdate()->findOrFail($m->id); }
    private function locked(AdmissionApplication $a): AdmissionApplication
    {
        return AdmissionApplication::withoutGlobalScope('madrasa')->lockForUpdate()->findOrFail($a->id);
    }

    /** Fee suggestion: active 'ভর্তি ফি' structure for dept/class, else dept-wide. */
    private function suggestedFee(AdmissionApplication $a): ?int
    {
        $base = FeeStructure::where('department', $a->department)
            ->where('name', 'ভর্তি ফি')->where('is_active', true);
        $exact = (clone $base)->where('class_name', $a->class_name ?? '')->first();
        $any = $exact ?: (clone $base)->orderByRaw("class_name = '' DESC")->first();
        return $any?->amount;
    }
    /** Next দাখিলা suggestion from existing students (keeps A-/B- style prefix). */
    private function suggestedDakhila(Madrasa $m): string
    {
        $max = 0; $prefix = '';
        foreach (Student::withoutGlobalScope('madrasa')->where('madrasa_id', $m->id)
                     ->pluck('admission_no') as $no) {
            if (preg_match('/^(.*?)(\d+)$/', trim((string) $no), $mm)) {
                if ((int) $mm[2] > $max) { $max = (int) $mm[2]; $prefix = $mm[1]; }
            }
        }
        return $prefix . ($max + 1);
    }
    private function serialize(AdmissionApplication $a): array
    {
        return [
            'id' => $a->id, 'name' => $a->name, 'photo_url' => $a->photo_url,
            'date_of_birth' => $a->date_of_birth?->toDateString(),
            'department' => $a->department, 'class_name' => $a->class_name,
            'guardian_name' => $a->guardian_name, 'guardian_phone' => $a->guardian_phone,
            'guardian_email' => $a->guardian_email, 'address' => $a->address,
            'previous_madrasa' => $a->previous_madrasa, 'previous_class' => $a->previous_class,
            'status' => $a->status, 'stage' => $a->stage(),
            'fee_amount' => $a->fee_amount, 'paid' => $a->paidAmount(), 'due' => $a->dueAmount(),
            'ready_for_final' => $a->readyForFinal(),
            'reject_reason' => $a->reject_reason,
            'admission_no' => $a->admission_no, 'roll_no' => $a->roll_no,
            'student_id' => $a->student_id,
            'created_at' => $a->created_at?->toDateString(),
            'primary_approved_at' => $a->primary_approved_at?->toDateString(),
            'final_approved_at' => $a->final_approved_at?->toDateString(),
            'payments' => $a->relationLoaded('payments')
                ? $a->payments->map(fn ($p) => ['id' => $p->id, 'amount' => $p->amount,
                    'method' => $p->method, 'paid_at' => $p->paid_at->toDateString(),
                    'receipt_no' => $p->receipt_no])->values() : [],
        ];
    }

    public function index(Request $request)
    {
        $this->can($request, 'admissions.view');
        $m = $this->currentMadrasa();
        $search = trim((string) $request->query('q', ''));
        $needle = strtr($search, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
        $all = AdmissionApplication::withSum('payments', 'amount')->latest('id')->get();
        $counts = ['submitted' => 0, 'awaiting_payment' => 0, 'paid' => 0, 'final' => 0, 'rejected' => 0];
        foreach ($all as $a) $counts[$a->stage()]++;
        $shown = $needle === '' ? $all : $all->filter(fn ($a) =>
            str_contains(mb_strtolower($a->name), mb_strtolower($needle))
            || str_contains($a->guardian_phone, $needle)
            || str_contains(mb_strtolower($a->guardian_name), mb_strtolower($needle)));
        $u = $request->user();
        return Inertia::render('Admissions', [
            'applications' => $shown->map(fn ($a) => $this->serialize($a))->values(),
            'counts' => $counts, 'q' => $search,
            'canManage' => $u->is_super_admin || $u->can('admissions.manage'),
            'canApprove' => $u->is_super_admin || $u->can('admissions.approve'),
            'canPay' => $u->is_super_admin || $u->can('money.manage'),
        ]);
    }

    public function store(Request $request)
    {
        $this->can($request, 'admissions.manage');
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'department' => 'required|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:80',
            'guardian_name' => 'required|string|max:150',
            'guardian_phone' => 'required|string|max:30',
            'guardian_email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:255',
            'previous_madrasa' => 'nullable|string|max:150',
            'previous_class' => 'nullable|string|max:80',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);
        foreach (['class_name', 'guardian_email', 'address', 'previous_madrasa', 'previous_class', 'date_of_birth'] as $k) {
            if (isset($data[$k]) && trim((string) $data[$k]) === '') $data[$k] = null;
        }
        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('admissions/' . $m->id, 'public');
        }
        $app = AdmissionApplication::create($data + [
            'madrasa_id' => $m->id, 'status' => 'submitted', 'created_by' => $request->user()->id,
        ]);
        MadrasaRoles::audit($m->id, $request->user()->id, 'admission.submitted',
            ['application' => $app->id, 'name' => $app->name]);
        return redirect('/admissions/' . $app->id)->with('success', 'ভর্তির আবেদন জমা হয়েছে।');
    }

    public function show(Request $request, AdmissionApplication $application)
    {
        $this->can($request, 'admissions.view');
        $m = $this->own($request, $application);
        $application->load(['payments' => fn ($q) => $q->latest('id')]);
        $u = $request->user();
        return Inertia::render('AdmissionShow', [
            'application' => $this->serialize($application),
            'suggestedFee' => $this->suggestedFee($application),
            'suggestedDakhila' => $this->suggestedDakhila($m),
            'canManage' => $u->is_super_admin || $u->can('admissions.manage'),
            'canApprove' => $u->is_super_admin || $u->can('admissions.approve'),
            'canPay' => $u->is_super_admin || $u->can('money.manage'),
        ]);
    }

    /** Stage 1: principal's primary approval; admission fee is fixed here. */
    public function primaryApprove(Request $request, AdmissionApplication $application)
    {
        $this->can($request, 'admissions.approve');
        $m = $this->own($request, $application);
        $data = $request->validate(['fee_amount' => $this->amountRule('0')]);
        $fee = $this->paisa($data['fee_amount']);
        DB::transaction(function () use ($application, $m, $fee, $request) {
            $this->lockMadrasa($m);
            $a = $this->locked($application);
            abort_unless($a->status === 'submitted', 422,
                $a->status === 'rejected' ? 'বাতিল আবেদনে অনুমোদন দেওয়া যাবে না।'
                    : 'প্রাথমিক অনুমোদন আগেই দেওয়া হয়েছে।');
            $a->update(['status' => 'primary_approved', 'fee_amount' => $fee,
                'primary_approved_by' => $request->user()->id, 'primary_approved_at' => now()]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'admission.primary_approved',
                ['application' => $a->id, 'fee_amount' => $fee]);
        });
        return back()->with('success', 'প্রাথমিক অনুমোদন দেওয়া হয়েছে। এখন টাকা পরিশোধ করতে হবে।');
    }

    public function reject(Request $request, AdmissionApplication $application)
    {
        $this->can($request, 'admissions.approve');
        $m = $this->own($request, $application);
        $data = $request->validate(['reason' => 'nullable|string|max:255']);
        DB::transaction(function () use ($application, $m, $data, $request) {
            $this->lockMadrasa($m);
            $a = $this->locked($application);
            abort_unless($a->status === 'submitted', 422, 'শুধু নতুন আবেদন বাতিল করা যাবে।');
            $a->update(['status' => 'rejected', 'reject_reason' => $data['reason'] ?? null,
                'rejected_by' => $request->user()->id, 'rejected_at' => now()]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'admission.rejected',
                ['application' => $a->id, 'reason' => $data['reason'] ?? null]);
        });
        return back()->with('success', 'আবেদন বাতিল করা হয়েছে।');
    }

    /** Stage 2: treasurer/principal records the admission fee (partial ok). */
    public function pay(Request $request, AdmissionApplication $application)
    {
        $this->can($request, 'money.manage');
        $m = $this->own($request, $application);
        $data = $request->validate([
            'amount' => $this->amountRule('0.01'),
            'method' => 'required|in:cash,bkash,bank',
            'paid_at' => 'required|date|before_or_equal:today',
            'idempotency_key' => 'required|string|max:100',
        ]);
        $amount = $this->paisa($data['amount']);
        abort_if($amount <= 0, 422, 'টাকার পরিমাণ শূন্যের বেশি হতে হবে।');
        $replay = DB::transaction(function () use ($application, $m, $data, $amount, $request) {
            $this->lockMadrasa($m);
            $existing = AdmissionPayment::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless($existing->admission_application_id === $application->id
                    && $existing->amount === $amount && $existing->method === $data['method']
                    && $existing->paid_at->toDateString() === date('Y-m-d', strtotime($data['paid_at'])),
                    422, 'একই রসিদ-কী দিয়ে ভিন্ন পেমেন্ট করা যাবে না।');
                return $existing->receipt_no;
            }
            $a = $this->locked($application);
            abort_unless($a->status === 'primary_approved', 422,
                'প্রাথমিক অনুমোদনের আগে টাকা নেওয়া যাবে না।');
            abort_if($amount > $a->dueAmount(), 422, 'বকেয়ার চেয়ে বেশি টাকা নেওয়া যাবে না।');
            $payment = AdmissionPayment::create([
                'madrasa_id' => $m->id, 'admission_application_id' => $a->id,
                'amount' => $amount, 'method' => $data['method'], 'paid_at' => $data['paid_at'],
                'receipt_no' => 'R-' . $m->id . '-pending-' . Str::uuid(),
                'idempotency_key' => $data['idempotency_key'],
                'received_by' => $request->user()->id,
            ]);
            $receipt = 'R-' . $m->id . '-' . now()->format('ymd') . '-A' .
                str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
            $payment->update(['receipt_no' => $receipt]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'admission.payment_received',
                ['application' => $a->id, 'amount' => $amount, 'receipt' => $receipt]);
            return null;
        });
        if ($replay) {
            return back()->with('success', 'এই পেমেন্ট আগেই নেওয়া হয়েছে (রসিদ ' . $replay . ')।');
        }
        return back()->with('success', 'ভর্তি ফি নেওয়া হয়েছে।');
    }

    /** Stage 3: principal gives দাখিলা + roll, student is created. */
    public function finalApprove(Request $request, AdmissionApplication $application)
    {
        $this->can($request, 'admissions.approve');
        $m = $this->own($request, $application);
        // Double-tap after success: same student, never a second one.
        if ($application->status === 'final_approved' && $application->student_id) {
            return back()->with('success', 'চূড়ান্ত অনুমোদন আগেই দেওয়া হয়েছে, ছাত্র যোগ আছে।');
        }
        $existingGuardian = $request->input('guardian_email')
            ? User::where('email', $request->input('guardian_email'))->first() : null;
        abort_if($existingGuardian?->is_super_admin, 422, 'সুপার অ্যাডমিনকে গার্জিয়ান করা যাবে না।');
        $data = $request->validate([
            'admission_no' => 'required|string|max:50',
            'roll_no' => 'nullable|string|max:20',
            'guardian_email' => 'required|email|max:150',
            'guardian_password' => $existingGuardian ? 'nullable|string'
                : ['required', 'string', 'min:10', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
        ], ['guardian_password.regex' => 'গার্জিয়ানের পাসওয়ার্ডে অক্ষর ও সংখ্যা দুটোই থাকতে হবে (কমপক্ষে ১০ অক্ষর)।']);
        $data['roll_no'] = isset($data['roll_no']) && trim($data['roll_no']) !== '' ? trim($data['roll_no']) : null;

        DB::transaction(function () use ($application, $m, $data, $request) {
            $this->lockMadrasa($m);
            $a = $this->locked($application);
            if ($a->status === 'final_approved' && $a->student_id) return; // idempotent
            abort_unless($a->status === 'primary_approved', 422,
                'আগে প্রাথমিক অনুমোদন দিতে হবে।');
            abort_unless($a->readyForFinal(), 422,
                'টাকা পরিশোধের আগে চূড়ান্ত অনুমোদন দেওয়া যাবে না।');
            // দাখিলা unique per madrasa, roll unique in department+class.
            $dupDakhila = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $m->id)
                ->where('admission_no', $data['admission_no'])->exists();
            abort_if($dupDakhila, 422, 'এই দাখিলা নম্বরের ছাত্র আগেই আছে, অন্য নম্বর দিন।');
            if ($data['roll_no'] !== null) {
                $dupRoll = Student::withoutGlobalScope('madrasa')->where('madrasa_id', $m->id)
                    ->where('department', $a->department)
                    ->where(fn ($w) => $a->class_name === null
                        ? $w->whereNull('class_name') : $w->where('class_name', $a->class_name))
                    ->where('roll_no', $data['roll_no'])->exists();
                abort_if($dupRoll, 422, 'এই শ্রেণিতে এই রোল নম্বরের ছাত্র আগেই আছে।');
            }
            // Guardian account: create or link, so they can log in.
            $guardian = User::firstOrCreate(['email' => $data['guardian_email']], [
                'name' => $a->guardian_name,
                'password' => Hash::make($data['guardian_password'] ?? Str::random(32)),
                'phone' => $a->guardian_phone,
            ]);
            if ($guardian->phone !== $a->guardian_phone) {
                $guardian->update(['phone' => $a->guardian_phone]);
            }
            $pivotRole = $guardian->madrasas()->where('madrasas.id', $m->id)->first()?->pivot?->role;
            if (!$pivotRole) {
                MadrasaRoles::attach($m, $guardian, 'guardian');
            }
            // Student with photo (copied so later photo edits don't break the application).
            $photoPath = null;
            if ($a->photo_path && Storage::disk('public')->exists($a->photo_path)) {
                $photoPath = 'students/' . $m->id . '/' . basename($a->photo_path);
                Storage::disk('public')->copy($a->photo_path, $photoPath);
            }
            $student = Student::create([
                'madrasa_id' => $m->id, 'guardian_user_id' => $guardian->id,
                'name' => $a->name, 'admission_no' => $data['admission_no'],
                'roll_no' => $data['roll_no'], 'department' => $a->department,
                'class_name' => $a->class_name, 'photo_path' => $photoPath, 'status' => 'active',
            ]);
            // Admission fee becomes a real bill + payments in accounts;
            // any unpaid remainder stays as the student's dues.
            $invoiceId = null;
            if ((int) $a->fee_amount > 0) {
                $invoice = FeeInvoice::create([
                    'madrasa_id' => $m->id, 'student_id' => $student->id,
                    'title' => 'ভর্তি ফি', 'month' => now()->format('Y-m'),
                    'amount' => (int) $a->fee_amount, 'fund' => 'general',
                ]);
                $invoiceId = $invoice->id;
                foreach ($a->payments()->orderBy('id')->get() as $p) {
                    $feePayment = FeePayment::create([
                        'madrasa_id' => $m->id, 'fee_invoice_id' => $invoice->id,
                        'student_id' => $student->id, 'amount' => $p->amount,
                        'method' => $p->method, 'paid_at' => $p->paid_at,
                        'receipt_no' => $p->receipt_no,
                        'idempotency_key' => 'admission-' . $p->idempotency_key,
                        'received_by' => $p->received_by,
                    ]);
                    LedgerEntry::create([
                        'madrasa_id' => $m->id, 'fund' => 'general', 'type' => 'income',
                        'category' => 'ফি আদায়', 'amount' => $p->amount, 'date' => $p->paid_at,
                        'note' => 'ভর্তি ফি · রসিদ ' . $p->receipt_no,
                        'reference_type' => 'fee_payment', 'reference_id' => $feePayment->id,
                        'created_by' => $p->received_by,
                    ]);
                }
            }
            $a->update(['status' => 'final_approved',
                'final_approved_by' => $request->user()->id, 'final_approved_at' => now(),
                'admission_no' => $data['admission_no'], 'roll_no' => $data['roll_no'],
                'student_id' => $student->id, 'guardian_user_id' => $guardian->id,
                'fee_invoice_id' => $invoiceId, 'guardian_email' => $data['guardian_email']]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'admission.final_approved',
                ['application' => $a->id, 'student' => $student->id,
                 'admission_no' => $data['admission_no'], 'fee_amount' => (int) $a->fee_amount,
                 'paid' => $a->paidAmount()]);
        });
        return back()->with('success', 'চূড়ান্ত অনুমোদন হয়েছে, ছাত্র যোগ হয়েছে।');
    }
}
