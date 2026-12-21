import Layout from '../Layouts/Layout';
import { AttendanceSummary, STATUS_CLASS, STATUS_LABEL } from './Guardian';
import { router, useForm } from '@inertiajs/react';
import { ProgressList, ProgressSummary } from './Progress';
import { ResultCards } from './Exams';
import { bn, bnDate, Icon, StudentAvatar } from '../Components/ui';
import { useState } from 'react';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export default function StudentShow({ student, month, attendanceSummary, recentAttendance, progressSummary, recentProgress, examResults, canManage, guardians = [] }) {
    const photoForm = useForm({ photo: null });
    const [editing, setEditing] = useState(false);
    const editForm = useForm({
        name: student.name, admission_no: student.admission_no, roll_no: student.roll_no || '',
        department: student.department, class_name: student.class_name || '',
        guardian_user_id: student.guardian_user_id || '', status: student.status || 'active',
    });
    return <Layout title={student.name} bare>
        <div className="card ribbon-card">
            <span className="ribbon">{DEPT[student.department] || student.department}</span>
            <div className="flex items-center gap-4">
                <StudentAvatar student={student} size="h-24 w-24" text="text-4xl" />
                <div className="min-w-0 flex-1">
                    <h1 className="truncate text-2xl font-extrabold">{student.name}</h1>
                    <div className="text-sm font-semibold text-slate-500">
                        ভর্তি নম্বর {bn(student.admission_no)}{student.roll_no ? ` · রোল ${bn(student.roll_no)}` : ''} · শ্রেণি {student.class_name || '-'}{student.status !== 'active' ? ' · নিষ্ক্রিয়' : ''}
                    </div>
                    {canManage && (
                        <label className="btn-outline mt-2.5 cursor-pointer !min-h-9 !px-3 text-sm">
                            {student.photo_url ? 'ছবি বদলান' : 'ছবি যোগ করুন'}
                            <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden"
                                onChange={(e) => {
                                    const f = e.target.files[0];
                                    if (!f) return;
                                    photoForm.setData('photo', f);
                                    photoForm.post(`/students/${student.id}/photo`, { forceFormData: true, preserveScroll: true });
                                }} />
                        </label>
                    )}
                    {photoForm.errors.photo && <p className="mt-1 text-sm font-semibold text-red-600">{photoForm.errors.photo}</p>}
                    {canManage && (
                        <button type="button" className="btn-outline ml-2 mt-2.5 !min-h-9 !px-3 text-sm"
                            onClick={() => setEditing(!editing)}>{editing ? 'বন্ধ করুন' : 'তথ্য বদলান'}</button>
                    )}
                </div>
            </div>
        </div>
        {canManage && editing && (
            <form className="card mt-3 grid gap-3" onSubmit={(e) => {
                e.preventDefault();
                editForm.post(`/students/${student.id}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
            }}>
                <h2 className="font-extrabold">ছাত্রের তথ্য বদলান</h2>
                <div className="grid gap-3 md:grid-cols-2">
                    <label className="text-sm font-semibold">নাম<input value={editForm.data.name} onChange={(e) => editForm.setData('name', e.target.value)} required /></label>
                    <label className="text-sm font-semibold">ভর্তি নম্বর<input value={editForm.data.admission_no} onChange={(e) => editForm.setData('admission_no', e.target.value)} required /></label>
                    <label className="text-sm font-semibold">রোল নম্বর<input value={editForm.data.roll_no} onChange={(e) => editForm.setData('roll_no', e.target.value)} /></label>
                    <label className="text-sm font-semibold">বিভাগ
                        <select value={editForm.data.department} onChange={(e) => editForm.setData('department', e.target.value)}>
                            {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select></label>
                    <label className="text-sm font-semibold">শ্রেণি/জামাত<input value={editForm.data.class_name} onChange={(e) => editForm.setData('class_name', e.target.value)} /></label>
                    <label className="text-sm font-semibold">গার্জিয়ান
                        <select value={editForm.data.guardian_user_id} onChange={(e) => editForm.setData('guardian_user_id', e.target.value)}>
                            <option value="">গার্জিয়ান নেই</option>
                            {guardians.map((g) => <option key={g.id} value={g.id}>{g.name}{g.phone ? ` · ${bn(g.phone)}` : ''}</option>)}
                        </select></label>
                    <label className="text-sm font-semibold">অবস্থা
                        <select value={editForm.data.status} onChange={(e) => editForm.setData('status', e.target.value)}>
                            <option value="active">সক্রিয় (পড়ছে)</option>
                            <option value="inactive">নিষ্ক্রিয় (চলে গেছে)</option>
                        </select></label>
                </div>
                {Object.values(editForm.errors).map((e, i) => <p key={i} className="text-sm font-semibold text-red-600">{e}</p>)}
                <button className="btn-go" disabled={editForm.processing}>সংরক্ষণ করুন</button>
            </form>
        )}
        <div className="card mt-3">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <h2 className="flex items-center gap-2 font-extrabold"><span className="text-[#0b6b57]"><Icon name="attendance" className="h-5 w-5" /></span>হাজিরা</h2>
                <label className="text-sm font-bold">মাস
                    <input type="month" value={month} className="!w-auto"
                        onChange={(e) => e.target.value && router.get(`/students/${student.id}`, { month: e.target.value }, { preserveScroll: true })} />
                </label>
            </div>
            <AttendanceSummary summary={attendanceSummary} />
            <div className="mt-3 grid gap-1 text-sm">
                {recentAttendance.map((a) => (
                    <div key={a.date} className="flex justify-between border-b border-emerald-50 py-1.5">
                        <span>{bnDate(a.date)}{a.note ? ` · ${a.note}` : ''}</span>
                        <span className={`chip !py-0.5 ${STATUS_CLASS[a.status]}`}>{STATUS_LABEL[a.status]}</span>
                    </div>
                ))}
                {recentAttendance.length === 0 && <p className="text-slate-500">এখনো হাজিরার রেকর্ড নেই।</p>}
            </div>
        </div>
        <div className="card mt-3">
            <h2 className="flex items-center gap-2 font-extrabold"><span className="text-[#0b6b57]"><Icon name="book" className="h-5 w-5" /></span>পড়ার অগ্রগতি</h2>
            <ProgressSummary summary={progressSummary} />
            <ProgressList entries={recentProgress} />
        </div>
        <div className="card mt-3">
            <h2 className="flex items-center gap-2 font-extrabold"><span className="text-[#0b6b57]"><Icon name="exam" className="h-5 w-5" /></span>পরীক্ষার ফলাফল</h2>
            <ResultCards results={examResults} />
        </div>
    </Layout>;
}
