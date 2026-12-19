import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
const FUND = { general: 'সাধারণ ফান্ড', zakat: 'যাকাত ফান্ড', lillah: 'লিল্লাহ ফান্ড' };
const STATUS = { paid: ['পরিশোধিত', 'bg-emerald-100 text-emerald-900'], partial: ['আংশিক', 'bg-amber-100 text-amber-900'],
    unpaid: ['বকেয়া', 'bg-red-100 text-red-900'], waived: ['মওকুফ', 'bg-sky-100 text-sky-900'] };
export const taka = (paisa) => '৳' + (paisa / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 });
// Local (Dhaka) calendar date — toISOString() is UTC and lags a day before 6am.
const todayLocal = () => { const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const newKey = (prefix) => `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

function InvoiceRow({ inv, canManage }) {
    const [open, setOpen] = useState(false);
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
    return (
        <div className="border-b border-stone-100 py-3">
            <div className="flex flex-wrap items-center gap-2">
                <div className="flex-1 min-w-40">
                    <b>{inv.student?.name}</b> <span className="text-sm opacity-60">{inv.student?.admission_no} · {inv.student?.class_name}</span>
                    <div className="text-sm opacity-70">{inv.title} · {inv.month} · {FUND[inv.fund]}</div>
                </div>
                <div className="text-sm text-right">
                    বিল {taka(inv.amount)}{inv.discount_amount > 0 && <> · ছাড় {taka(inv.discount_amount)}</>}
                    <br />জমা {taka(inv.paid)} · <b className={inv.due > 0 ? 'text-red-700' : ''}>বকেয়া {taka(inv.due)}</b>
                </div>
                <span className={`rounded-full px-2.5 py-0.5 text-sm font-semibold ${cls}`}>{label}</span>
                {canManage && <button type="button" className="btn !py-1.5 text-sm" onClick={() => setOpen(!open)}>টাকা/ছাড়</button>}
            </div>
            {open && canManage && (
                <div className="grid md:grid-cols-2 gap-3 mt-3">
                    {inv.due > 0 && (
                        <form className="grid grid-cols-2 gap-2" onSubmit={(e) => { e.preventDefault(); pay.post(`/money/invoices/${inv.id}/pay`, { preserveScroll: true }); }}>
                            <label className="text-sm font-semibold">পরিমাণ (টাকা)<input type="number" step="0.01" min="0.01" value={pay.data.amount} onChange={(e) => pay.setData('amount', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">মাধ্যম<select value={pay.data.method} onChange={(e) => pay.setData('method', e.target.value)}>
                                <option value="cash">নগদ</option><option value="bkash">বিকাশ</option><option value="bank">ব্যাংক</option></select></label>
                            <label className="text-sm font-semibold">তারিখ<input type="date" value={pay.data.paid_at} onChange={(e) => pay.setData('paid_at', e.target.value)} required /></label>
                            <button className="btn btn-gold self-end" disabled={pay.processing}>টাকা নিন</button>
                        </form>
                    )}
                    <form className="grid grid-cols-2 gap-2" onSubmit={(e) => { e.preventDefault(); disc.post(`/money/invoices/${inv.id}/discount`, { preserveScroll: true }); }}>
                        <label className="text-sm font-semibold">মোট ছাড়/মওকুফ (টাকা)<input type="number" step="0.01" min="0" value={disc.data.discount_amount} onChange={(e) => disc.setData('discount_amount', e.target.value)} required /></label>
                        <label className="text-sm font-semibold">কারণ<input value={disc.data.reason} onChange={(e) => disc.setData('reason', e.target.value)} placeholder="যেমন: এতিম ছাত্র" /></label>
                        <button className="btn self-end" disabled={disc.processing}>ছাড় সংরক্ষণ</button>
                    </form>
                </div>
            )}
        </div>
    );
}

export default function Money({ month, structures, invoices, students, payments, ledger, report, defaulters, paidList, canManage }) {
    const structure = useForm({ department: 'hifz', class_name: '', name: 'মাসিক বেতন', amount: '', fund: 'general' });
    const manual = useForm({ student_id: '', title: 'ভর্তি ফি', month, amount: '', fund: 'general' });
    const entry = useForm({ fund: 'general', type: 'income', category: '', amount: '',
        date: todayLocal(), note: '', idempotency_key: newKey('ledger') });
    const [tab, setTab] = useState('all');
    const shown = tab === 'due' ? defaulters : tab === 'paid' ? paidList : invoices;

    return (
        <Layout title="টাকার হিসাব">
            <div className="card mb-4 grid gap-3">
                <label className="text-sm font-semibold max-w-xs">মাস
                    <input type="month" value={month} onChange={(e) => router.get('/money', { month: e.target.value }, { preserveScroll: true })} />
                </label>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-3 text-center">
                    <div><div className="text-2xl font-bold text-emerald-800">{taka(report.collected)}</div><div className="text-sm opacity-70">এই মাসের বিল থেকে আদায়</div></div>
                    <div><div className="text-2xl font-bold text-red-700">{taka(report.due_total)}</div><div className="text-sm opacity-70">এই মাসের বিলের বকেয়া ({defaulters.length} বিল)<br />সর্বমোট বকেয়া {taka(report.due_total_all)}</div></div>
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

            <div className="card mb-4">
                <div className="flex flex-wrap gap-2 mb-2">
                    {[['all', `সব বিল (${invoices.length})`], ['due', `কে দেয়নি / বকেয়াদার (${defaulters.length})`], ['paid', `কে দিয়েছে (${paidList.length})`]].map(([k, label]) => (
                        <button key={k} type="button" onClick={() => setTab(k)}
                            className={`rounded-full px-3 py-1.5 text-sm font-semibold ${tab === k ? 'bg-[#0b4a36] text-white' : 'bg-stone-100'}`}>{label}</button>
                    ))}
                </div>
                {shown.map((inv) => <InvoiceRow key={inv.id} inv={inv} canManage={canManage} />)}
                {shown.length === 0 && <p className="opacity-70 py-3">এই তালিকায় কিছু নেই।</p>}
            </div>

            {canManage && (
                <div className="grid md:grid-cols-2 gap-4 mb-4">
                    <div className="card">
                        <h2 className="font-bold mb-2">ফি কাঠামো (শ্রেণি অনুযায়ী)</h2>
                        {structures.map((s) => (
                            <div key={s.id} className="flex justify-between items-center gap-2 text-sm border-b border-stone-100 py-1.5">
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
                            <button className="btn self-end" disabled={structure.processing}>সংরক্ষণ</button>
                        </form>
                        <button type="button" className="btn btn-gold w-full mt-3"
                            onClick={() => router.post('/money/generate', { month }, { preserveScroll: true })}>
                            {month} মাসের বিল সবার জন্য তৈরি করুন
                        </button>
                        <p className="text-xs opacity-60 mt-1">আবার চাপলেও ডুপ্লিকেট বিল হবে না।</p>
                    </div>

                    <div className="card">
                        <h2 className="font-bold mb-2">একজনের আলাদা বিল (ভর্তি ফি ইত্যাদি)</h2>
                        <form className="grid grid-cols-2 gap-2" onSubmit={(e) => { e.preventDefault(); manual.post('/money/invoices', { preserveScroll: true }); }}>
                            <label className="text-sm font-semibold col-span-2">ছাত্র<select value={manual.data.student_id} onChange={(e) => manual.setData('student_id', e.target.value)} required>
                                <option value="">বাছুন</option>
                                {students.map((s) => <option key={s.id} value={s.id}>{s.name} · {s.admission_no} · {s.class_name}</option>)}</select></label>
                            <label className="text-sm font-semibold">নাম<input value={manual.data.title} onChange={(e) => manual.setData('title', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">পরিমাণ (টাকা)<input type="number" step="0.01" min="0.01" value={manual.data.amount} onChange={(e) => manual.setData('amount', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">মাস<input type="month" value={manual.data.month} onChange={(e) => manual.setData('month', e.target.value)} required /></label>
                            <label className="text-sm font-semibold">ফান্ড<select value={manual.data.fund} onChange={(e) => manual.setData('fund', e.target.value)}>
                                {Object.entries(FUND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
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
                            <button className="btn col-span-2" disabled={entry.processing}>হিসাব যোগ করুন</button>
                        </form>
                    </div>
                </div>
            )}

            <div className="grid md:grid-cols-2 gap-4">
                <div className="card">
                    <h2 className="font-bold mb-2">এই মাসের আদায় (সর্বশেষ ৫০টি, রসিদসহ) <a className="underline text-emerald-800 text-sm" target="_blank" href={`/print/accounts?month=${month}`}>🖨️ মাসিক হিসাব প্রিন্ট</a></h2>
                    {payments.map((p) => (
                        <div key={p.id} className="flex justify-between text-sm border-b border-stone-100 py-1.5">
                            <span>{p.student} · {p.paid_at} · {p.method} · {p.receipt_no} <a className="underline text-emerald-800" target="_blank" href={`/print/receipt/${p.id}`}>🖨️ রসিদ</a></span><b>{taka(p.amount)}</b>
                        </div>
                    ))}
                    {payments.length === 0 && <p className="opacity-70 text-sm">এই মাসে আদায় নেই।</p>}
                </div>
                <div className="card">
                    <h2 className="font-bold mb-2">মাসিক আয়-ব্যয় খাতা (সর্বশেষ ৫০টি)</h2>
                    {ledger.map((e) => (
                        <div key={e.id} className="flex justify-between text-sm border-b border-stone-100 py-1.5">
                            <span>{e.date} · {FUND[e.fund]} · {e.category}{e.note ? ` · ${e.note}` : ''}</span>
                            <b className={e.type === 'income' ? 'text-emerald-700' : 'text-red-700'}>{e.type === 'income' ? '+' : '−'}{taka(e.amount)}</b>
                        </div>
                    ))}
                    {ledger.length === 0 && <p className="opacity-70 text-sm">এই মাসে হিসাব নেই।</p>}
                </div>
            </div>
        </Layout>
    );
}
