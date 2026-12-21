import Layout from '../Layouts/Layout';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { bn, Icon } from '../Components/ui';

const ROLE_HINT = {
    madrasa_admin: 'পুরো ম্যানেজমেন্ট চালাতে পারবে',
    treasurer: 'শুধু টাকা/বেতনের অংশ',
    teacher: 'হাজিরা, পড়া, পরীক্ষার নম্বর',
    office: 'ছাত্রের তথ্য ও নোটিশ',
    guardian: 'শুধু নিজের সন্তানের তথ্য',
};
export default function Staff({ staff, roleLabels }) {
    const [showPass, setShowPass] = useState(false);
    const { data, setData, post, processing, reset, errors } = useForm({ name: '', email: '', phone: '', password: '', role: 'teacher' });
    const heads = staff.filter((s) => s.pivot?.role === 'madrasa_admin').length;
    return (
        <Layout title="স্টাফ ও অ্যাক্সেস">
            <div className="mb-4 flex items-center gap-3 rounded-3xl bg-[#e8f3ef] p-4">
                <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-[#0b6b57] text-white">
                    <Icon name="crown" className="h-6 w-6" />
                </span>
                <p className="font-semibold">প্রধান একজনই হতে হবে এমন নয় — <b>একাধিক জনকে প্রধান</b> করা যাবে, সবাই পুরো ম্যানেজমেন্ট চালাতে পারবে। এখন প্রধান আছেন <b>{bn(heads)} জন</b>।</p>
            </div>
            <form className="card mb-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); post('/staff', { onSuccess: () => reset() }); }}>
                <h2 className="font-extrabold">কাউকে অ্যাক্সেস দিন</h2>
                <div className="grid gap-3 md:grid-cols-2">
                    <input placeholder="নাম" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                    <input type="email" placeholder="ইমেইল" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                    <input type="tel" placeholder="মোবাইল নম্বর (গার্জিয়ান হলে সার্চে লাগবে)" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                    <span className="relative block">
                        <input type={showPass ? 'text' : 'password'} placeholder="পাসওয়ার্ড" className="!pr-12"
                            value={data.password} onChange={(e) => setData('password', e.target.value)} required />
                        <button type="button" onClick={() => setShowPass(!showPass)}
                            aria-label={showPass ? 'পাসওয়ার্ড লুকান' : 'পাসওয়ার্ড দেখান'}
                            className="absolute right-2 top-1/2 -translate-y-1/2 p-1.5 text-[#0b6b57]">
                            <Icon name={showPass ? 'eyeOff' : 'eye'} className="h-6 w-6" />
                        </button>
                    </span>
                    <select value={data.role} onChange={(e) => setData('role', e.target.value)}>
                        {['madrasa_admin', 'treasurer', 'teacher', 'office', 'guardian'].map((r) => (
                            <option key={r} value={r}>{roleLabels[r]}{r === 'madrasa_admin' ? ' (পুরো ম্যানেজমেন্ট)' : ''}</option>
                        ))}
                    </select>
                </div>
                <p className="text-sm font-semibold text-slate-500">{roleLabels[data.role]} — {ROLE_HINT[data.role]}</p>
                {Object.values(errors).map((e, i) => <p key={i} className="text-sm font-semibold text-red-600">{e}</p>)}
                <button className="btn-go" disabled={processing}>অ্যাক্সেস দিন</button>
            </form>
            <h2 className="mb-2 text-lg font-extrabold">যারা অ্যাক্সেস পেয়েছেন</h2>
            <div className="grid gap-2.5 md:grid-cols-2">
                {staff.map((s) => (
                    <div key={s.id} className="card ribbon-card flex items-center gap-3 !p-4">
                        <span className={`ribbon ${s.pivot?.role === 'madrasa_admin' ? 'ribbon-green' : ''}`}>{roleLabels[s.pivot?.role] || s.pivot?.role}</span>
                        <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-emerald-100 font-extrabold text-[#0b6b57]">{(s.name || '?')[0]}</span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-extrabold">{s.name}</span>
                            <span className="block truncate text-sm text-slate-500">{s.email}{s.phone ? ` · ${bn(s.phone)}` : ''}</span>
                        </span>
                    </div>
                ))}
            </div>
        </Layout>
    );
}
