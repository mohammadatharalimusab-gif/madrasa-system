import Layout from '../Layouts/Layout';
import { useForm } from '@inertiajs/react';

export default function Staff({ staff, roleLabels }) {
    const { data, setData, post, processing, reset } = useForm({ name: '', email: '', password: '', role: 'teacher' });
    return (
        <Layout title="স্টাফ ও অ্যাক্সেস">
            <form className="card mb-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); post('/staff', { onSuccess: () => reset() }); }}>
                <h2 className="font-bold">কাউকে অ্যাক্সেস দিন</h2>
                <div className="grid md:grid-cols-2 gap-3">
                    <input placeholder="নাম" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                    <input type="email" placeholder="ইমেইল" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                    <input placeholder="পাসওয়ার্ড" value={data.password} onChange={(e) => setData('password', e.target.value)} required />
                    <select value={data.role} onChange={(e) => setData('role', e.target.value)}>
                        {['madrasa_admin', 'treasurer', 'teacher', 'office', 'guardian'].map((r) => <option key={r} value={r}>{roleLabels[r]}</option>)}
                    </select>
                </div>
                <button className="btn" disabled={processing}>অ্যাক্সেস দিন</button>
            </form>
            <div className="grid gap-2">
                {staff.map((s) => (
                    <div key={s.id} className="card flex items-center gap-3">
                        <div className="flex-1"><div className="font-semibold">{s.name}</div><div className="text-sm opacity-70">{s.email}</div></div>
                        <span className="text-xs bg-emerald-100 text-emerald-800 px-2 py-1 rounded-full">{roleLabels[s.pivot?.role] || s.pivot?.role}</span>
                    </div>
                ))}
            </div>
        </Layout>
    );
}
