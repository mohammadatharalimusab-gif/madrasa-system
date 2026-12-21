import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { bn, StudentAvatar } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
const STATUS = [
    ['present', 'উপস্থিত', 'bg-emerald-600 text-white border-emerald-600'],
    ['absent', 'অনুপস্থিত', 'bg-red-600 text-white border-red-600'],
    ['late', 'দেরি', 'bg-amber-500 text-white border-amber-500'],
    ['leave', 'ছুটি', 'bg-sky-600 text-white border-sky-600'],
];

export default function Attendance({ date, filters, classes, students, summary, canManage }) {
    const [marks, setMarks] = useState(() => Object.fromEntries(
        students.map((s) => [s.id, { student_id: s.id, status: s.status || '', note: s.note || '' }])));
    const { post, processing, transform } = useForm({});
    const marked = Object.values(marks).filter((m) => m.status).length;

    const reload = (patch) => router.get('/attendance', { date, ...filters, ...patch },
        { preserveState: false, preserveScroll: true });
    const setStatus = (id, status) => setMarks((m) => ({ ...m, [id]: { ...m[id], status } }));
    const allPresent = () => setMarks((m) => Object.fromEntries(
        Object.entries(m).map(([id, v]) => [id, { ...v, status: 'present' }])));
    const save = (e) => {
        e.preventDefault();
        transform(() => ({ date, marks: Object.values(marks).filter((m) => m.status) }));
        post('/attendance', { preserveScroll: true });
    };

    return (
        <Layout title="হাজিরা"><div className="mb-3"><a className="font-bold text-[#0b6b57] font-semibold" target="_blank" href={`/print/attendance?month=${date.slice(0,7)}&department=${filters.department}&class_name=${encodeURIComponent(filters.class_name)}`}>মাসিক হাজিরা রিপোর্ট প্রিন্ট</a></div>
            <div className="card mb-4 grid gap-3">
                <div className="grid grid-cols-2 md:grid-cols-3 gap-3">
                    <label className="text-sm font-semibold">তারিখ
                        <input type="date" value={date} max={new Date().toLocaleDateString('en-CA')} onChange={(e) => e.target.value && reload({ date: e.target.value })} />
                    </label>
                    <label className="text-sm font-semibold">শ্রেণি/জামাত
                        <select value={`${filters.department}|${filters.class_name}`}
                            onChange={(e) => { const [department, class_name] = e.target.value.split('|'); reload({ department, class_name }); }}>
                            <option value="|">সব শ্রেণি</option>
                            {classes.map((c, i) => (
                                <option key={i} value={`${c.department}|${c.class_name || ''}`}>
                                    {DEPT[c.department]} · {c.class_name || 'শ্রেণি নেই'}
                                </option>
                            ))}
                        </select>
                    </label>
                    {canManage && students.length > 0 && (
                        <button type="button" className="btn btn-gold self-end" onClick={allPresent}>সবাই উপস্থিত</button>
                    )}
                </div>
                <div className="flex flex-wrap gap-2 text-sm">
                    <span className="rounded-full bg-emerald-100 px-3 py-1">উপস্থিত {bn(summary.present)}</span>
                    <span className="rounded-full bg-red-100 px-3 py-1">অনুপস্থিত {bn(summary.absent)}</span>
                    <span className="rounded-full bg-amber-100 px-3 py-1">দেরি {bn(summary.late)}</span>
                    <span className="rounded-full bg-slate-100 px-3 py-1">ছুটি {bn(summary.leave)}</span>
                    <span className="rounded-full bg-slate-200 px-3 py-1">বাকি {bn(summary.unmarked)}</span>
                </div>
            </div>

            <form onSubmit={save} className="grid gap-2 pb-20">
                {students.map((s) => (
                    <div key={s.id} className="card">
                        <div className="flex items-center gap-3 mb-3">
                            <StudentAvatar student={s} />
                            <div className="flex-1 min-w-0">
                                <div className="font-semibold truncate">{s.name}</div>
                                <div className="text-sm opacity-70">{DEPT[s.department]} · {s.class_name || ''}{s.roll_no ? ` · রোল ${bn(s.roll_no)}` : ''} · ভর্তি {bn(s.admission_no)}</div>
                            </div>
                        </div>
                        <div className="grid grid-cols-4 gap-1.5">
                            {STATUS.map(([value, label, active]) => (
                                <button key={value} type="button" disabled={!canManage}
                                    onClick={() => setStatus(s.id, value)}
                                    className={`rounded-xl border px-1 py-2.5 text-sm font-semibold transition active:scale-95 ${marks[s.id]?.status === value ? active : 'bg-white border-emerald-200'}`}>
                                    {label}
                                </button>
                            ))}
                        </div>
                        {marks[s.id]?.status && marks[s.id].status !== 'present' && (
                            <input className="mt-2" placeholder="কারণ/নোট (ঐচ্ছিক)" value={marks[s.id].note}
                                onChange={(e) => setMarks((m) => ({ ...m, [s.id]: { ...m[s.id], note: e.target.value } }))} />
                        )}
                    </div>
                ))}
                {students.length === 0 && <p className="opacity-70">এই শ্রেণিতে কোনো ছাত্র নেই।</p>}
                {canManage && students.length > 0 && (
                    <div className="fixed bottom-24 md:bottom-4 inset-x-4 max-w-5xl mx-auto">
                        <button className="btn-go w-full shadow-lg" disabled={processing || marked === 0}>
                            {processing ? 'সংরক্ষণ হচ্ছে…' : `হাজিরা সংরক্ষণ করুন (${bn(marked)}/${bn(students.length)})`}
                        </button>
                    </div>
                )}
            </form>
        </Layout>
    );
}
