import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { bn, bnDate, StudentAvatar } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export const TYPE_LABEL = { sabak: 'সবক', sabqi: 'সবকি', amukhta: 'আমুখতা', subject: 'বিষয়' };
export const QUALITY_LABEL = { excellent: 'চমৎকার', good: 'ভালো', weak: 'দুর্বল', not_done: 'শোনায়নি' };
export const QUALITY_CLASS = {
    excellent: 'bg-emerald-100 text-emerald-900', good: 'bg-teal-100 text-teal-900',
    weak: 'bg-amber-100 text-amber-900', not_done: 'bg-red-100 text-red-900',
};

export function ProgressSummary({ summary }) {
    if (!summary) return null;
    return (
        <div className="flex flex-wrap gap-2 text-sm mt-2">
            {summary.current_para && <span className="rounded-full bg-emerald-100 px-3 py-1">চলমান পারা {bn(summary.current_para)}</span>}
            <span className="rounded-full bg-slate-200 px-3 py-1">এই মাসে {bn(summary.month_days)} দিন · {bn(summary.month_entries)} বার শুনিয়েছে</span>
            <span className="rounded-full bg-slate-200 px-3 py-1">ভুল মোট {bn(summary.month_mistakes)}</span>
            {Object.entries(QUALITY_LABEL).map(([k, label]) => summary.quality_counts?.[k] > 0 && (
                <span key={k} className={`rounded-full px-3 py-1 ${QUALITY_CLASS[k]}`}>{label} {bn(summary.quality_counts[k])}</span>
            ))}
            {(summary.subjects || []).map((s) => (
                <span key={s.subject} className="rounded-full bg-slate-100 px-3 py-1">{s.subject}{s.lesson ? ` · ${s.lesson}` : ''}</span>
            ))}
        </div>
    );
}

