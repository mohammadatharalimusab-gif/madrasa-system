import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '../Components/ui';

export default function Login() {
    const { data, setData, post, errors, processing } = useForm({ email: '', password: '', remember: false });
    const [show, setShow] = useState(false);
    return (
        <div className="min-h-screen bg-white">
            <div className="relative overflow-hidden bg-[#06382e]">
                <div className="absolute -right-10 -top-14 h-44 w-44 rounded-full border-[22px] border-white/[.07]" aria-hidden="true" />
                <div className="relative mx-auto max-w-md px-5 pb-16 pt-12">
                    <div className="text-[28px] font-bold leading-snug text-white">মাদ্রাসা ম্যানেজমেন্ট</div>
                    <span className="mt-2.5 inline-block rounded-full bg-white/12 px-3 py-1 text-[13px] font-semibold text-emerald-50 ring-1 ring-white/20">
                        হাজিরা · বেতন · পড়া · ফলাফল
                    </span>
                </div>
            </div>
            <form className="relative z-10 mx-auto -mt-8 w-[calc(100%-2rem)] max-w-md rounded-[22px] border-[1.5px] border-[#0b6b57] bg-white p-5 shadow-[0_4px_20px_rgba(18,33,29,.08)]"
                onSubmit={(e) => { e.preventDefault(); post('/login'); }}>
                <h1 className="text-xl font-bold">লগইন করুন</h1>
                <label className="mt-4 block text-sm font-bold">ইমেইল
                    <input type="email" className="mt-1" value={data.email} autoComplete="username"
                        onChange={(e) => setData('email', e.target.value)} required />
                </label>
                {errors.email && <p className="mt-1 text-sm font-semibold text-red-600">{errors.email}</p>}
                <label className="mt-3 block text-sm font-bold">পাসওয়ার্ড
                    <span className="relative mt-1 block">
                        <input type={show ? 'text' : 'password'} className="!pr-12" value={data.password}
                            autoComplete="current-password"
                            onChange={(e) => setData('password', e.target.value)} required />
                        <button type="button" onClick={() => setShow(!show)}
                            aria-label={show ? 'পাসওয়ার্ড লুকান' : 'পাসওয়ার্ড দেখান'}
                            className="absolute right-2 top-1/2 -translate-y-1/2 p-1.5 text-[#0b6b57]">
                            <Icon name={show ? 'eyeOff' : 'eye'} className="h-6 w-6" />
                        </button>
                    </span>
                </label>
                {errors.password && <p className="mt-1 text-sm font-semibold text-red-600">{errors.password}</p>}
                <label className="mt-3 flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)} /> আমাকে মনে রাখুন
                </label>
                <button className="btn-go mt-5 w-full" disabled={processing}>
                    {processing ? 'লগইন হচ্ছে…' : 'লগইন'}
                </button>
            </form>
        </div>
    );
}
