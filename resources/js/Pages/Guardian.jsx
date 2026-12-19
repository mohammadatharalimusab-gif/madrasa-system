import Layout from '../Layouts/Layout';
import { Link, router } from '@inertiajs/react';
import { taka } from './Money';
import { ProgressList, ProgressSummary } from './Progress';
import { ResultCards } from './Exams';
const FEE_STATUS = { paid: 'পরিশোধিত', partial: 'আংশিক', unpaid: 'বকেয়া', waived: 'মওকুফ' };

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export const STATUS_LABEL = { present: 'উপস্থিত', absent: 'অনুপস্থিত', late: 'দেরি', leave: 'ছুটি' };
export const STATUS_CLASS = {
    present: 'bg-emerald-100 text-emerald-900', absent: 'bg-red-100 text-red-900',
    late: 'bg-amber-100 text-amber-900', leave: 'bg-sky-100 text-sky-900',
};

export function AttendanceSummary({ summary }) {
    return (
        <div className="flex flex-wrap gap-2 text-sm mt-3">
            {Object.entries(STATUS_LABEL).map(([k, label]) => (
                <span key={k} className={`rounded-full px-3 py-1 ${STATUS_CLASS[k]}`}>{label} {summary[k]}</span>
            ))}
            <span className="rounded-full bg-stone-200 px-3 py-1">মোট দিন {summary.total}</span>
        </div>
    );
}

export default function Guardian({ children, month }) {
    return <Layout title="আমার সন্তান">
        <label className="block text-sm font-semibold mb-4 max-w-xs">মাস
            <input type="month" value={month}
                onChange={(e) => router.get('/guardian', { month: e.target.value }, { preserveScroll: true })} />
        </label>
        <div className="grid gap-3">
            {children.map((s) => (
                <div key={s.id} className="card">
                    <Link href={`/students/${s.id}`} className="font-bold text-lg">{s.name}</Link>
                    <div className="text-sm opacity-70">{DEPT[s.department]} · {s.class_name} · ভর্তি {s.admission_no}</div>
                    <div className="mt-2 text-sm">আজ: {s.today_status
                        ? <span className={`rounded-full px-2.5 py-0.5 font-semibold ${STATUS_CLASS[s.today_status]}`}>{STATUS_LABEL[s.today_status]}</span>
                        : <span className="opacity-60">এখনো হাজিরা দেওয়া হয়নি</span>}
                    </div>
                    <div className="font-semibold mt-3">এই মাসের হাজিরা <a className="underline text-emerald-800 text-sm" target="_blank" href={`/print/attendance?month=${month}&student_id=${s.id}`}>🖨️ প্রিন্ট</a></div>
                    <AttendanceSummary summary={s.attendance_summary} />
                    <div className="font-semibold mt-4">পড়ার অগ্রগতি</div>
                    <ProgressSummary summary={s.progress_summary} />
                    <ProgressList entries={s.recent_progress} />
                    <div className="font-semibold mt-4">পরীক্ষার ফলাফল</div>
                    <ResultCards results={s.exam_results} />
                    <div className="font-semibold mt-4">ফি ও বকেয়া: <span className={s.fee_due_total > 0 ? 'text-red-700' : 'text-emerald-700'}>{taka(s.fee_due_total)}</span></div>
                    {(s.fee_invoices || []).map((i) => (
                        <div key={i.id} className="flex justify-between text-sm border-b border-stone-100 py-1">
                            <span>{i.title} · {i.month} · {FEE_STATUS[i.status]}</span>
                            <span>বিল {taka(i.amount)}{i.discount_amount > 0 ? ` · ছাড় ${taka(i.discount_amount)}` : ''} · জমা {taka(i.paid)} · বকেয়া {taka(i.due)}</span>
                        </div>
                    ))}
                    {(s.fee_payments || []).length > 0 && <div className="font-semibold mt-3">জমার রসিদ</div>}
                    {(s.fee_payments || []).map((pay) => (
                        <div key={pay.id} className="flex justify-between text-sm border-b border-stone-100 py-1">
                            <span>{pay.paid_at} · {pay.method} · {pay.receipt_no} <a className="underline text-emerald-800" target="_blank" href={`/print/receipt/${pay.id}`}>🖨️ রসিদ</a></span><b>{taka(pay.amount)}</b>
                        </div>
                    ))}
                    {s.recent_attendance.length > 0 && (
                        <div className="mt-3 grid gap-1 text-sm">
                            {s.recent_attendance.map((a) => (
                                <div key={a.date} className="flex justify-between border-b border-stone-100 py-1">
                                    <span>{a.date}{a.note ? ` · ${a.note}` : ''}</span>
                                    <span className={`rounded-full px-2.5 py-0.5 font-semibold ${STATUS_CLASS[a.status]}`}>{STATUS_LABEL[a.status]}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            ))}
            {children.length === 0 && <p className="opacity-70">কোনো সন্তান সংযুক্ত নেই।</p>}
        </div>
    </Layout>;
}
