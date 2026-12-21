import Layout from '../Layouts/Layout';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ADMISSION_STAGE, bn, bnDate, Icon, StudentAvatar, taka } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
const METHOD = { cash: 'নগদ', bkash: 'বিকাশ', bank: 'ব্যাংক' };
const todayLocal = () => { const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const newKey = (prefix) => `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

function Steps({ a }) {
    const steps = [
        ['আবেদন জমা', true],
        ['প্রাথমিক অনুমোদন', ['primary_approved', 'final_approved'].includes(a.status)],
        [a.fee_amount > 0 && a.due > 0 && a.paid > 0 ? 'টাকা আংশিক দেওয়া' : 'টাকা পরিশোধ',
            a.status === 'final_approved' || (a.fee_amount !== null && a.due === 0) || a.paid > 0],
        ['চূড়ান্ত অনুমোদন', a.status === 'final_approved'],
    ];
    if (a.status === 'rejected') {
        return <div className="rounded-2xl bg-red-50 px-4 py-3 font-bold text-red-700">
            আবেদন বাতিল{a.reject_reason ? ` — ${a.reject_reason}` : ''}</div>;
    }
    return (
        <div className="flex items-start">
            {steps.map(([label, done], i) => (
                <div key={label} className="flex flex-1 items-start last:flex-none">
                    <div className="flex w-16 flex-col items-center text-center">
                        <span className={`grid h-9 w-9 place-items-center rounded-full border-2 font-extrabold ${
                            done ? 'border-[#0b6b57] bg-[#0b6b57] text-white' : 'border-emerald-200 bg-white text-slate-400'}`}>
                            {done ? <Icon name="check" className="h-5 w-5" /> : bn(i + 1)}
                        </span>
                        <span className={`mt-1 text-[12px] font-bold leading-tight ${done ? 'text-emerald-700' : 'text-slate-500'}`}>{label}</span>
                    </div>
                    {i < steps.length - 1 && <span className={`mt-4 h-0.5 flex-1 ${steps[i + 1][1] ? 'bg-[#0b6b57]' : 'bg-emerald-100'}`} />}
                </div>
            ))}
        </div>
    );
}

export default function AdmissionShow({ application: a, suggestedFee, suggestedDakhila, canApprove, canPay }) {
    const primary = useForm({ fee_amount: suggestedFee !== null && suggestedFee !== undefined ? suggestedFee / 100 : '' });
    const reject = useForm({ reason: '' });
    const [showReject, setShowReject] = useState(false);
    const pay = useForm({ amount: a.due > 0 ? a.due / 100 : '', method: 'cash',
        paid_at: todayLocal(), idempotency_key: newKey(`adm${a.id}`) });
    const [showPass, setShowPass] = useState(false);
    const final = useForm({ admission_no: suggestedDakhila || '', roll_no: '',
        guardian_email: a.guardian_email || '', guardian_password: '' });

    return (
        <Layout title="ভর্তির আবেদন">
            <Link href="/admissions" className="mb-3 inline-block font-bold text-[#0b6b57]">‹ সব আবেদন</Link>
            <div className="card ribbon-card mb-4">
                <span className={`ribbon ${ADMISSION_STAGE[a.stage][2]}`}>{ADMISSION_STAGE[a.stage][0]}</span>
                <div className="flex items-center gap-4">
                    <StudentAvatar student={a} size="h-20 w-20" text="text-3xl" />
                    <div className="min-w-0 flex-1">
                        <div className="truncate text-2xl font-extrabold">{a.name}</div>
                        <div className="text-sm font-semibold text-slate-500">
                            {DEPT[a.department]} বিভাগ{a.class_name && !a.class_name.includes(DEPT[a.department]) ? ` · ${a.class_name}` : ''}
                            {a.date_of_birth ? ` · জন্ম ${bnDate(a.date_of_birth)}` : ''}
                        </div>
                        {a.admission_no && <div className="font-bold text-emerald-700">দাখিলা {bn(a.admission_no)}{a.roll_no ? ` · রোল ${bn(a.roll_no)}` : ''}</div>}
                    </div>
                </div>
                <div className="mt-4"><Steps a={a} /></div>
                <dl className="mt-4 grid gap-2 text-[15px] md:grid-cols-2">
                    <div><dt className="text-sm font-bold text-slate-500">অভিভাবক</dt><dd className="font-semibold">{a.guardian_name} · {bn(a.guardian_phone)}</dd></div>
                    {a.guardian_email && <div><dt className="text-sm font-bold text-slate-500">অভিভাবকের ইমেইল</dt><dd className="font-semibold">{a.guardian_email}</dd></div>}
                    {a.address && <div><dt className="text-sm font-bold text-slate-500">ঠিকানা</dt><dd className="font-semibold">{a.address}</dd></div>}
                    {a.previous_madrasa && <div><dt className="text-sm font-bold text-slate-500">আগের মাদ্রাসা</dt>
                        <dd className="font-semibold">{a.previous_madrasa}{a.previous_class ? ` · ${a.previous_class}` : ''}</dd></div>}
                    <div><dt className="text-sm font-bold text-slate-500">আবেদনের তারিখ</dt><dd className="font-semibold">{bnDate(a.created_at)}</dd></div>
                </dl>
                {a.fee_amount !== null && (
                    <div className="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div className="rounded-2xl bg-[#f2f6f4] p-3"><div className="text-sm font-bold text-slate-500">ভর্তি ফি</div>
                            <div className="text-lg font-extrabold">{taka(a.fee_amount)}</div></div>
                        <div className="rounded-2xl bg-emerald-50 p-3"><div className="text-sm font-bold text-slate-500">দেওয়া হয়েছে</div>
                            <div className="text-lg font-extrabold text-emerald-700">{taka(a.paid)}</div></div>
                        <div className="rounded-2xl bg-red-50 p-3"><div className="text-sm font-bold text-slate-500">বাকি</div>
                            <div className="text-lg font-extrabold text-red-600">{taka(a.due)}</div></div>
                    </div>
                )}
                {a.payments.length > 0 && (
                    <div className="mt-4 grid gap-2">
                        <h3 className="font-extrabold">টাকা দেওয়ার হিসাব</h3>
                        {a.payments.map((p) => (
                            <div key={p.id} className="flex items-center justify-between rounded-2xl bg-[#f2f6f4] px-4 py-2.5 font-semibold">
                                <span>{taka(p.amount)} · {METHOD[p.method]}</span>
                                <span className="text-sm text-slate-500">{bnDate(p.paid_at)} · রসিদ {bn(p.receipt_no)}</span>
                            </div>
                        ))}
                    </div>
                )}
                {a.student_id && (
                    <Link href={`/students/${a.student_id}`} className="btn-go mt-4 w-full">ছাত্রের প্রোফাইল দেখুন</Link>
                )}
            </div>

            {a.status === 'submitted' && canApprove && (
                <form className="card mb-4 grid gap-3" onSubmit={(e) => {
                    e.preventDefault(); primary.post(`/admissions/${a.id}/primary-approve`, { preserveScroll: true });
                }}>
                    <h2 className="font-extrabold">প্রাথমিক অনুমোদন</h2>
                    <p className="text-sm text-slate-500">অনুমোদন দিলে ভর্তি ফি ঠিক হবে, তারপর টাকা পরিশোধ করতে হবে।
                        {suggestedFee ? ` ফি সেটিংস থেকে প্রস্তাবিত ${taka(suggestedFee)}।` : ' ফি সেটিংসে ভর্তি ফি নেই, এখানে লিখুন (০-ও দেওয়া যাবে)।'}</p>
                    <label className="grid gap-1 text-sm font-bold">ভর্তি ফি (টাকা)
                        <input inputMode="decimal" value={primary.data.fee_amount}
                            onChange={(e) => primary.setData('fee_amount', e.target.value)} required /></label>
                    {Object.values(primary.errors).map((e, i) => <p key={i} className="text-sm font-semibold text-red-600">{e}</p>)}
                    <button className="btn-go" disabled={primary.processing}>প্রাথমিক অনুমোদন দিন</button>
                    {!showReject
                        ? <button type="button" className="btn-outline !border-red-400 !text-red-500" onClick={() => setShowReject(true)}>আবেদন বাতিল করুন</button>
                        : (
                            <div className="grid gap-2">
                                <input placeholder="বাতিলের কারণ (ঐচ্ছিক)" value={reject.data.reason}
                                    onChange={(e) => reject.setData('reason', e.target.value)} />
                                <button type="button" disabled={reject.processing}
                                    className="btn-outline !border-red-400 !text-red-500"
                                    onClick={() => reject.post(`/admissions/${a.id}/reject`, { preserveScroll: true })}>
                                    নিশ্চিত বাতিল করুন</button>
                            </div>
                        )}
                </form>
            )}

            {a.status === 'primary_approved' && a.due > 0 && canPay && (
                <form className="card mb-4 grid gap-3" onSubmit={(e) => {
                    e.preventDefault();
                    pay.post(`/admissions/${a.id}/pay`, { preserveScroll: true,
                        onSuccess: () => pay.setData('idempotency_key', newKey(`adm${a.id}`)) });
                }}>
                    <h2 className="font-extrabold">ভর্তি ফি নিন</h2>
                    <div className="grid gap-3 md:grid-cols-3">
                        <label className="grid gap-1 text-sm font-bold">টাকার পরিমাণ
                            <input inputMode="decimal" value={pay.data.amount}
                                onChange={(e) => pay.setData('amount', e.target.value)} required /></label>
                        <label className="grid gap-1 text-sm font-bold">কীভাবে দিলেন
                            <select value={pay.data.method} onChange={(e) => pay.setData('method', e.target.value)}>
                                {Object.entries(METHOD).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </select></label>
                        <label className="grid gap-1 text-sm font-bold">তারিখ
                            <input type="date" value={pay.data.paid_at}
                                onChange={(e) => pay.setData('paid_at', e.target.value)} required /></label>
                    </div>
                    <p className="text-sm text-slate-500">আংশিক দিলেও চলবে, বাকিটা ছাত্রের বকেয়া থাকবে।</p>
                    {Object.values(pay.errors).map((e, i) => <p key={i} className="text-sm font-semibold text-red-600">{e}</p>)}
                    <button className="btn-go" disabled={pay.processing}>টাকা নিলাম</button>
                </form>
            )}
            {a.status === 'primary_approved' && a.due > 0 && !canPay && (
                <p className="card mb-4 font-semibold text-slate-500">টাকা কোষাধ্যক্ষ বা প্রধান নেবেন। টাকা দেওয়ার পর চূড়ান্ত অনুমোদন হবে।</p>
            )}

            {a.status === 'primary_approved' && canApprove && (
                <form className="card mb-4 grid gap-3" onSubmit={(e) => {
                    e.preventDefault(); final.post(`/admissions/${a.id}/final-approve`, { preserveScroll: true });
                }}>
                    <h2 className="font-extrabold">চূড়ান্ত অনুমোদন</h2>
                    {!a.ready_for_final && (
                        <p className="rounded-2xl bg-amber-50 px-4 py-3 font-bold text-amber-900">
                            টাকা পরিশোধের আগে চূড়ান্ত অনুমোদন দেওয়া যাবে না।</p>
                    )}
                    <div className="grid gap-3 md:grid-cols-2">
                        <label className="grid gap-1 text-sm font-bold">দাখিলা নম্বর
                            <input value={final.data.admission_no}
                                onChange={(e) => final.setData('admission_no', e.target.value)} required /></label>
                        <label className="grid gap-1 text-sm font-bold">রোল নম্বর
                            <input value={final.data.roll_no}
                                onChange={(e) => final.setData('roll_no', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm font-bold">অভিভাবকের ইমেইল (লগইন)
                            <input type="email" value={final.data.guardian_email}
                                onChange={(e) => final.setData('guardian_email', e.target.value)} required /></label>
                        <label className="grid gap-1 text-sm font-bold">অভিভাবকের পাসওয়ার্ড (নতুন অ্যাকাউন্ট হলে)
                            <span className="relative block">
                                <input type={showPass ? 'text' : 'password'} value={final.data.guardian_password}
                                    onChange={(e) => final.setData('guardian_password', e.target.value)}
                                    className="!pr-11" autoComplete="new-password" />
                                <button type="button" aria-label="পাসওয়ার্ড দেখুন" onClick={() => setShowPass(!showPass)}
                                    className="absolute right-2 top-1/2 -translate-y-1/2 p-1.5 text-slate-500">
                                    <Icon name={showPass ? 'eyeOff' : 'eye'} className="h-6 w-6" />
                                </button>
                            </span></label>
                    </div>
                    <p className="text-sm text-slate-500">চূড়ান্ত অনুমোদন দিলে ছাত্র তালিকায় যোগ হবে আর অভিভাবক লগইন করে সন্তানকে দেখতে পারবেন।</p>
                    {Object.values(final.errors).map((e, i) => <p key={i} className="text-sm font-semibold text-red-600">{e}</p>)}
                    <button className="btn-go" disabled={final.processing || !a.ready_for_final}>
                        চূড়ান্ত অনুমোদন দিয়ে ছাত্র যোগ করুন</button>
                </form>
            )}
        </Layout>
    );
}
