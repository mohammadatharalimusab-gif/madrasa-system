import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { bn, bnDate } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };

export function ResultCards({ results }) {
    if (!results?.length) return <p className="opacity-60 text-sm mt-2">প্রকাশিত ফলাফল এখনো নেই।</p>;
    return (
        <div className="grid gap-3 mt-2">
            {results.map((r) => (
                <div key={r.exam_id} className="rounded-xl border border-slate-200 p-3">
                    <div className="flex flex-wrap justify-between gap-2">
                        <b>{r.exam_name} · {r.term} {r.student_id && <a className="font-bold text-[#0b6b57] text-sm" target="_blank" href={`/print/report-card/${r.exam_id}/${r.student_id}`}>🖨️ প্রিন্ট</a>}</b>
                        {!r.is_published && <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-sm font-semibold">অপ্রকাশিত</span>}
                    </div>
                    <div className="mt-2 grid gap-1 text-sm">
                        {r.subjects.map((s) => (
                            <div key={s.subject_id} className="flex justify-between border-b border-slate-100 py-1">
                                <span>{s.subject} (মোট {bn(s.total_marks)})</span>
                                <span className={!s.entered ? 'opacity-50' : s.passed ? 'font-semibold' : 'font-semibold text-red-700'}>
                                    {!s.entered ? 'নম্বর দেওয়া হয়নি' : s.is_absent ? 'অনুপস্থিত' : bn(s.marks)}
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="flex flex-wrap gap-2 text-sm mt-2">
                        <span className="rounded-full bg-emerald-100 px-3 py-1 font-semibold">মোট {bn(r.obtained)}/{bn(r.total_possible)} · {bn(r.percent)}%</span>
                        <span className="rounded-full bg-slate-200 px-3 py-1">গ্রেড {r.grade} · {r.division}</span>
                        {r.position && <span className="rounded-full bg-emerald-100 px-3 py-1 font-semibold">মেধাক্রম {bn(r.position)}</span>}
                        <span className={`rounded-full px-3 py-1 font-semibold ${r.passed ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-900'}`}>
                            {r.complete ? (r.passed ? 'উত্তীর্ণ' : 'অকৃতকার্য') : 'সব বিষয়ের নম্বর বাকি'}
                        </span>
                    </div>
                </div>
            ))}
        </div>
    );
}

function CreateExam({ classes }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: 'প্রথম সাময়িক পরীক্ষা', term: '', department: 'hifz', class_name: '',
        starts_on: '', ends_on: '',
        subjects: [{ name: '', total_marks: 100, pass_marks: '' }],
    });
    const setSubject = (i, key, value) => form.setData('subjects',
        form.data.subjects.map((s, j) => (j === i ? { ...s, [key]: value } : s)));
    if (!open) return (
        <button className="rounded-xl bg-[#0b6b57] text-white font-semibold px-4 py-3 w-full sm:w-auto"
            onClick={() => setOpen(true)}>+ নতুন পরীক্ষা তৈরি</button>
    );
    return (
        <form className="card grid gap-3" onSubmit={(e) => {
            e.preventDefault();
            form.post('/exams', { preserveScroll: true, onSuccess: () => setOpen(false) });
        }}>
            <h2 className="font-bold text-lg">নতুন পরীক্ষা</h2>
            <div className="grid sm:grid-cols-2 gap-3">
                <label className="text-sm font-semibold">পরীক্ষার নাম
                    <input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required /></label>
                <label className="text-sm font-semibold">সেশন/টার্ম
                    <input value={form.data.term} placeholder="যেমন: ২০২৬ প্রথম সাময়িক"
                        onChange={(e) => form.setData('term', e.target.value)} required /></label>
                <label className="text-sm font-semibold">বিভাগ
                    <select value={form.data.department} onChange={(e) => form.setData('department', e.target.value)}>
                        {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </select></label>
                <label className="text-sm font-semibold">শ্রেণি/জামাত (খালি = বিভাগের সবাই)
                    <input list="exam-classes" value={form.data.class_name}
                        onChange={(e) => form.setData('class_name', e.target.value)} />
                    <datalist id="exam-classes">
                        {classes.filter((c) => c.department === form.data.department && c.class_name)
                            .map((c) => <option key={c.class_name} value={c.class_name} />)}
                    </datalist></label>
                <label className="text-sm font-semibold">শুরুর তারিখ
                    <input type="date" value={form.data.starts_on} onChange={(e) => form.setData('starts_on', e.target.value)} /></label>
                <label className="text-sm font-semibold">শেষের তারিখ
                    <input type="date" value={form.data.ends_on} onChange={(e) => form.setData('ends_on', e.target.value)} /></label>
            </div>
            <div className="font-semibold">বিষয়সমূহ</div>
            {form.data.subjects.map((s, i) => (
                <div key={i} className="grid grid-cols-[1fr_90px_90px_auto] gap-2 items-end">
                    <label className="text-sm">বিষয়ের নাম
                        <input value={s.name} placeholder="যেমন: হিফজ / মিশকাত" required
                            onChange={(e) => setSubject(i, 'name', e.target.value)} /></label>
                    <label className="text-sm">মোট নম্বর
                        <input type="number" min="1" max="1000" value={s.total_marks} required
                            onChange={(e) => setSubject(i, 'total_marks', e.target.value)} /></label>
                    <label className="text-sm">পাস নম্বর
                        <input type="number" min="0" value={s.pass_marks} placeholder="৩৩%"
                            onChange={(e) => setSubject(i, 'pass_marks', e.target.value)} /></label>
                    <button type="button" className="rounded-lg bg-red-100 text-red-800 px-3 py-2.5"
                        onClick={() => form.setData('subjects', form.data.subjects.filter((_, j) => j !== i))}
                        disabled={form.data.subjects.length === 1}>বাদ</button>
                </div>
            ))}
            <button type="button" className="rounded-lg bg-slate-200 px-3 py-2 font-semibold"
                onClick={() => form.setData('subjects', [...form.data.subjects, { name: '', total_marks: 100, pass_marks: '' }])}>
                + আরেকটি বিষয়</button>
            {Object.values(form.errors).map((e, i) => <p key={i} className="text-red-700 text-sm">{e}</p>)}
            <div className="flex gap-2">
                <button className="rounded-xl bg-[#0b6b57] text-white font-semibold px-5 py-3" disabled={form.processing}>তৈরি করুন</button>
                <button type="button" className="rounded-xl bg-slate-200 px-5 py-3" onClick={() => setOpen(false)}>বাতিল</button>
            </div>
        </form>
    );
}

function MarksEntry({ detail }) {
    const { exam, subject_id, students } = detail;
    const subject = exam.subjects.find((s) => s.id === subject_id);
    const [rows, setRows] = useState(() => Object.fromEntries(students.map((s) => [s.id, {
        marks: s.marks ?? '', is_absent: s.is_absent,
    }])));
    const [error, setError] = useState('');
    if (!subject) return null;
    const set = (id, patch) => setRows((r) => ({ ...r, [id]: { ...r[id], ...patch } }));
    const submit = () => {
        const marks = students
            .filter((s) => rows[s.id].is_absent || rows[s.id].marks !== '')
            .map((s) => ({
                student_id: s.id,
                marks: rows[s.id].is_absent ? null : Number(rows[s.id].marks),
                is_absent: rows[s.id].is_absent,
            }));
        if (!marks.length) { setError('অন্তত একজনের নম্বর দিন।'); return; }
        router.post(`/exams/${exam.id}/marks`, { exam_subject_id: subject.id, marks }, {
            preserveScroll: true,
            onError: (e) => setError(Object.values(e)[0] || 'সংরক্ষণ হয়নি।'),
        });
    };
    return (
        <div className="card mt-3">
            <h2 className="font-bold text-lg">নম্বর দিন — {subject.name} (মোট {bn(subject.total_marks)}, পাস {bn(subject.pass_marks)})</h2>
            <div className="flex flex-wrap gap-2 mt-2">
                {exam.subjects.map((s) => (
                    <button key={s.id} onClick={() => router.get('/exams', { exam_id: exam.id, subject_id: s.id }, { preserveScroll: true })}
                        className={`rounded-full px-3.5 py-1.5 text-sm font-semibold ${s.id === subject.id ? 'bg-[#0b6b57] text-white' : 'bg-emerald-50 text-[#084c3e]'}`}>
                        {s.name}</button>
                ))}
            </div>
            <div className="grid gap-2 mt-3">
                {students.map((s) => (
                    <div key={s.id} className="flex items-center gap-2 border-b border-slate-100 pb-2">
                        <div className="flex-1 min-w-0">
                            <div className="font-semibold truncate">{s.name}</div>
                            <div className="text-xs opacity-60">{s.roll_no ? `রোল ${bn(s.roll_no)} · ` : ''}ভর্তি {bn(s.admission_no)}{s.entered ? ' · নম্বর দেওয়া আছে' : ''}</div>
                        </div>
                        <input type="number" min="0" max={subject.total_marks} inputMode="numeric"
                            className="!w-24 text-center font-bold" placeholder="নম্বর"
                            value={rows[s.id].marks} disabled={rows[s.id].is_absent}
                            onChange={(e) => set(s.id, { marks: e.target.value })} />
                        <label className="flex items-center gap-1 text-sm shrink-0">
                            <input type="checkbox" className="!w-5 !h-5" checked={rows[s.id].is_absent}
                                onChange={(e) => set(s.id, { is_absent: e.target.checked, marks: e.target.checked ? '' : rows[s.id].marks })} />
                            অনুপস্থিত</label>
                    </div>
                ))}
                {students.length === 0 && <p className="opacity-60">এই বিভাগ/শ্রেণিতে সক্রিয় ছাত্র নেই।</p>}
            </div>
            {error && <p className="text-red-700 text-sm mt-2">{error}</p>}
            <button onClick={submit} className="btn-go sticky bottom-24 md:bottom-4 mt-3 w-full shadow-lg">
                নম্বর সংরক্ষণ করুন</button>
        </div>
    );
}

export default function Exams({ exams, detail, classes, canManage, canPublish }) {
    const [cardStudent, setCardStudent] = useState('');
    const exam = detail?.exam;
    const card = detail?.report_cards.find((c) => String(c.student_id) === String(cardStudent))
        || detail?.report_cards[0];
    return (
        <Layout title="পরীক্ষা ও ফলাফল">
            <div className="grid gap-3">
                {canManage && <CreateExam classes={classes} />}
                {exams.length === 0 && <div className="card opacity-70">এখনো কোনো পরীক্ষা তৈরি হয়নি।</div>}
                {exams.length > 0 && (
                    <label className="text-sm font-semibold">পরীক্ষা বাছুন
                        <select value={exam?.id || ''}
                            onChange={(e) => router.get('/exams', { exam_id: e.target.value }, { preserveScroll: true })}>
                            {exams.map((e) => (
                                <option key={e.id} value={e.id}>
                                    {e.name} · {e.term} · {DEPT[e.department]}{e.class_name ? ` · ${e.class_name}` : ''}
                                    {e.is_published ? ' · প্রকাশিত' : ' · অপ্রকাশিত'}
                                </option>
                            ))}
                        </select></label>
                )}
            </div>
            {exam && (
                <>
                    <div className="card mt-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div className="font-bold text-lg">{exam.name}</div>
                                <div className="text-sm opacity-70">{exam.term} · {DEPT[exam.department]}
                                    {exam.class_name ? ` · ${exam.class_name}` : ''}
                                    {exam.starts_on ? ` · ${bnDate(exam.starts_on)}${exam.ends_on ? ` — ${bnDate(exam.ends_on)}` : ''}` : ''}</div>
                            </div>
                            <span className={`rounded-full px-3 py-1 font-semibold ${exam.is_published ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900'}`}>
                                {exam.is_published ? 'ফলাফল প্রকাশিত' : 'ফলাফল অপ্রকাশিত'}</span>
                        </div>
                        {canPublish ? (
                            <button className="mt-3 w-full sm:w-auto rounded-xl bg-[#0b6b57] text-white font-semibold px-5 py-3"
                                onClick={() => router.post(`/exams/${exam.id}/publish`, { is_published: !exam.is_published }, { preserveScroll: true })}>
                                {exam.is_published ? 'ফলাফল অপ্রকাশিত করুন' : 'ফলাফল প্রকাশ করুন (গার্জিয়ান দেখতে পাবেন)'}
                            </button>
                        ) : <p className="text-sm opacity-60 mt-2">ফলাফল প্রকাশ শুধু মাদ্রাসা প্রধান করতে পারেন।</p>}
                    </div>
                    {canManage && !exam.is_published && <MarksEntry key={`${exam.id}-${detail.subject_id}`} detail={detail} />}
                    {canManage && exam.is_published && (
                        <div className="card mt-3 text-sm opacity-80">
                            ফলাফল প্রকাশিত আছে — নম্বর বদলাতে হলে প্রধানকে আগে ফলাফল অপ্রকাশিত করতে হবে, তারপর নম্বর বদলে আবার প্রকাশ করতে হবে।
                        </div>
                    )}
                    <div className="card mt-3">
                        <h2 className="font-bold text-lg">মেধা তালিকা</h2>
                        {detail.merit.length === 0
                            ? <p className="opacity-60 text-sm mt-1">সব বিষয়ের নম্বর দেওয়া হলে মেধা তালিকা আসবে।</p>
                            : <div className="grid gap-1 mt-2">
                                {detail.merit.map((c) => (
                                    <div key={c.student_id} className="flex flex-wrap justify-between gap-2 border-b border-slate-100 py-1.5">
                                        <span><b>{bn(c.position)}.</b> {c.student_name} <span className="opacity-60 text-sm">({c.roll_no ? `রোল ${bn(c.roll_no)} · ` : ''}ভর্তি {bn(c.admission_no)})</span></span>
                                        <span className="text-sm font-semibold">{bn(c.obtained)}/{bn(c.total_possible)} · {bn(c.percent)}% · {c.grade} · {c.division}
                                            {!c.passed && <span className="text-red-700"> · অকৃতকার্য</span>}</span>
                                    </div>
                                ))}
                            </div>}
                    </div>
                    <div className="card mt-3">
                        <h2 className="font-bold text-lg">রিপোর্ট কার্ড {card && <a className="font-bold text-[#0b6b57] text-sm" target="_blank" href={`/print/report-card/${exam.id}/${card.student_id}`}>🖨️ প্রিন্ট / PDF</a>}</h2>
                        <label className="text-sm font-semibold block mt-2 max-w-sm">ছাত্র বাছুন
                            <select value={card?.student_id || ''} onChange={(e) => setCardStudent(e.target.value)}>
                                {detail.report_cards.map((c) => (
                                    <option key={c.student_id} value={c.student_id}>{c.student_name} ({c.roll_no ? `রোল ${bn(c.roll_no)}` : `ভর্তি ${bn(c.admission_no)}`})</option>
                                ))}
                            </select></label>
                        {card && <ResultCards results={[{ ...card, exam_id: exam.id, exam_name: exam.name, term: exam.term, is_published: exam.is_published }]} />}
                    </div>
                </>
            )}
        </Layout>
    );
}
