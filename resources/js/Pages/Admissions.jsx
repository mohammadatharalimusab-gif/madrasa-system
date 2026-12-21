import Layout from '../Layouts/Layout';
import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ADMISSION_STAGE, bn, Icon, StudentAvatar, taka } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
const TABS = [
    ['', 'সব'],
    ['submitted', 'আবেদন জমা'],
    ['awaiting_payment', 'টাকা বাকি'],
    ['paid', 'টাকা দেওয়া'],
    ['final', 'ছাত্র যোগ হয়েছে'],
    ['rejected', 'বাতিল'],
];

export default function Admissions({ applications, counts, q, canManage }) {
    const [stage, setStage] = useState('');
    const [showForm, setShowForm] = useState(false);
    const [preview, setPreview] = useState(null);
    const { data, setData, post, processing, reset, errors } = useForm({
        name: '', date_of_birth: '', department: 'hifz', class_name: '',
        guardian_name: '', guardian_phone: '', guardian_email: '', address: '',
        previous_madrasa: '', previous_class: '', photo: null,
    });
    const shown = stage ? applications.filter((a) => a.stage === stage) : applications;
    const boxes = [
        ['submitted', 'আবেদন জমা', 'bg-slate-50 text-slate-700'],
        ['awaiting_payment', 'টাকা বাকি', 'bg-amber-50 text-amber-900'],
        ['paid', 'টাকা দেওয়া', 'bg-emerald-50 text-emerald-900'],
        ['final', 'ছাত্র যোগ হয়েছে', 'bg-emerald-50 text-emerald-900'],
    ];
    return (
        <Layout title="ভর্তি">
            <div className="mb-4 grid grid-cols-4 gap-2">
                {boxes.map(([key, label, cls]) => (
                    <button key={key} type="button" onClick={() => setStage(stage === key ? '' : key)}
                        className={`rounded-3xl p-3 text-center transition active:scale-95 ${cls} ${stage === key ? 'ring-2 ring-[#0b6b57]' : ''}`}>
                        <span className="block text-2xl font-extrabold">{bn(counts[key] ?? 0)}</span>
                        <span className="block text-[12px] font-bold leading-tight">{label}</span>
                    </button>
                ))}
            </div>

            {canManage && !showForm && (
                <button type="button" className="btn-go mb-4 w-full" onClick={() => setShowForm(true)}>
                    নতুন ভর্তির আবেদন
                </button>
            )}
            {canManage && showForm && (
                <form className="card mb-4 grid gap-3" onSubmit={(e) => {
                    e.preventDefault();
                    post('/admissions', { forceFormData: true });
                }}>
                    <h2 className="font-extrabold">নতুন ভর্তির আবেদন</h2>
                    <div className="flex items-center gap-4">
                        {preview
                            ? <img src={preview} alt="" className="h-20 w-20 rounded-full border-2 border-emerald-300 object-cover" />
                            : <span className="grid h-20 w-20 place-items-center rounded-full bg-emerald-100 text-[#0b6b57]"><Icon name="profile" className="h-10 w-10" /></span>}
                        <label className="btn-outline cursor-pointer">
                            ছবি বাছুন
                            <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden"
                                onChange={(e) => {
                                    const f = e.target.files[0] || null;
                                    setData('photo', f);
                                    setPreview(f ? URL.createObjectURL(f) : null);
                                }} />
                        </label>
                        <span className="text-sm text-slate-500">ছবি ঐচ্ছিক, সর্বোচ্চ ২ MB</span>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2">
                        <label className="grid gap-1 text-sm font-bold">ছাত্রের নাম
                            <input value={data.name} onChange={(e) => setData('name', e.target.value)} required /></label>
                        <label className="grid gap-1 text-sm font-bold">জন্ম তারিখ
                            <input type="date" value={data.date_of_birth} onChange={(e) => setData('date_of_birth', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm font-bold">বিভাগ
                            <select value={data.department} onChange={(e) => setData('department', e.target.value)}>
                                {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </select></label>
                        <label className="grid gap-1 text-sm font-bold">শ্রেণি/জামাত
                            <input value={data.class_name} onChange={(e) => setData('class_name', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm font-bold">অভিভাবকের নাম
                            <input value={data.guardian_name} onChange={(e) => setData('guardian_name', e.target.value)} required /></label>
                        <label className="grid gap-1 text-sm font-bold">অভিভাবকের মোবাইল
                            <input inputMode="tel" value={data.guardian_phone} onChange={(e) => setData('guardian_phone', e.target.value)} required /></label>
                        <label className="grid gap-1 text-sm font-bold">অভিভাবকের ইমেইল (লগইনের জন্য)
                            <input type="email" value={data.guardian_email} onChange={(e) => setData('guardian_email', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm font-bold">ঠিকানা
                            <input value={data.address} onChange={(e) => setData('address', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm font-bold">আগের মাদ্রাসা (যদি থাকে)
                            <input value={data.previous_madrasa} onChange={(e) => setData('previous_madrasa', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm font-bold">আগের শ্রেণি
                            <input value={data.previous_class} onChange={(e) => setData('previous_class', e.target.value)} /></label>
                    </div>
                    {Object.values(errors).map((e, i) => <p key={i} className="text-sm font-semibold text-red-600">{e}</p>)}
                    <button className="btn-go" disabled={processing}>{processing ? 'জমা হচ্ছে…' : 'আবেদন জমা দিন'}</button>
                    <button type="button" className="btn-outline" onClick={() => { setShowForm(false); reset(); setPreview(null); }}>বন্ধ করুন</button>
                </form>
            )}

            <form className="relative mb-3" onSubmit={(e) => {
                e.preventDefault();
                router.get('/admissions', { q: new FormData(e.target).get('q') }, { preserveScroll: true });
            }}>
                <input name="q" defaultValue={q || ''} placeholder="নাম, অভিভাবকের নাম বা মোবাইল খুঁজুন"
                    className="!rounded-2xl !border-0 !bg-[#f2f6f4] !py-3 !pr-11" />
                <button type="submit" aria-label="খুঁজুন" className="absolute right-2 top-1/2 -translate-y-1/2 p-1.5 text-slate-600">
                    <Icon name="search" className="h-6 w-6" />
                </button>
            </form>
            <div className="no-scrollbar -mx-4 mb-3 flex gap-5 overflow-x-auto px-4">
                {TABS.map(([k, v]) => (
                    <button key={k} type="button" onClick={() => setStage(k)}
                        className={`shrink-0 border-b-[3px] pb-1.5 text-[15px] font-bold ${stage === k ? 'border-[#0b6b57] text-[#0b6b57]' : 'border-transparent text-slate-500'}`}>
                        {v}{k ? ` ${bn(counts[k] ?? 0)}` : ''}
                    </button>
                ))}
            </div>
            <div className="grid gap-3 md:grid-cols-2">
                {shown.map((a) => (
                    <Link key={a.id} href={`/admissions/${a.id}`} className="card ribbon-card flex items-center gap-3 !p-4">
                        <span className={`ribbon ${ADMISSION_STAGE[a.stage][2]}`}>{ADMISSION_STAGE[a.stage][0]}</span>
                        <StudentAvatar student={a} size="h-14 w-14" text="text-xl" />
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-extrabold">{a.name}</span>
                            <span className="block truncate text-sm text-slate-500">
                                {DEPT[a.department]} বিভাগ{a.class_name && !a.class_name.includes(DEPT[a.department]) ? ` · ${a.class_name}` : ''} · অভিভাবক {a.guardian_name} · {bn(a.guardian_phone)}
                            </span>
                            {a.fee_amount !== null && (
                                <span className="block text-sm font-semibold">
                                    ভর্তি ফি {taka(a.fee_amount)} · দেওয়া {taka(a.paid)}
                                    {a.due > 0 && <span className="text-red-600"> · বাকি {taka(a.due)}</span>}
                                </span>
                            )}
                            {a.admission_no && <span className="block text-sm font-semibold text-emerald-700">দাখিলা {bn(a.admission_no)}{a.roll_no ? ` · রোল ${bn(a.roll_no)}` : ''}</span>}
                        </span>
                        <span className="text-slate-300">›</span>
                    </Link>
                ))}
                {shown.length === 0 && <p className="card font-semibold text-slate-500">এই ধাপে কোনো আবেদন নেই।</p>}
            </div>
        </Layout>
    );
}
