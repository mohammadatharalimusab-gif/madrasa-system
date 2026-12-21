import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { bn, bnDate, bnMonth, Icon, StudentAvatar } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
const FUND = { general: 'সাধারণ ফান্ড', zakat: 'যাকাত ফান্ড', lillah: 'লিল্লাহ ফান্ড' };
const STATUS = { paid: ['পরিশোধিত', 'bg-emerald-100 text-emerald-900'], partial: ['আংশিক', 'bg-amber-100 text-amber-900'],
    unpaid: ['বকেয়া', 'bg-red-100 text-red-900'], waived: ['মওকুফ', 'bg-slate-100 text-slate-700'] };
export const taka = (paisa) => '৳' + bn((paisa / 100).toLocaleString('en-US', { maximumFractionDigits: 2 }));
// Local (Dhaka) calendar date — toISOString() is UTC and lags a day before 6am.
const todayLocal = () => { const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const newKey = (prefix) => `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
// Match Bengali-digit admission numbers and ignore letter case while typing.
const normalizeSearch = (value) => String(value ?? '')
    .replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d))
    .trim().toLocaleLowerCase();
const METHOD = { cash: 'নগদ', bkash: 'বিকাশ', bank: 'ব্যাংক' };
const matchesSearch = (inv, query) => {
    const needle = normalizeSearch(query).replace(/[\s-]/g, '');
    if (!needle) return true;
    return [inv.student?.name, inv.student?.admission_no, inv.student?.roll_no, inv.student?.class_name,
        inv.student?.guardian_name, inv.student?.guardian_phone, DEPT[inv.student?.department]]
        .some((field) => normalizeSearch(field).replace(/[\s-]/g, '').includes(needle));
};

function InvoiceRow({ inv, canManage, yearView = null }) {
    const [openPay, setOpenPay] = useState(false);
    const [openDiscount, setOpenDiscount] = useState(false);
    const pay = useForm({ amount: inv.due / 100, method: 'cash',
        paid_at: todayLocal(), idempotency_key: newKey(`inv${inv.id}`) });
    const disc = useForm({ discount_amount: inv.discount_amount / 100, reason: inv.discount_reason || '' });
    // After a payment/discount the row stays mounted: refresh amount, reason
    // and idempotency key so the next installment is not sent with stale data.
    useEffect(() => {
        pay.setData({ amount: inv.due / 100, method: 'cash', paid_at: todayLocal(),
            idempotency_key: newKey(`inv${inv.id}`) });
        disc.setData({ discount_amount: inv.discount_amount / 100, reason: inv.discount_reason || '' });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [inv.due, inv.discount_amount, inv.discount_reason]);
    const [label, cls] = STATUS[inv.status];
    const togglePayForm = () => {
        // Musab's flow: “বেতন নিলাম” only opens the small form. Nothing is
        // recorded until the treasurer checks amount/method/date and taps
        // “জমা করুন”. Amount starts at the full due but may be lowered;
        // method is chosen fresh for every payment, never fixed per student.
        if (!openPay) {
            pay.setData({ amount: inv.due / 100, method: 'cash', paid_at: todayLocal(),
                idempotency_key: newKey(`inv${inv.id}`) });
            pay.clearErrors();
        }
        setOpenPay(!openPay);
    };
    return (
        <div className="border-b border-slate-100 py-3">
            <div className="flex flex-wrap items-center gap-3">
                <StudentAvatar student={inv.student} />
                <div className="flex-1 min-w-40">
                    <b className="text-lg">{inv.student?.name}</b> <span className="text-sm opacity-60">{inv.student?.roll_no ? `রোল ${bn(inv.student.roll_no)} · ` : ''}ভর্তি নম্বর {bn(inv.student?.admission_no)} · {inv.student?.class_name}</span>
                    <div className="text-sm opacity-70">{inv.title} · {bnMonth(inv.month)} · {FUND[inv.fund]}
                        {(inv.student?.guardian_name || inv.student?.guardian_phone) && <> · গার্জিয়ান {inv.student.guardian_name}{inv.student.guardian_phone ? ` ${bn(inv.student.guardian_phone)}` : ''}</>}</div>
                </div>
                <div className="text-sm text-right">
                    বিল {taka(inv.amount)}{inv.discount_amount > 0 && <> · ছাড় {taka(inv.discount_amount)}</>}
                    <br />জমা {taka(inv.paid)}
                </div>
                <span className={`rounded-full px-2.5 py-0.5 text-sm font-semibold ${cls}`}>{label}</span>
            </div>

            {inv.due > 0 ? (
                <div className="mt-3 rounded-2xl border border-red-200 bg-red-50 p-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div className="text-sm font-semibold text-red-800">বাকি বেতন</div>
                            <div className="text-3xl font-extrabold leading-tight text-red-700">{taka(inv.due)}</div>
                        </div>
                        {canManage && (
                            <button type="button" onClick={togglePayForm} aria-expanded={openPay}
                                className="btn btn-gold min-h-14 flex-1 px-5 py-3 text-lg font-extrabold sm:flex-none">
                                {openPay ? 'বন্ধ করুন' : 'বেতন নিলাম'}
                            </button>
                        )}
                    </div>
                    {canManage && (
                        <div className="mt-2 flex flex-wrap gap-2">
                            <button type="button" className="rounded-full bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200"
                                onClick={() => setOpenDiscount(!openDiscount)} aria-expanded={openDiscount}>
                                ছাড়/মওকুফ
                            </button>
                        </div>
                    )}
                </div>
            ) : (
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-3">
                    <b className="text-emerald-800">✓ বেতন পরিশোধিত</b>
                    {canManage && (
                        <button type="button" className="rounded-full bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200"
                            onClick={() => setOpenDiscount(!openDiscount)} aria-expanded={openDiscount}>
                            ছাড়/মওকুফ
                        </button>
                    )}
                </div>
            )}

            {canManage && openPay && inv.due > 0 && (
                <form className="mt-3 grid grid-cols-2 gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3"
                    onSubmit={(e) => { e.preventDefault();
                        pay.post(`/money/invoices/${inv.id}/pay`, { preserveScroll: true,
                            onSuccess: () => setOpenPay(false) }); }}>
                    <label className="text-base font-bold">কত টাকা দিলো?
                        <input type="number" step="0.01" min="0.01" max={inv.due / 100}
                            value={pay.data.amount} onChange={(e) => pay.setData('amount', e.target.value)}
                            className="!min-h-12 !text-lg font-bold" required />
                        <span className="mt-1 block text-xs font-semibold text-slate-600">
                            বাকি {taka(inv.due)} — কম দিলে অঙ্কটা বদলে দিন
                        </span>
                        {pay.errors.amount && <span className="mt-1 block text-sm font-semibold text-red-700">{pay.errors.amount}</span>}
                    </label>
                    <label className="text-base font-bold">কিভাবে দিলো?
                        <select value={pay.data.method} onChange={(e) => pay.setData('method', e.target.value)}
                            className="!min-h-12 !text-lg font-bold">
                            <option value="cash">নগদ</option>
                            <option value="bkash">বিকাশ</option>
                            <option value="bank">ব্যাংক</option>
                        </select>
                        {pay.errors.method && <span className="mt-1 block text-sm font-semibold text-red-700">{pay.errors.method}</span>}
                    </label>
                    <label className="text-base font-bold">তারিখ
                        <input type="date" value={pay.data.paid_at} max={todayLocal()}
                            onChange={(e) => pay.setData('paid_at', e.target.value)}
                            className="!min-h-12 !text-lg font-bold" required />
                        {pay.errors.paid_at && <span className="mt-1 block text-sm font-semibold text-red-700">{pay.errors.paid_at}</span>}
                    </label>
                    <button className="btn btn-gold min-h-12 self-end text-lg font-extrabold" disabled={pay.processing}>
                        {pay.processing ? 'জমা হচ্ছে…' : 'জমা করুন'}
                    </button>
                </form>
            )}
            {canManage && openDiscount && (
                <form className="mt-3 grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-3"
                    onSubmit={(e) => { e.preventDefault(); disc.post(`/money/invoices/${inv.id}/discount`, { preserveScroll: true }); }}>
                    <label className="text-sm font-semibold">মোট ছাড়/মওকুফ (টাকা)<input type="number" step="0.01" min="0" value={disc.data.discount_amount} onChange={(e) => disc.setData('discount_amount', e.target.value)} required /></label>
                    <label className="text-sm font-semibold">কারণ<input value={disc.data.reason} onChange={(e) => disc.setData('reason', e.target.value)} placeholder="যেমন: এতিম ছাত্র" /></label>
                    <button className="btn self-end" disabled={disc.processing}>ছাড় সংরক্ষণ</button>
                </form>
            )}
            {yearView}
        </div>
    );
}

const MONTHS_BN = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন',
    'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

// One student's whole year: ✓ paid (green), ◐ partial (amber, due shown),
// ✕ due (red), grey future/no bill. Tapping a due/partial month opens that
// month's bills below, each with its own “বেতন নিলাম” form (amount editable,
// method chosen each time) when canManage; guardians see it read-only.
export function YearView({ invoices = [], year, onYearChange, canManage = false }) {
    const [openMonth, setOpenMonth] = useState(null);
    const currentMonth = todayLocal().slice(0, 7);
    const byMonth = MONTHS_BN.map((name, idx) => {
        const key = `${year}-${String(idx + 1).padStart(2, '0')}`;
        const list = invoices.filter((inv) => inv.month === key);
        const paid = list.reduce((t, inv) => t + (inv.paid || 0), 0);
        const due = list.reduce((t, inv) => t + (inv.due || 0), 0);
        const state = list.length === 0 ? 'none'
            : due === 0 ? 'paid' : paid > 0 ? 'partial' : 'due';
        return { key, name, list, paid, due, state, future: key > currentMonth };
    });
    const boxCls = {
        paid: 'border-[#cfe0d8] bg-[#f2f7f4] text-slate-800',
        partial: 'border-[#e6d9b8] bg-[#fbf7ea] text-slate-800',
        due: 'border-[#ecd9d5] bg-[#fbf3f1] text-slate-800',
        none: 'border-slate-200 bg-slate-100 text-slate-500',
    };
    const icon = { paid: '✓', partial: '◐', due: '✕', none: '—' };
    const open = byMonth.find((m) => m.key === openMonth);

    return (
        <div className="mt-3 rounded-2xl border border-emerald-100 bg-white p-3">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <b className="text-base text-slate-800">সারা বছরের বেতন</b>
                <div className="flex items-center gap-1">
                    <button type="button" aria-label="আগের বছর" onClick={() => onYearChange(year - 1)}
                        className="min-h-11 min-w-11 rounded-full bg-[#e8f3ef] text-lg font-black text-[#084c3e] ring-1 ring-emerald-200">‹</button>
                    <select aria-label="বছর বাছুন" value={year}
                        onChange={(e) => onYearChange(Number(e.target.value))}
                        className="!min-h-11 !w-auto font-extrabold">
                        {Array.from({ length: 8 }, (_, i) => new Date().getFullYear() + 1 - i)
                            .map((y) => <option key={y} value={y}>{bn(y)}</option>)}
                    </select>
                    <button type="button" aria-label="পরের বছর" onClick={() => onYearChange(year + 1)}
                        className="min-h-11 min-w-11 rounded-full bg-[#e8f3ef] text-lg font-black text-[#084c3e] ring-1 ring-emerald-200">›</button>
                </div>
            </div>
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                {byMonth.map((m) => (
                    <button key={m.key} type="button"
                        disabled={m.state === 'none'}
                        aria-pressed={openMonth === m.key}
                        onClick={() => setOpenMonth(openMonth === m.key ? null : m.key)}
                        className={`min-h-20 rounded-2xl border-[1.5px] p-2 text-center transition active:scale-[0.98] ${boxCls[m.state]} ${openMonth === m.key ? 'ring-2 ring-[#0b6b57]' : ''} ${m.state === 'none' ? 'cursor-default' : ''}`}>
                        <span className="block text-xl font-black leading-none" aria-hidden="true">{icon[m.state]}</span>
                        <span className="mt-1 block text-sm font-extrabold leading-snug">{m.name}</span>
                        <span className="block text-xs font-bold leading-snug">
                            {m.state === 'paid' && (m.paid > 0 ? taka(m.paid) : 'মওকুফ')}
                            {m.state === 'partial' && `বাকি ${taka(m.due)}`}
                            {m.state === 'due' && `বাকি ${taka(m.due)}`}
                            {m.state === 'none' && (m.future ? 'আসেনি' : 'বিল নেই')}
                        </span>
                    </button>
                ))}
            </div>
            {open && open.list.length > 0 && (
                <div className="mt-3 rounded-2xl bg-slate-50 p-3">
                    <b className="text-slate-800">{open.name} {bn(year)}</b>
                    {open.list.map((inv) => canManage
                        ? <InvoiceRow key={inv.id} inv={inv} canManage={canManage} />
                        : (
                            <div key={inv.id} className="flex flex-wrap justify-between gap-2 border-b border-slate-200 py-2 text-sm last:border-0">
                                <span>{inv.title} · বিল {taka(inv.amount)} · জমা {taka(inv.paid)}</span>
                                <b className={inv.due > 0 ? 'text-red-700' : 'text-emerald-700'}>
                                    {inv.due > 0 ? `বাকি ${taka(inv.due)}` : '✓ পরিশোধিত'}
                                </b>
                            </div>
                        ))}
                </div>
            )}
        </div>
    );
}

export default function Money({ month, year = new Date().getFullYear(), yearInvoices = [], search: initialSearch = '', structures, invoices, students, payments, recentPayments = [], ledger, report, defaulters, paidList, canManage }) {
    const structure = useForm({ department: 'hifz', class_name: '', name: 'মাসিক বেতন', amount: '', fund: 'general' });
    const manual = useForm({ student_id: '', title: 'ভর্তি ফি', month, amount: '', fund: 'general' });
    const entry = useForm({ fund: 'general', type: 'income', category: '', amount: '',
        date: todayLocal(), note: '', idempotency_key: newKey('ledger') });
    const [tab, setTab] = useState('all');
    const [search, setSearch] = useState(initialSearch);
    const [dept, setDept] = useState('');
    const [className, setClassName] = useState('');
    const firstSearch = useRef(true);
    // Instant client filtering while typing, then a debounced server search
    // so the result is correct even when the month has many invoices.
    useEffect(() => {
        if (firstSearch.current) { firstSearch.current = false; return; }
        const timer = setTimeout(() => {
            router.get('/money', { month, search, year }, {
                preserveState: true, preserveScroll: true, replace: true,
                only: ['invoices', 'defaulters', 'paidList', 'search', 'yearInvoices', 'year'],
            });
        }, 300);
        return () => clearTimeout(timer);
    }, [search, month, year]);
    const matchesChips = (inv) =>
        (!dept || inv.student?.department === dept)
        && (!className || inv.student?.class_name === className);
    const filteredInvoices = invoices.filter((inv) => matchesSearch(inv, search) && matchesChips(inv));
    const filteredDefaulters = defaulters.filter((inv) => matchesSearch(inv, search) && matchesChips(inv));
    const filteredPaid = paidList.filter((inv) => matchesSearch(inv, search) && matchesChips(inv));
    const deptChips = [...new Set(invoices.map((inv) => inv.student?.department).filter(Boolean))];
    const classChips = [...new Set(invoices
        .filter((inv) => !dept || inv.student?.department === dept)
        .map((inv) => inv.student?.class_name).filter(Boolean))].sort();
    const chipCls = (active) => `min-h-11 rounded-full px-4 py-2 text-base font-bold ring-1 transition active:scale-[0.98] ${
        active ? 'bg-[#0b6b57] text-white ring-[#0b6b57]' : 'bg-white text-slate-800 ring-emerald-200'}`;
    const shown = tab === 'due' ? filteredDefaulters : tab === 'paid' ? filteredPaid : filteredInvoices;
    // Big menu boxes first (Musab's treasurer flow): who paid, who has not,
    // and every bill. Counts are students (one student may have two bills);
    // amounts follow the current search so the boxes match the list below.
    const studentCount = (list) => new Set(list.map((inv) => inv.student?.id ?? inv.id)).size;
    const sumBy = (list, field) => list.reduce((total, inv) => total + (inv[field] || 0), 0);
    const menuBoxes = [
        { key: 'paid', icon: 'check', label: 'যারা বেতন দিয়েছে', count: studentCount(filteredPaid),
            amount: sumBy(filteredPaid, 'paid'), amountLabel: 'জমা হয়েছে',
            box: 'border-[#d8e2dd] bg-[#f2f7f4] text-slate-800',
            active: 'ring-2 ring-[#0b6b57] border-emerald-600' },
        { key: 'due', icon: 'calendar', label: 'যারা বেতন দেয়নি', count: studentCount(filteredDefaulters),
            amount: sumBy(filteredDefaulters, 'due'), amountLabel: 'বাকি আছে',
            box: 'border-[#ecd9d5] bg-[#fbf3f1] text-slate-800',
            active: 'ring-4 ring-red-500 border-red-500' },
        { key: 'all', icon: 'report', label: 'সব ছাত্র / সব বিল', count: studentCount(filteredInvoices),
            amount: sumBy(filteredInvoices, 'amount'), amountLabel: 'মোট বিল',
            box: 'border-[#d8e2dd] bg-white text-slate-800',
            active: 'ring-2 ring-[#0b6b57] border-[#0b6b57]' },
    ];
    const chooseBox = (key) => {
        setTab(key);
        document.getElementById('money-bill-list')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    const shownTitle = tab === 'due' ? 'যারা বেতন দেয়নি'
        : tab === 'paid' ? 'যারা বেতন দিয়েছে' : 'সব ছাত্র / সব বিল';

    return (
        <Layout title="টাকার হিসাব">
            <section aria-label="বেতনের মেনু" className="mb-4">
                <div className="mb-2 flex flex-wrap items-end justify-between gap-2">
                    <h2 className="text-lg font-extrabold text-slate-800">এই মাসের বেতন</h2>
                    <label className="flex items-center gap-2 text-sm font-semibold">মাস
                        <input type="month" value={month} className="!min-h-11"
                            onChange={(e) => e.target.value && router.get('/money', { month: e.target.value, search }, { preserveScroll: true })} />
                    </label>
                </div>
                <div className="grid grid-cols-3 gap-2 sm:gap-3">
                    {menuBoxes.map((box) => (
                        <button key={box.key} type="button" onClick={() => chooseBox(box.key)}
                            aria-pressed={tab === box.key}
                            className={`min-h-32 rounded-[20px] border-[1.5px] p-3 text-center shadow-sm transition active:scale-[0.98] sm:min-h-36 sm:p-4 ${box.box} ${tab === box.key ? box.active : ''}`}>
                            <span className="flex justify-center text-[#0b6b57]" aria-hidden="true"><Icon name={box.icon} className="h-8 w-8" /></span>
                            <span className="mt-2 block text-sm font-extrabold leading-snug sm:text-base">{box.label}</span>
                            <span className="mt-1 block text-3xl font-black leading-tight sm:text-4xl">{bn(box.count)}<span className="text-base font-bold"> জন</span></span>
                            <span className="block text-xs font-semibold opacity-75 sm:text-sm">{box.amountLabel}</span>
                            <span className="block break-words text-base font-extrabold leading-snug sm:text-xl">{taka(box.amount)}</span>
                        </button>
                    ))}
                </div>
                <p className="mt-2 text-center text-sm font-semibold text-slate-600">
                    একটি ঘরে চাপ দিলে নিচে সেই তালিকা দেখাবে
                </p>
            </section>

            <div className="card mb-4">
                <label htmlFor="money-student-search" className="mb-2 block text-base font-extrabold text-slate-800">
                    বেতন নিতে ছাত্র খুঁজুন
                </label>
                <div className="flex gap-2">
                    <input id="money-student-search" type="search" value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="নাম, রোল, ভর্তি নম্বর, শ্রেণি, গার্জিয়ানের নাম বা মোবাইল"
                        className="!min-h-14 flex-1 !rounded-2xl !border-[#d8e2dd] bg-white px-4 !text-lg font-semibold shadow-sm"
                        autoComplete="off" />
                    {search && (
                        <button type="button" onClick={() => setSearch('')}
                            className="min-h-14 shrink-0 rounded-2xl bg-white px-4 font-bold text-red-700 ring-1 ring-red-200">
                            ✕ মুছুন
                        </button>
                    )}
                </div>
                {search.trim() && (
                    <p className="mt-2 text-sm font-semibold text-emerald-900" aria-live="polite">
                        “{search.trim()}” খুঁজে {bn(filteredInvoices.length)}টি বিল পাওয়া গেছে
                    </p>
                )}
                {(deptChips.length > 1 || classChips.length > 1) && (
                    <div className="mt-3 grid gap-2">
                        {deptChips.length > 1 && (
                            <div className="flex flex-wrap items-center gap-2" aria-label="বিভাগ বাছুন">
                                <span className="text-sm font-extrabold text-slate-800">বিভাগ:</span>
                                <button type="button" aria-pressed={!dept} className={chipCls(!dept)}
                                    onClick={() => { setDept(''); setClassName(''); }}>সব বিভাগ</button>
                                {deptChips.map((d) => (
                                    <button key={d} type="button" aria-pressed={dept === d} className={chipCls(dept === d)}
                                        onClick={() => { setDept(dept === d ? '' : d); setClassName(''); }}>
                                        {DEPT[d] || d}
                                    </button>
                                ))}
                            </div>
                        )}
                        {classChips.length > 1 && (
                            <div className="flex flex-wrap items-center gap-2" aria-label="শ্রেণি বাছুন">
                                <span className="text-sm font-extrabold text-slate-800">শ্রেণি:</span>
                                <button type="button" aria-pressed={!className} className={chipCls(!className)}
                                    onClick={() => setClassName('')}>সব শ্রেণি</button>
                                {classChips.map((c) => (
                                    <button key={c} type="button" aria-pressed={className === c} className={chipCls(className === c)}
                                        onClick={() => setClassName(className === c ? '' : c)}>
                                        {c}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>

            <div className="card mb-4 !bg-[#f2f7f4]">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="text-base font-extrabold text-slate-800">আজ কত উঠলো</div>
                        <div className="text-sm font-semibold text-slate-600">
                            আজ {bn(report.today_count ?? 0)}টি জমা হয়েছে
                        </div>
                    </div>
                    <div className="text-4xl font-black text-emerald-800">{taka(report.today_collected ?? 0)}</div>
                </div>
                {recentPayments.length > 0 && (
                    <div className="mt-3 border-t border-emerald-200 pt-2">
                        <div className="mb-1 text-sm font-extrabold text-slate-800">সাম্প্রতিক জমা</div>
                        {recentPayments.map((p) => (
                            <div key={p.id} className="flex flex-wrap justify-between gap-2 border-b border-emerald-100 py-1.5 text-sm last:border-0">
                                <span><b>{p.student}</b> · {bnDate(p.paid_at)} · {METHOD[p.method] || p.method} · {bn(p.receipt_no)}</span>
                                <b className="text-emerald-800">{taka(p.amount)}</b>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <div className="card mb-4 grid gap-3">
                <div className="grid grid-cols-2 md:grid-cols-4 gap-3 text-center">
                    <div><div className="text-2xl font-bold text-emerald-800">{taka(report.collected)}</div><div className="text-sm opacity-70">এই মাসের বিল থেকে আদায়</div></div>
                    <div><div className="text-2xl font-bold text-red-700">{taka(report.due_total)}</div><div className="text-sm opacity-70">এই মাসের বিলের বকেয়া ({bn(report.defaulters_count ?? defaulters.length)} বিল)<br />সর্বমোট বকেয়া {taka(report.due_total_all)}</div></div>
                    <div><div className="text-2xl font-bold">{taka(report.invoice_total)}</div><div className="text-sm opacity-70">মোট বিল</div></div>
                    <div><div className="text-2xl font-bold text-sky-800">{taka(report.discount_total)}</div><div className="text-sm opacity-70">ছাড়/মওকুফ</div></div>
                </div>
                <div className="grid md:grid-cols-3 gap-3">
                    {Object.entries(report.funds).map(([fund, f]) => (
                        <div key={fund} className="rounded-xl bg-emerald-50 border border-emerald-100 p-3 text-sm">
                            <b>{FUND[fund]}</b> (আলাদা হিসাব)
                            <div>আয় {taka(f.income)} · ব্যয় {taka(f.expense)}</div>
                            <div>এই মাসে নিট {taka(f.net)} · <b>বর্তমান ব্যালেন্স {taka(f.balance)}</b></div>
                        </div>
                    ))}
                </div>
            </div>

            <div id="money-bill-list" className="card mb-4 scroll-mt-4">
                <h2 className="mb-1 text-xl font-extrabold text-slate-800" aria-live="polite">
                    {shownTitle} <span className="text-base font-bold text-slate-500">({bn(shown.length)}টি বিল)</span>
                </h2>
                {(() => {
                    const ids = [...new Set(shown.map((inv) => inv.student?.id).filter(Boolean))];
                    if (search.trim() && ids.length === 1) {
                        const mine = yearInvoices.filter((inv) => inv.student?.id === ids[0]);
                        if (mine.length) return (
                            <YearView invoices={mine} year={year} canManage={canManage}
                                onYearChange={(y) => router.get('/money', { month, search, year: y }, { preserveScroll: true })} />
                        );
                    }
                    return null;
                })()}
                {shown.map((inv) => <InvoiceRow key={inv.id} inv={inv} canManage={canManage} />)}
                {shown.length === 0 && (
                    <div className="py-6 text-center">
                        <p className="font-semibold text-slate-700">
                            {search.trim() ? `“${search.trim()}” নামে/নম্বরে এই তালিকায় কোনো ছাত্র পাওয়া যায়নি।` : 'এই তালিকায় কিছু নেই।'}
                        </p>
                        {(search.trim() || dept || className) && (
                            <button type="button" onClick={() => { setSearch(''); setDept(''); setClassName(''); }}
                                className="mt-3 rounded-full bg-[#0b6b57] px-4 py-2 font-bold text-white">
                                সার্চ মুছে সবাইকে দেখুন
                            </button>
                        )}
                    </div>
                )}
            </div>

            {canManage && (
                <div className="grid md:grid-cols-2 gap-4 mb-4">
                    <div className="card">
                        <h2 className="font-bold mb-2">ফি কাঠামো (শ্রেণি অনুযায়ী)</h2>
                        {structures.map((s) => (
                            <div key={s.id} className="flex justify-between items-center gap-2 text-sm border-b border-slate-100 py-1.5">
                                <span className={s.is_active ? '' : 'opacity-50 line-through'}>{DEPT[s.department]} · {s.class_name || 'সব শ্রেণি'} · {s.name} ({FUND[s.fund]}){s.is_active ? '' : ' · বন্ধ'}</span>
                                <b>{taka(s.amount)}</b>
                                <button type="button" className="btn !py-1 !px-2 text-xs"
                                    onClick={() => router.post(`/money/structures/${s.id}/toggle`, {}, { preserveScroll: true })}>
                                    {s.is_active ? 'বন্ধ করুন' : 'চালু করুন'}</button>
                            </div>
                        ))}
                        <form className="grid grid-cols-2 gap-2 mt-3" onSubmit={(e) => { e.preventDefault(); structure.post('/money/structures', { preserveScroll: true }); }}>
                            <label className="text-sm font-semibold">বিভাগ<select value={structure.data.department} onChange={(e) => structure.setData('department', e.target.value)}>
                                {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            <label className="text-sm font-semibold">শ্রেণি (খালি = সব)<input value={structure.data.class_name} onChange={(e) => structure.setData('class_name', e.target.value)} /></label>
                            <label className="text-sm font-semibold">নাম<input value={structure.data.name} onChange={(e) => structure.setData('name', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">পরিমাণ (টাকা)<input type="number" step="0.01" min="0.01" value={structure.data.amount} onChange={(e) => structure.setData('amount', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">ফান্ড<select value={structure.data.fund} onChange={(e) => structure.setData('fund', e.target.value)}>
                                {Object.entries(FUND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            {Object.values(structure.errors).map((e, i) => <p key={i} className="col-span-2 text-sm font-semibold text-red-600">{e}</p>)}
                            <button className="btn self-end" disabled={structure.processing}>সংরক্ষণ</button>
                        </form>
                        <button type="button" className="btn btn-gold w-full mt-3"
                            onClick={() => router.post('/money/generate', { month }, { preserveScroll: true })}>
                            {bnMonth(month)} মাসের বিল সবার জন্য তৈরি করুন
                        </button>
                        <p className="text-xs opacity-60 mt-1">আবার চাপলেও ডুপ্লিকেট বিল হবে না।</p>
                    </div>

                    <div className="card">
                        <h2 className="font-bold mb-2">একজনের আলাদা বিল (ভর্তি ফি ইত্যাদি)</h2>
                        <form className="grid grid-cols-2 gap-2" onSubmit={(e) => { e.preventDefault(); manual.post('/money/invoices', { preserveScroll: true }); }}>
                            <label className="text-sm font-semibold col-span-2">ছাত্র<select value={manual.data.student_id} onChange={(e) => manual.setData('student_id', e.target.value)} required>
                                <option value="">বাছুন</option>
                                {students.map((s) => <option key={s.id} value={s.id}>{s.name}{s.roll_no ? ` · রোল ${bn(s.roll_no)}` : ''} · ভর্তি {bn(s.admission_no)} · {s.class_name}</option>)}</select></label>
                            <label className="text-sm font-semibold">নাম<input value={manual.data.title} onChange={(e) => manual.setData('title', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">পরিমাণ (টাকা)<input type="number" step="0.01" min="0.01" value={manual.data.amount} onChange={(e) => manual.setData('amount', e.target.value)} required /></label>
                            <label className="flex items-center gap-2 text-sm font-semibold">মাস<input type="month" value={manual.data.month} onChange={(e) => manual.setData('month', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">ফান্ড<select value={manual.data.fund} onChange={(e) => manual.setData('fund', e.target.value)}>
                                {Object.entries(FUND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            {Object.values(manual.errors).map((e, i) => <p key={i} className="col-span-2 text-sm font-semibold text-red-600">{e}</p>)}
                            <button className="btn col-span-2" disabled={manual.processing}>বিল যোগ করুন</button>
                        </form>

                        <h2 className="font-bold mt-5 mb-2">আয় / ব্যয় (ফান্ড অনুযায়ী আলাদা)</h2>
                        <form className="grid grid-cols-2 gap-2" onSubmit={(e) => { e.preventDefault();
                            entry.post('/money/ledger', { preserveScroll: true,
                                onSuccess: () => { entry.reset('category', 'amount', 'note');
                                    entry.setData('idempotency_key', newKey('ledger')); } }); }}>
                            <label className="text-sm font-semibold">ফান্ড<select value={entry.data.fund} onChange={(e) => entry.setData('fund', e.target.value)}>
                                {Object.entries(FUND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
                            <label className="text-sm font-semibold">ধরন<select value={entry.data.type} onChange={(e) => entry.setData('type', e.target.value)}>
                                <option value="income">আয়</option><option value="expense">ব্যয়</option></select></label>
                            <label className="text-sm font-semibold">খাত<input value={entry.data.category} onChange={(e) => entry.setData('category', e.target.value)} placeholder="যেমন: দান, বাজার, বেতন" required /></label>
                            <label className="text-sm font-semibold">পরিমাণ (টাকা)<input type="number" step="0.01" min="0.01" value={entry.data.amount} onChange={(e) => entry.setData('amount', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">তারিখ<input type="date" value={entry.data.date} onChange={(e) => entry.setData('date', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">নোট<input value={entry.data.note} onChange={(e) => entry.setData('note', e.target.value)} /></label>
                            {Object.values(entry.errors).map((e, i) => <p key={i} className="col-span-2 text-sm font-semibold text-red-600">{e}</p>)}
                            <button className="btn col-span-2" disabled={entry.processing}>হিসাব যোগ করুন</button>
                        </form>
                    </div>
                </div>
            )}

            <div className="grid md:grid-cols-2 gap-4">
                <div className="card">
                    <h2 className="font-bold mb-2">এই মাসের আদায় (সর্বশেষ ৫০টি, রসিদসহ) <a className="font-bold text-[#0b6b57] text-sm" target="_blank" href={`/print/accounts?month=${month}`}>মাসিক হিসাব প্রিন্ট</a></h2>
                    {payments.map((p) => (
                        <div key={p.id} className="flex justify-between text-sm border-b border-slate-100 py-1.5">
                            <span>{p.student} · {bnDate(p.paid_at)} · {METHOD[p.method] || p.method} · {bn(p.receipt_no)} <a className="font-bold text-[#0b6b57]" target="_blank" href={`/print/receipt/${p.id}`}>রসিদ</a></span><b>{taka(p.amount)}</b>
                        </div>
                    ))}
                    {payments.length === 0 && <p className="opacity-70 text-sm">এই মাসে আদায় নেই।</p>}
                </div>
                <div className="card">
                    <h2 className="font-bold mb-2">মাসিক আয়-ব্যয় খাতা (সর্বশেষ ৫০টি)</h2>
                    {ledger.map((e) => (
                        <div key={e.id} className="flex justify-between text-sm border-b border-slate-100 py-1.5">
                            <span>{bnDate(e.date)} · {FUND[e.fund]} · {e.category}{e.note ? ` · ${e.note}` : ''}</span>
                            <b className={e.type === 'income' ? 'text-emerald-700' : 'text-red-700'}>{e.type === 'income' ? '+' : '−'}{taka(e.amount)}</b>
                        </div>
                    ))}
                    {ledger.length === 0 && <p className="opacity-70 text-sm">এই মাসে হিসাব নেই।</p>}
                </div>
            </div>
        </Layout>
    );
}
