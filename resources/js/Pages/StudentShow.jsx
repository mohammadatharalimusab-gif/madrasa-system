import Layout from '../Layouts/Layout';
import { AttendanceSummary, STATUS_CLASS, STATUS_LABEL } from './Guardian';
import { router } from '@inertiajs/react';
import { ProgressList, ProgressSummary } from './Progress';
import { ResultCards } from './Exams';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export default function StudentShow({ student, month, attendanceSummary, recentAttendance, progressSummary, recentProgress, examResults }) {
    return <Layout title={student.name}>
        <div className="card">
            <p>ভর্তি নম্বর: <b>{student.admission_no}</b></p>
            <p>বিভাগ: <b>{DEPT[student.department] || student.department}</b> · শ্রেণি: <b>{student.class_name || '-'}</b></p>
        </div>
        <div className="card mt-3">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <h2 className="font-bold text-lg">হাজিরা</h2>
                <label className="text-sm font-semibold">মাস
                    <input type="month" value={month}
                        onChange={(e) => router.get(`/students/${student.id}`, { month: e.target.value }, { preserveScroll: true })} />
                </label>
            </div>
            <AttendanceSummary summary={attendanceSummary} />
            <div className="mt-3 grid gap-1 text-sm">
                {recentAttendance.map((a) => (
                    <div key={a.date} className="flex justify-between border-b border-stone-100 py-1">
                        <span>{a.date}{a.note ? ` · ${a.note}` : ''}</span>
                        <span className={`rounded-full px-2.5 py-0.5 font-semibold ${STATUS_CLASS[a.status]}`}>{STATUS_LABEL[a.status]}</span>
                    </div>
                ))}
                {recentAttendance.length === 0 && <p className="opacity-60">এখনো হাজিরার রেকর্ড নেই।</p>}
            </div>
        </div>
        <div className="card mt-3">
            <h2 className="font-bold text-lg">পড়ার অগ্রগতি</h2>
            <ProgressSummary summary={progressSummary} />
            <ProgressList entries={recentProgress} />
        </div>
        <div className="card mt-3">
            <h2 className="font-bold text-lg">পরীক্ষার ফলাফল</h2>
            <ResultCards results={examResults} />
        </div>
    </Layout>;
}
