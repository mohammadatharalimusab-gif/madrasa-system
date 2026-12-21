import Layout from '../Layouts/Layout';
import { Link, router } from '@inertiajs/react';
import { taka, YearView } from './Money';
import { ProgressList, ProgressSummary } from './Progress';
import { ResultCards } from './Exams';
import { bn, bnDate, bnMonth, Cover, StudentAvatar, SummaryCard } from '../Components/ui';
const METHOD = { cash: 'নগদ', bkash: 'বিকাশ', bank: 'ব্যাংক' };
import { useEffect, useState } from 'react';
const FEE_STATUS = { paid: 'পরিশোধিত', partial: 'আংশিক', unpaid: 'বকেয়া', waived: 'মওকুফ' };
const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export const STATUS_LABEL = { present: 'উপস্থিত', absent: 'অনুপস্থিত', late: 'দেরি', leave: 'ছুটি' };
export const STATUS_CLASS = {
    present: 'bg-emerald-100 text-emerald-900', absent: 'bg-red-100 text-red-900',
    late: 'bg-amber-100 text-amber-900', leave: 'bg-slate-100 text-slate-700',
};
export function AttendanceSummary({ summary }) {
    return (
        <div className="mt-3 flex flex-wrap gap-2 text-sm">
            {Object.entries(STATUS_LABEL).map(([k, label]) => (
                <span key={k} className={`chip ${STATUS_CLASS[k]}`}>{label} {bn(summary[k])}</span>
            ))}
            <span className="chip bg-slate-100 text-slate-600">মোট দিন {bn(summary.total)}</span>
        </div>
    );
}
export default function Guardian({ children, month, year }) {
    const [tab, setTab] = useState('summary');
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('view') === 'fee') {
            document.getElementById('fee')?.scrollIntoView({ behavior: 'smooth' });
        }
    }, []);
    const first = children[0];
    return <Layout title="আমার সন্তান" bare>
        <Cover image="/images/guardian-cover.jpg" title="আমার সন্তান" subtitle="অভিভাবক প্যানেল" />
        {first && (
            <SummaryCard tabs={[{ key: 'summary', label: 'সারসংক্ষেপ' }, { key: 'att', label: 'হাজিরা' }, { key: 'fee', label: 'বেতন' }]}
                active={tab} onTab={setTab}>
                <div className="flex items-center gap-4 py-1">
                    <StudentAvatar student={first} size="h-24 w-24" text="text-4xl" />
                    <div className="min-w-0 flex-1">
                        <Link href={`/students/${first.id}`} className="block truncate text-2xl font-extrabold">{first.name}</Link>
                        <div className="text-sm font-semibold text-slate-500">
                            {DEPT[first.department]} বিভাগ{first.class_name && !first.class_name.includes(DEPT[first.department]) ? ` · ${first.class_name}` : ''}{first.roll_no ? ` · রোল ${bn(first.roll_no)}` : ''} · ভর্তি {bn(first.admission_no)}
                        </div>
                        <span className={`mt-2 inline-block rounded-full px-3 py-1 text-sm font-bold ${first.today_status ? STATUS_CLASS[first.today_status] : 'bg-slate-100 text-slate-500'}`}>
                            {first.today_status ? `আজ ${STATUS_LABEL[first.today_status]}` : 'আজ হাজিরা দেওয়া হয়নি'}
                        </span>
                    </div>
                </div>
                <div className="mt-4 flex items-center gap-3">
                    <div className="flex-1">
                        <span className="text-sm font-semibold text-slate-500">বকেয়া </span>
                        <span className={`text-xl font-extrabold ${first.fee_due_total > 0 ? 'text-red-600' : 'text-[#0b6b57]'}`}>{taka(first.fee_due_total)}</span>
                    </div>
                    <a href="#fee" className="btn-go flex-1">বেতন দেখুন</a>
                </div>
            </SummaryCard>
        )}
        <div className="mt-5 flex items-end justify-between gap-3">
            <h2 className="text-xl font-extrabold">বিস্তারিত</h2>
            <label className="flex items-center gap-2 text-sm font-bold">মাস
                <input type="month" value={month} className="!w-auto"
                    onChange={(e) => e.target.value && router.get('/guardian', { month: e.target.value, year }, { preserveScroll: true })} />
            </label>
        </div>
        <div className="mt-3 grid gap-4">
            {children.map((s) => (
                <div key={s.id} className="grid gap-4">
                    <section className="card">
                        <div className="flex items-center gap-3">
                            <StudentAvatar student={s} />
                            <div className="min-w-0 flex-1">
                                <Link href={`/students/${s.id}`} className="font-extrabold">{s.name}</Link>
                                <div className="text-sm text-slate-500">{DEPT[s.department]}{s.class_name && !s.class_name.includes(DEPT[s.department]) ? ` · ${s.class_name}` : ''}{s.roll_no ? ` · রোল ${bn(s.roll_no)}` : ''} · ভর্তি {bn(s.admission_no)}</div>
                            </div>
                            <a className="btn-outline !min-h-9 !px-3 text-sm" target="_blank"
                                href={`/print/attendance?month=${month}&student_id=${s.id}`}>প্রিন্ট</a>
                        </div>
                        <div className="mt-3 font-extrabold">এই মাসের হাজিরা</div>
                        <AttendanceSummary summary={s.attendance_summary} />
                        {s.recent_attendance.length > 0 && (
                            <div className="mt-3 grid gap-1 text-sm">
                                {s.recent_attendance.map((a) => (
                                    <div key={a.date} className="flex justify-between border-b border-emerald-50 py-1.5">
                                        <span>{bnDate(a.date)}{a.note ? ` · ${a.note}` : ''}</span>
                                        <span className={`chip !py-0.5 ${STATUS_CLASS[a.status]}`}>{STATUS_LABEL[a.status]}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                    <section className="card">
                        <div className="font-extrabold">পড়ার অগ্রগতি</div>
                        <ProgressSummary summary={s.progress_summary} />
                        <ProgressList entries={s.recent_progress} />
                        <div className="mt-4 font-extrabold">পরীক্ষার ফলাফল</div>
                        <ResultCards results={s.exam_results} />
                    </section>
                    <section className="card" id="fee">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="font-extrabold">ফি ও বকেয়া</div>
                            <span className={`text-xl font-extrabold ${s.fee_due_total > 0 ? 'text-red-600' : 'text-[#0b6b57]'}`}>{taka(s.fee_due_total)}</span>
                        </div>
                        <YearView invoices={s.fee_year_invoices || []} year={year} canManage={false}
                            onYearChange={(y) => router.get('/guardian', { month, year: y }, { preserveScroll: true })} />
                        <div className="mt-3">
                            {(s.fee_invoices || []).map((i) => (
                                <div key={i.id} className="flex flex-wrap justify-between gap-2 border-b border-emerald-50 py-2 text-sm">
                                    <span>{i.title} · {bnMonth(i.month)} · <b>{FEE_STATUS[i.status]}</b></span>
                                    <span>বিল {taka(i.amount)}{i.discount_amount > 0 ? ` · ছাড় ${taka(i.discount_amount)}` : ''} · জমা {taka(i.paid)} · বকেয়া {taka(i.due)}</span>
                                </div>
                            ))}
                        </div>
                        {(s.fee_payments || []).length > 0 && <div className="mt-3 font-extrabold">জমার রসিদ</div>}
                        {(s.fee_payments || []).map((pay) => (
                            <div key={pay.id} className="flex flex-wrap justify-between gap-2 border-b border-emerald-50 py-2 text-sm">
                                <span>{bnDate(pay.paid_at)} · {METHOD[pay.method] || pay.method} · {bn(pay.receipt_no)}{' '}
                                    <a className="font-bold text-[#0b6b57]" target="_blank" href={`/print/receipt/${pay.id}`}>রসিদ</a></span>
                                <b>{taka(pay.amount)}</b>
                            </div>
                        ))}
                    </section>
                </div>
            ))}
            {children.length === 0 && <p className="card font-semibold text-slate-500">কোনো সন্তান সংযুক্ত নেই। মাদ্রাসা অফিসে যোগাযোগ করুন।</p>}
        </div>
    </Layout>;
}
