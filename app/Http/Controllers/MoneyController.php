<?php
namespace App\Http\Controllers;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MoneyController extends Controller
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
    /** Taka input -> integer paisa. */
    private function paisa($taka): int { return (int) round(((float) $taka) * 100); }
    /** Money input: at most 2 decimals (paisa) — never silently round sub-paisa. */
    private function amountRule(string $min, string $max): array
    {
        return ['required', 'numeric', 'decimal:0,2', "min:$min", "max:$max"];
    }
    /** Serialize money writes per madrasa (concurrent submits cannot overdraw/duplicate). */
    private function lockMadrasa(Madrasa $m): void
    {
        Madrasa::lockForUpdate()->findOrFail($m->id);
    }

    public function index(Request $request)
    {
        $this->can($request, 'money.view');
        $m = $this->currentMadrasa();
        $validated = $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'search' => 'nullable|string|max:100',
            'year' => 'nullable|integer|min:2000|max:2100',
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $year = (int) ($validated['year'] ?? now()->year);
        $search = trim($validated['search'] ?? '');
        // Let a treasurer type an admission number with Bengali digits too.
        $searchNeedle = strtr($search, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        $invoices = FeeInvoice::with([
                'student:id,name,admission_no,roll_no,class_name,department,guardian_user_id,photo_path',
                'student.guardian:id,name,phone',
            ])->withSum('payments', 'amount')
            ->where('month', $month)
            ->when($searchNeedle !== '', fn ($q) => $q->whereHas('student', fn ($s) => $s
                ->where(fn ($w) => $w
                    ->whereRaw('INSTR(LOWER(name), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereRaw('INSTR(LOWER(admission_no), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereRaw('INSTR(LOWER(roll_no), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereRaw('INSTR(LOWER(class_name), LOWER(?)) > 0', [$searchNeedle])
                    // Guardian name or mobile: treasurer may know either.
                    ->orWhereHas('guardian', fn ($g) => $g
                        ->where(fn ($gw) => $gw
                            ->whereRaw('INSTR(LOWER(name), LOWER(?)) > 0', [$searchNeedle])
                            ->orWhereRaw('INSTR(phone, ?) > 0', [$searchNeedle]))))))
            ->latest('id')->get()
            ->map(fn ($i) => [
                'id' => $i->id, 'title' => $i->title, 'month' => $i->month, 'fund' => $i->fund,
                'student' => $i->student ? [
                    ...$i->student->only(['id', 'name', 'admission_no', 'roll_no', 'class_name', 'department']),
                    'guardian_name' => $i->student->guardian?->name,
                    'guardian_phone' => $i->student->guardian?->phone, 'photo_url' => $i->student->photo_url,
                ] : null,
                'amount' => $i->amount, 'discount_amount' => $i->discount_amount,
                'discount_reason' => $i->discount_reason,
                'paid' => $i->paidAmount(), 'due' => $i->dueAmount(), 'status' => $i->status(),
            ]);

        // 12-month year view per student (জানুয়ারি–ডিসেম্বর boxes).
        $yearInvoices = FeeInvoice::with([
                'student:id,name,admission_no,roll_no,class_name,department,guardian_user_id,photo_path',
                'student.guardian:id,name,phone',
            ])->withSum('payments', 'amount')
            ->where('month', 'like', $year . '-%')
            ->when($searchNeedle !== '', fn ($q) => $q->whereHas('student', fn ($s) => $s
                ->where(fn ($w) => $w
                    ->whereRaw('INSTR(LOWER(name), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereRaw('INSTR(LOWER(admission_no), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereRaw('INSTR(LOWER(roll_no), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereRaw('INSTR(LOWER(class_name), LOWER(?)) > 0', [$searchNeedle])
                    ->orWhereHas('guardian', fn ($g) => $g
                        ->where(fn ($gw) => $gw
                            ->whereRaw('INSTR(LOWER(name), LOWER(?)) > 0', [$searchNeedle])
                            ->orWhereRaw('INSTR(phone, ?) > 0', [$searchNeedle]))))))
            ->orderBy('month')->orderBy('id')->get()
            ->map(fn ($i) => [
                'id' => $i->id, 'title' => $i->title, 'month' => $i->month, 'fund' => $i->fund,
                'student' => $i->student ? [
                    ...$i->student->only(['id', 'name', 'admission_no', 'roll_no', 'class_name', 'department']),
                    'guardian_name' => $i->student->guardian?->name,
                    'guardian_phone' => $i->student->guardian?->phone, 'photo_url' => $i->student->photo_url,
                ] : null,
                'amount' => $i->amount, 'discount_amount' => $i->discount_amount,
                'discount_reason' => $i->discount_reason,
                'paid' => $i->paidAmount(), 'due' => $i->dueAmount(), 'status' => $i->status(),
            ]);

        $funds = [];
        foreach (LedgerEntry::FUNDS as $fund) {
            $q = LedgerEntry::where('fund', $fund)
                ->whereDate('date', '>=', $month . '-01')
                ->whereDate('date', '<=', date('Y-m-t', strtotime($month . '-01')));
            $income = (int) (clone $q)->where('type', 'income')->sum('amount');
            $expense = (int) (clone $q)->where('type', 'expense')->sum('amount');
            $funds[$fund] = ['income' => $income, 'expense' => $expense,
                'net' => $income - $expense, 'balance' => LedgerEntry::fundBalance($fund)];
        }

        // Month totals always describe the whole month, even while the
        // invoice lists below are narrowed by the treasurer's search.
        $monthInvoices = FeeInvoice::where('month', $month);
        $invoiceTotal = (int) (clone $monthInvoices)->sum('amount');
        $discountTotal = (int) (clone $monthInvoices)->sum('discount_amount');
        $collected = (int) FeePayment::whereHas('invoice', fn ($q) => $q->where('month', $month))->sum('amount');
        $defaultersCount = (clone $monthInvoices)
            ->whereRaw('(amount - discount_amount) > COALESCE((SELECT SUM(amount) FROM fee_payments WHERE fee_payments.fee_invoice_id = fee_invoices.id), 0)')
            ->count();
        // “আজ কত উঠলো” — today's fee collection, whatever month is selected.
        $todayPayments = FeePayment::whereDate('paid_at', today());
        $todayCollected = (int) (clone $todayPayments)->sum('amount');
        $todayCount = (clone $todayPayments)->count();

        return Inertia::render('Money', [
            'month' => $month,
            'year' => $year,
            'yearInvoices' => $yearInvoices,
            'search' => $search,
            'structures' => FeeStructure::orderBy('department')->orderBy('class_name')->get(),
            'invoices' => $invoices,
            'students' => Student::where('status', 'active')->orderBy('name')
                ->get(['id', 'name', 'admission_no', 'roll_no', 'department', 'class_name']),
            'payments' => FeePayment::with('student:id,name')
                ->whereDate('paid_at', '>=', $month . '-01')
                ->whereDate('paid_at', '<=', date('Y-m-t', strtotime($month . '-01')))
                ->latest('id')->limit(50)->get()
                ->map(fn ($p) => ['id' => $p->id, 'student' => $p->student?->name, 'amount' => $p->amount,
                    'method' => $p->method, 'paid_at' => $p->paid_at->toDateString(), 'receipt_no' => $p->receipt_no]),
            'recentPayments' => FeePayment::with('student:id,name')
                ->latest('id')->limit(5)->get()
                ->map(fn ($p) => ['id' => $p->id, 'student' => $p->student?->name, 'amount' => $p->amount,
                    'method' => $p->method, 'paid_at' => $p->paid_at->toDateString(), 'receipt_no' => $p->receipt_no]),
            'ledger' => LedgerEntry::whereDate('date', '>=', $month . '-01')
                ->whereDate('date', '<=', date('Y-m-t', strtotime($month . '-01')))
                ->latest('id')->limit(50)->get()
                ->map(fn ($e) => ['id' => $e->id, 'fund' => $e->fund, 'type' => $e->type, 'category' => $e->category,
                    'amount' => $e->amount, 'date' => $e->date->toDateString(), 'note' => $e->note]),
            'report' => [
                'funds' => $funds,
                'invoice_total' => $invoiceTotal,
                'discount_total' => $discountTotal,
                'collected' => $collected,
                'due_total' => max(0, $invoiceTotal - $discountTotal - $collected),
                'defaulters_count' => $defaultersCount,
                'today_collected' => $todayCollected,
                'today_count' => $todayCount,
                // All-time dues (every month), so old bills are never hidden.
                'due_total_all' => FeeInvoice::dueSummary()['due_total'],
            ],
            'defaulters' => $invoices->filter(fn ($i) => $i['due'] > 0)->sortByDesc('due')->values(),
            'paidList' => $invoices->filter(fn ($i) => $i['paid'] > 0)->values(),
            'canManage' => $request->user()->is_super_admin || $request->user()->can('money.manage'),
        ]);
    }

    public function storeStructure(Request $request)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'department' => 'required|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:80',
            'name' => 'required|string|max:100',
            'amount' => $this->amountRule('0.01', '1000000'),
            'fund' => ['required', Rule::in(LedgerEntry::FUNDS)],
        ]);
        DB::transaction(function () use ($m, $data, $request) {
            $this->lockMadrasa($m);
            $structure = FeeStructure::updateOrCreate(
                ['madrasa_id' => $m->id, 'department' => $data['department'],
                 'class_name' => $data['class_name'] ?? '', 'name' => $data['name']],
                ['amount' => $this->paisa($data['amount']), 'fund' => $data['fund'], 'is_active' => true]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'fee_structure.saved',
                $data + ['structure' => $structure->id]);
        });
        return back()->with('success', 'ফি কাঠামো সংরক্ষণ হয়েছে।');
    }

    /** Switch a fee structure off/on (e.g. a typo-named one) so it stops billing. */
    public function toggleStructure(Request $request, FeeStructure $structure)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        abort_unless($structure->madrasa_id === $m->id, 404);
        DB::transaction(function () use ($m, $structure, $request) {
            $this->lockMadrasa($m);
            $structure->update(['is_active' => !$structure->is_active]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'fee_structure.toggled',
                ['structure' => $structure->id, 'name' => $structure->name,
                 'is_active' => $structure->is_active]);
        });
        return back()->with('success', $structure->is_active
            ? 'ফি কাঠামো চালু হয়েছে।' : 'ফি কাঠামো বন্ধ হয়েছে — এই নামে আর বিল হবে না।');
    }

    /** Generate this month's invoices for all active students. Idempotent. */
    public function generate(Request $request)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
        abort_if($month > now()->format('Y-m'), 422, 'ভবিষ্যতের মাসের বিল করা যাবে না।');
        $created = 0;
        DB::transaction(function () use ($m, $month, &$created) {
            $this->lockMadrasa($m);
            // Class-specific structures first: if a department-wide and a
            // class-specific structure share a name, the specific amount wins
            // (one bill per student/month/title either way).
            $structures = FeeStructure::where('is_active', true)
                ->orderByRaw("CASE WHEN class_name = '' THEN 1 ELSE 0 END")->orderBy('id')->get();
            foreach ($structures as $s) {
                $students = Student::where('status', 'active')->where('department', $s->department)
                    ->when($s->class_name !== '', fn ($q) => $q->where('class_name', $s->class_name))->get();
                foreach ($students as $student) {
                    $inv = FeeInvoice::firstOrCreate(
                        ['student_id' => $student->id, 'month' => $month, 'title' => $s->name],
                        ['madrasa_id' => $m->id, 'fee_structure_id' => $s->id,
                         'amount' => $s->amount, 'fund' => $s->fund]);
                    if ($inv->wasRecentlyCreated) $created++;
                }
            }
        });
        MadrasaRoles::audit($m->id, $request->user()->id, 'fee_invoices.generated',
            ['month' => $month, 'created' => $created]);
        return back()->with('success', "বিল তৈরি হয়েছে: {$created}টি নতুন।");
    }

    /** Manual one-off invoice (admission fee etc.) for an active own-madrasa student. */
    public function storeInvoice(Request $request)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'student_id' => 'required|integer',
            'title' => 'required|string|max:100',
            'month' => 'required|date_format:Y-m',
            'amount' => $this->amountRule('0.01', '1000000'),
            'fund' => ['required', Rule::in(LedgerEntry::FUNDS)],
        ]);
        abort_if($data['month'] > now()->format('Y-m'), 422, 'ভবিষ্যতের মাসের বিল করা যাবে না।');
        $student = Student::where('status', 'active')->find($data['student_id']);
        abort_unless($student, 422, 'ছাত্র এই মাদ্রাসার নয় বা সক্রিয় নয়।');
        DB::transaction(function () use ($m, $data, $student, $request) {
            $this->lockMadrasa($m);
            $exists = FeeInvoice::where('student_id', $student->id)
                ->where('month', $data['month'])->where('title', $data['title'])->exists();
            abort_if($exists, 422, 'এই ছাত্রের এই মাসে একই বিল আগেই আছে।');
            $invoice = FeeInvoice::create(['madrasa_id' => $m->id, 'student_id' => $student->id,
                'title' => $data['title'], 'month' => $data['month'],
                'amount' => $this->paisa($data['amount']), 'fund' => $data['fund']]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'fee_invoice.created',
                ['invoice' => $invoice->id, 'student' => $student->id, 'title' => $data['title'],
                 'month' => $data['month'], 'amount' => $invoice->amount, 'fund' => $data['fund']]);
        });
        return back()->with('success', 'বিল যোগ হয়েছে।');
    }

    public function pay(Request $request, FeeInvoice $invoice)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        // Route binding runs before tenant middleware: enforce tenant explicitly.
        abort_unless($invoice->madrasa_id === $m->id, 404);
        $data = $request->validate([
            'amount' => $this->amountRule('0.01', '1000000'),
            'method' => 'required|in:cash,bkash,bank',
            'paid_at' => 'required|date|before_or_equal:today',
            'idempotency_key' => 'required|string|max:100',
        ]);
        $amount = $this->paisa($data['amount']);
        abort_if($amount <= 0, 422, 'টাকার পরিমাণ শূন্যের বেশি হতে হবে।');

        $replayReceipt = DB::transaction(function () use ($invoice, $m, $data, $amount, $request) {
            $this->lockMadrasa($m);
            // Idempotent: same key + same payload = same payment, never double-counted.
            $existing = FeePayment::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless($existing->fee_invoice_id === $invoice->id && $existing->amount === $amount
                    && $existing->method === $data['method']
                    && $existing->paid_at->toDateString() === date('Y-m-d', strtotime($data['paid_at'])),
                    422, 'একই রসিদ-কী দিয়ে ভিন্ন পেমেন্ট করা যাবে না।');
                return $existing->receipt_no;
            }
            // Re-check due inside transaction with row lock (concurrent double-submit).
            $locked = FeeInvoice::withoutGlobalScope('madrasa')->lockForUpdate()->find($invoice->id);
            abort_if($amount > $locked->dueAmount(), 422, 'বকেয়ার চেয়ে বেশি টাকা নেওয়া যাবে না।');
            $payment = FeePayment::create([
                'madrasa_id' => $m->id, 'fee_invoice_id' => $invoice->id, 'student_id' => $invoice->student_id,
                'amount' => $amount, 'method' => $data['method'], 'paid_at' => $data['paid_at'],
                // Temporary unique value; final receipt derives from the payment
                // id below, so it can never collide or be reused.
                'receipt_no' => 'R-' . $m->id . '-pending-' . Str::uuid(),
                'idempotency_key' => $data['idempotency_key'],
                'received_by' => $request->user()->id,
            ]);
            $receipt = 'R-' . $m->id . '-' . now()->format('ymd') . '-' .
                str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
            $payment->update(['receipt_no' => $receipt]);
            LedgerEntry::create([
                'madrasa_id' => $m->id, 'fund' => $invoice->fund, 'type' => 'income',
                'category' => 'ফি আদায়', 'amount' => $amount, 'date' => $data['paid_at'],
                'note' => $invoice->title . ' · রসিদ ' . $receipt,
                'reference_type' => 'fee_payment', 'reference_id' => $payment->id,
                'created_by' => $request->user()->id,
            ]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'fee_payment.received',
                ['invoice' => $invoice->id, 'amount' => $amount, 'receipt' => $receipt]);
            return null;
        });
        if ($replayReceipt) {
            return back()->with('success', 'এই পেমেন্ট আগেই নেওয়া হয়েছে (রসিদ ' . $replayReceipt . ')।');
        }
        return back()->with('success', 'পেমেন্ট নেওয়া হয়েছে।');
    }

    /** Discount / waiver: set total discount on an invoice (cannot exceed unpaid part). */
    public function discount(Request $request, FeeInvoice $invoice)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        abort_unless($invoice->madrasa_id === $m->id, 404);
        $data = $request->validate([
            'discount_amount' => $this->amountRule('0', '1000000'),
            'reason' => 'nullable|string|max:255',
        ]);
        $discount = $this->paisa($data['discount_amount']);
        // A waiver must say why (audit); removing a discount needs no reason.
        abort_if($discount > 0 && empty(trim($data['reason'] ?? '')),
            422, 'ছাড়/মওকুফের কারণ লিখতে হবে।');
        DB::transaction(function () use ($m, $invoice, $discount, $data, $request) {
            $this->lockMadrasa($m);
            $locked = FeeInvoice::withoutGlobalScope('madrasa')->lockForUpdate()->find($invoice->id);
            abort_if($locked->paidAmount() + $discount > $locked->amount,
                422, 'ছাড় বিলের বাকি অংশের চেয়ে বেশি হতে পারে না।');
            $locked->update(['discount_amount' => $discount,
                'discount_reason' => $discount > 0 ? trim($data['reason']) : null]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'fee_invoice.discount',
                ['invoice' => $invoice->id, 'discount' => $discount, 'reason' => $data['reason'] ?? null]);
        });
        return back()->with('success', 'ছাড়/মওকুফ সংরক্ষণ হয়েছে।');
    }

    /** Manual income/expense in a separate fund. Expense cannot exceed that fund's balance. */
    public function storeLedger(Request $request)
    {
        $this->can($request, 'money.manage');
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'fund' => ['required', Rule::in(LedgerEntry::FUNDS)],
            'type' => 'required|in:income,expense',
            'category' => 'required|string|max:100',
            'amount' => $this->amountRule('0.01', '10000000'),
            'date' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
            'idempotency_key' => 'nullable|string|max:100',
        ]);
        $amount = $this->paisa($data['amount']);
        abort_if($amount <= 0, 422, 'টাকার পরিমাণ শূন্যের বেশি হতে হবে।');
        $replay = DB::transaction(function () use ($m, $data, $amount, $request) {
            $this->lockMadrasa($m);
            // Idempotent like fee payments: a double submit/retry writes once.
            if (!empty($data['idempotency_key'])) {
                $existing = LedgerEntry::where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    abort_unless($existing->fund === $data['fund'] && $existing->type === $data['type']
                        && $existing->category === $data['category'] && $existing->amount === $amount
                        && $existing->date->toDateString() === date('Y-m-d', strtotime($data['date']))
                        && ($existing->note ?? null) === ($data['note'] ?? null),
                        422, 'একই কী দিয়ে ভিন্ন হিসাব যোগ করা যাবে না।');
                    return true;
                }
            }
            if ($data['type'] === 'expense') {
                // The fund must have had the money on that date AND still have
                // it now — neither history nor the current balance goes negative.
                abort_if($amount > LedgerEntry::fundBalance($data['fund'], $data['date'])
                    || $amount > LedgerEntry::fundBalance($data['fund']),
                    422, 'এই ফান্ডে এত টাকা নেই — অন্য ফান্ডের টাকা ব্যবহার করা যাবে না।');
            }
            $entry = LedgerEntry::create(['madrasa_id' => $m->id, 'fund' => $data['fund'],
                'type' => $data['type'], 'category' => $data['category'], 'amount' => $amount,
                'date' => $data['date'], 'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'created_by' => $request->user()->id]);
            MadrasaRoles::audit($m->id, $request->user()->id, 'ledger.' . $data['type'],
                ['entry' => $entry->id, 'fund' => $data['fund'], 'amount' => $amount,
                 'category' => $data['category'], 'date' => $data['date']]);
            return false;
        });
        return back()->with('success', $replay
            ? 'এই হিসাব আগেই যোগ হয়েছে।' : 'হিসাব যোগ হয়েছে।');
    }
}