export function ProgressList({ entries }) {
    if (!entries?.length) return <p className="opacity-60 text-sm mt-2">এখনো পড়ার রেকর্ড নেই।</p>;
    return (
        <div className="mt-2 grid gap-1 text-sm">
            {entries.map((e) => (
                <div key={e.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-1">
                    <span>{bnDate(e.date)} · <b>{e.type_label}</b> · {e.range}{e.mistakes > 0 ? ` · ভুল ${bn(e.mistakes)}` : ''}{e.note ? ` · ${e.note}` : ''}</span>
                    <span className={`rounded-full px-2.5 py-0.5 font-semibold ${QUALITY_CLASS[e.quality]}`}>{e.quality_label}</span>
                </div>
            ))}
        </div>
    );
}

export default function Progress({ date, filters, classes, students, summary, canManage }) {
    const [selected, setSelected] = useState(students[0]?.id || '');
    const form = useForm({
        student_id: '', date, type: 'sabak', subject: '', lesson: '',
        para: '', page_from: '', page_to: '', ayah_from: '', ayah_to: '',
        quality: 'good', mistakes: 0, note: '',
    });
    const reload = (patch) => router.get('/progress', { date, ...filters, ...patch },
        { preserveState: false, preserveScroll: true });
    const pick = (s, entry) => {
        setSelected(s.id);
        form.setData({
            student_id: s.id, date, type: entry?.type || (s.department === 'hifz' ? 'sabak' : 'subject'),
            subject: entry?.subject || '', lesson: entry?.lesson || '',
            para: entry?.para || '', page_from: entry?.page_from || '', page_to: entry?.page_to || '',
            ayah_from: entry?.ayah_from || '', ayah_to: entry?.ayah_to || '',
            quality: entry?.quality || 'good', mistakes: entry?.mistakes ?? 0, note: entry?.note || '',
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    const submit = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d, student_id: selected,
            subject: d.type === 'subject' ? d.subject : null,
            lesson: d.type === 'subject' ? d.lesson || null : null,
            para: d.type === 'subject' ? null : d.para || null,
            page_from: d.type === 'subject' ? null : d.page_from || null,
            page_to: d.type === 'subject' ? null : d.page_to || null,
            ayah_from: d.type === 'subject' ? null : d.ayah_from || null,
            ayah_to: d.type === 'subject' ? null : d.ayah_to || null,
        }));
        form.post('/progress', { preserveScroll: true });
    };
    const err = (k) => form.errors[k] && <span className="text-red-700 text-xs block">{form.errors[k]}</span>;

    return (
        <Layout title="পড়ার হিসাব">
            <div className="card mb-4 grid gap-3">
                <div className="grid grid-cols-2 gap-3">
                    <label className="text-sm font-semibold">তারিখ
                        <input type="date" value={date} max={new Date().toLocaleDateString('en-CA')}
                            onChange={(e) => e.target.value && reload({ date: e.target.value })} />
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
                </div>
                <div className="flex flex-wrap gap-2 text-sm">
                    <span className="rounded-full bg-emerald-100 px-3 py-1">শুনিয়েছে {bn(summary.entered)} জন</span>
                    <span className="rounded-full bg-slate-200 px-3 py-1">বাকি {bn(summary.remaining)} জন</span>
                </div>
            </div>

            {canManage && students.length > 0 && (
                <form onSubmit={submit} className="card mb-4 grid gap-3">
                    <div className="font-bold">আজকের পড়া লিখুন <span className="text-sm font-normal opacity-60">(একই দিনে আবার লিখলে আগেরটা বদলে যাবে)</span></div>
                    <label className="text-sm font-semibold">ছাত্র
                        <select value={selected} onChange={(e) => { const s = students.find((x) => x.id == e.target.value); if (s) pick(s); }}>
                            {students.map((s) => <option key={s.id} value={s.id}>{s.name} · {DEPT[s.department]} · {s.class_name || ''}</option>)}
                        </select>
                    </label>
                    <div className="grid grid-cols-4 gap-2">
                        {Object.entries(TYPE_LABEL).map(([k, label]) => (
                            <button type="button" key={k} onClick={() => form.setData('type', k)}
                                className={`rounded-xl border px-2 py-2.5 font-semibold min-h-11 ${form.data.type === k ? 'bg-[#0b6b57] text-white border-[#0b6b57]' : 'bg-white border-slate-300'}`}>
                                {label}
                            </button>
                        ))}
                    </div>
                    {form.data.type === 'subject' ? (
                        <div className="grid grid-cols-2 gap-3">
                            <label className="text-sm font-semibold">বিষয়/কিতাব
                                <input value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} placeholder="যেমন: মিশকাত" />{err('subject')}
                            </label>
                            <label className="text-sm font-semibold">পাঠ/অধ্যায়
                                <input value={form.data.lesson} onChange={(e) => form.setData('lesson', e.target.value)} placeholder="যেমন: কিতাবুল ঈমান" />
                            </label>
                        </div>
                    ) : (
                        <div className="grid grid-cols-3 gap-3">
                            <label className="text-sm font-semibold">পারা (১–৩০)
                                <input type="number" min="1" max="30" inputMode="numeric" value={form.data.para}
                                    onChange={(e) => form.setData('para', e.target.value)} />{err('para')}
                            </label>
                            <label className="text-sm font-semibold">পৃষ্ঠা থেকে
                                <input type="number" min="1" max="604" inputMode="numeric" value={form.data.page_from}
                                    onChange={(e) => form.setData('page_from', e.target.value)} />{err('page_from')}
                            </label>
                            <label className="text-sm font-semibold">পৃষ্ঠা পর্যন্ত
                                <input type="number" min="1" max="604" inputMode="numeric" value={form.data.page_to}
                                    onChange={(e) => form.setData('page_to', e.target.value)} />{err('page_to')}
                            </label>
                            <label className="text-sm font-semibold">আয়াত থেকে
                                <input type="number" min="1" max="286" inputMode="numeric" value={form.data.ayah_from}
                                    onChange={(e) => form.setData('ayah_from', e.target.value)} />{err('ayah_from')}
                            </label>
                            <label className="text-sm font-semibold">আয়াত পর্যন্ত
                                <input type="number" min="1" max="286" inputMode="numeric" value={form.data.ayah_to}
                                    onChange={(e) => form.setData('ayah_to', e.target.value)} />{err('ayah_to')}
                            </label>
                        </div>
                    )}
                    <div className="grid grid-cols-4 gap-2">
                        {Object.entries(QUALITY_LABEL).map(([k, label]) => (
                            <button type="button" key={k} onClick={() => form.setData('quality', k)}
                                className={`rounded-xl border px-2 py-2.5 font-semibold min-h-11 ${form.data.quality === k ? 'bg-[#0b6b57] border-[#0b6b57] text-white' : 'bg-white border-slate-300'}`}>
                                {label}
                            </button>
                        ))}
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <label className="text-sm font-semibold">ভুলের সংখ্যা
                            <input type="number" min="0" max="999" inputMode="numeric" value={form.data.mistakes}
                                onChange={(e) => form.setData('mistakes', e.target.value)} />{err('mistakes')}
                        </label>
                        <label className="text-sm font-semibold">নোট
                            <input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="ঐচ্ছিক" />
                        </label>
                    </div>
                    {err('date')}{err('student_id')}
                    <button className="btn min-h-12" disabled={form.processing || !selected}>সংরক্ষণ করুন</button>
                </form>
            )}

            <div className="grid gap-3">
                {students.map((s) => (
                    <div key={s.id} className="card">
                        <div className="flex items-center justify-between gap-2">
                            <StudentAvatar student={s} />
                            <div className="flex-1 min-w-0">
                                <b>{s.name}</b>
                                <div className="text-sm opacity-70">{DEPT[s.department]} · {s.class_name || '-'}{s.roll_no ? ` · রোল ${bn(s.roll_no)}` : ''} · ভর্তি {bn(s.admission_no)}</div>
                            </div>
                            {canManage && <button className="btn btn-gold" onClick={() => pick(s, s.entries[0])}>পড়া লিখুন</button>}
                        </div>
                        {s.entries.length > 0
                            ? <ProgressList entries={s.entries} />
                            : <p className="text-sm opacity-60 mt-2">আজ এখনো শোনায়নি / লেখা হয়নি।</p>}
                    </div>
                ))}
                {students.length === 0 && <p className="opacity-70">এই শ্রেণিতে সক্রিয় ছাত্র নেই।</p>}
            </div>
        </Layout>
    );
}
