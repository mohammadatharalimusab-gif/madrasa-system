import Layout from '../Layouts/Layout';
import { Link, useForm, usePage } from '@inertiajs/react';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export default function Students({ students, q }) {
    const rows = students.data ?? students;
    const canManage = usePage().props.auth.user.permissions.includes('students.manage');
    const { data, setData, post, processing, reset } = useForm({ name: '', admission_no: '', department: 'hifz', class_name: '' });
    return (
        <Layout title="ছাত্র">
            {canManage && (
                <form className="card mb-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); post('/students', { onSuccess: () => reset() }); }}>
                    <h2 className="font-bold">নতুন ছাত্র</h2>
                    <div className="grid md:grid-cols-2 gap-3">
                        <input placeholder="নাম" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <input placeholder="ভর্তি নম্বর" value={data.admission_no} onChange={(e) => setData('admission_no', e.target.value)} required />
                        <select value={data.department} onChange={(e) => setData('department', e.target.value)}>
                            {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                        <input placeholder="শ্রেণি/জামাত" value={data.class_name} onChange={(e) => setData('class_name', e.target.value)} />
                    </div>
                    <button className="btn" disabled={processing}>যোগ করুন</button>
                </form>
            )}
            <form className="card mb-4 flex gap-2" method="get" action="/students">
                <input name="q" defaultValue={q || ''} placeholder="নাম বা ভর্তি নম্বর খুঁজুন" className="flex-1" />
                <button className="btn">খুঁজুন</button>
            </form>
            <div className="grid gap-2">
                {rows.map((s) => (
                    <Link key={s.id} href={`/students/${s.id}`} className="card flex gap-3 items-center">
                        <div className="w-10 h-10 rounded-full bg-emerald-100 grid place-items-center font-bold text-[#0b4a36]">{s.name[0]}</div>
                        <div className="flex-1"><div className="font-semibold">{s.name}</div>
                        <div className="text-sm opacity-70">{DEPT[s.department]} · {s.class_name || ''} · ভর্তি {s.admission_no}</div></div>
                    </Link>
                ))}
                {rows.length === 0 && <p className="opacity-70">কোনো ছাত্র নেই।</p>}
            </div>
            {students.links && (
                <div className="flex flex-wrap gap-2 mt-4">
                    {students.links.map((l, i) => l.url
                        ? <Link key={i} href={l.url} className="card px-3 py-1" dangerouslySetInnerHTML={{ __html: l.label }} />
                        : <span key={i} className="card px-3 py-1 opacity-40" dangerouslySetInnerHTML={{ __html: l.label }} />)}
                </div>
            )}
        </Layout>
    );
}
