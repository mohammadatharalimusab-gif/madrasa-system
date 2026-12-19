<?php
namespace App\Http\Controllers;
use App\Models\AttendanceMark;
use App\Models\Exam;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\LedgerEntry;
use App\Models\Madrasa;
use App\Models\Student;
use Illuminate\Http\Request;

/** Browser-print / PDF-ready reports (print dialog -> Save as PDF). Bengali. */
class PrintController extends Controller
{
    private function currentMadrasa(): Madrasa
    {
        $id = app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
        abort_unless($id, 403, 'আগে একটি মাদ্রাসা বেছে নিন।');
        return Madrasa::findOrFail($id);
    }
    private function can(Request $r, string $perm): bool
    {
        return $r->user()->is_super_admin || $r->user()->can($perm);
    }
    private function isGuardianOf(Request $r, ?Student $s): bool
    {
        return $s && $r->user()->can('guardian.view-own') && $s->guardian_user_id === $r->user()->id;
    }
    public static function bn($n): string
    {
        return strtr((string) $n, ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);
    }
    public static function taka(int $paisa): string
    {
        return '৳' . self::bn(number_format($paisa / 100, $paisa % 100 ? 2 : 0));
    }
    public static function dept(string $d): string
    {
        return ['hifz'=>'হিফজ','kitab'=>'কিতাব','alia'=>'আলিয়া','nurani'=>'নূরানি'][$d] ?? $d;
    }
    public static function fund(string $f): string
    {
        return ['general'=>'সাধারণ','zakat'=>'যাকাত','lillah'=>'লিল্লাহ'][$f] ?? $f;
    }

    /** Fee receipt: money staff, or guardian for own child only. */
    public function receipt(Request $request, FeePayment $payment)
    {
        $m = $this->currentMadrasa();
        abort_unless($payment->madrasa_id === $m->id, 404);
        $student = Student::withoutGlobalScope('madrasa')->find($payment->student_id);
        abort_unless($this->can($request, 'money.view') || $this->isGuardianOf($request, $student), 403);
        $invoice = FeeInvoice::withoutGlobalScope('madrasa')->find($payment->fee_invoice_id);
        return view('print.receipt', [
            'madrasa' => $m, 'payment' => $payment, 'student' => $student, 'invoice' => $invoice,
            'due' => $invoice?->dueAmount() ?? 0, 'paidTotal' => $invoice?->paidAmount() ?? 0,
        ]);
    }

    /** Monthly accounts: money staff only. */
    public function accounts(Request $request)
    {
        abort_unless($this->can($request, 'money.view'), 403);
        $m = $this->currentMadrasa();
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        abort_if($month > now()->format('Y-m'), 422, 'ভবিষ্যতের মাসের রিপোর্ট হবে না।');
        $from = $month . '-01'; $to = date('Y-m-t', strtotime($from));
        $funds = [];
        foreach (LedgerEntry::FUNDS as $fund) {
            $q = LedgerEntry::where('fund', $fund)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to);
            $funds[$fund] = [
                'income' => (int) (clone $q)->where('type', 'income')->sum('amount'),
                'expense' => (int) (clone $q)->where('type', 'expense')->sum('amount'),
                'opening' => LedgerEntry::fundBalance($fund, date('Y-m-d', strtotime($from . ' -1 day'))),
                'closing' => LedgerEntry::fundBalance($fund, $to),
            ];
        }
        $invoices = FeeInvoice::withSum('payments', 'amount')->where('month', $month)->get();
        return view('print.accounts', [
            'madrasa' => $m, 'month' => $month, 'funds' => $funds,
            'entries' => LedgerEntry::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
                ->orderBy('date')->orderBy('id')->get(),
            'invoiceTotal' => (int) $invoices->sum('amount'),
            'discountTotal' => (int) $invoices->sum('discount_amount'),
            'collected' => (int) $invoices->sum(fn ($i) => $i->paidAmount()),
            'dueTotal' => (int) $invoices->sum(fn ($i) => $i->dueAmount()),
            'defaulters' => $invoices->filter(fn ($i) => $i->dueAmount() > 0)
                ->sortByDesc(fn ($i) => $i->dueAmount())->values(),
        ]);
    }

    /** Monthly attendance: staff class report, or guardian own child (student_id). */
    public function attendance(Request $request)
    {
        $m = $this->currentMadrasa();
        $data = $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department' => 'nullable|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:80',
            'student_id' => 'nullable|integer',
        ]);
        $month = $data['month'] ?? now()->format('Y-m');
        abort_if($month > now()->format('Y-m'), 422, 'ভবিষ্যতের মাসের রিপোর্ট হবে না।');
        if (!empty($data['student_id'])) {
            $student = Student::withoutGlobalScope('madrasa')
                ->where('madrasa_id', $m->id)->find($data['student_id']);
            abort_unless($student, 404);
            abort_unless($this->can($request, 'attendance.view') || $this->isGuardianOf($request, $student), 403);
            $students = collect([$student]);
        } else {
            abort_unless($this->can($request, 'attendance.view'), 403);
            $students = Student::where('status', 'active')
                ->when($data['department'] ?? null, fn ($q, $v) => $q->where('department', $v))
                ->when($data['class_name'] ?? null, fn ($q, $v) => $q->where('class_name', $v))
                ->orderBy('class_name')->orderBy('name')->get();
        }
        $from = $month . '-01'; $to = date('Y-m-t', strtotime($from));
        $marks = AttendanceMark::whereBetween('date', [$from, $to])
            ->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id');
        $rows = $students->map(function ($s) use ($marks) {
            $mine = $marks[$s->id] ?? collect();
            $c = fn ($st) => $mine->where('status', $st)->count();
            $total = $mine->count();
            return ['student' => $s, 'present' => $c('present'), 'absent' => $c('absent'),
                'late' => $c('late'), 'leave' => $c('leave'), 'total' => $total,
                'percent' => $total ? round(($c('present') + $c('late')) / $total * 100, 1) : null];
        });
        return view('print.attendance', [
            'madrasa' => $m, 'month' => $month, 'rows' => $rows,
            'filters' => ['department' => $data['department'] ?? null, 'class_name' => $data['class_name'] ?? null],
        ]);
    }

    /** Report card: exams staff any time; guardian own child + published only. */
    public function reportCard(Request $request, Exam $exam, Student $student)
    {
        $m = $this->currentMadrasa();
        abort_unless($exam->madrasa_id === $m->id && $student->madrasa_id === $m->id, 404);
        if (!$this->can($request, 'exams.view')) {
            abort_unless($this->isGuardianOf($request, $student) && $exam->is_published, 404);
        }
        $card = collect($exam->reportCards())->firstWhere('student_id', $student->id);
        abort_unless($card, 404, 'এই ছাত্র এই পরীক্ষায় নেই।');
        return view('print.report-card', [
            'madrasa' => $m, 'exam' => $exam, 'student' => $student, 'card' => $card,
        ]);
    }
}
