import { useForm } from '@inertiajs/react';

export default function Login() {
    const { data, setData, post, errors, processing } = useForm({ email: '', password: '', remember: false });
    return (
        <div className="min-h-screen grid place-items-center px-4 bg-[#062e22]">
            <form className="w-full max-w-sm bg-[#f7f3e8] rounded-3xl p-6 shadow-2xl"
                onSubmit={(e) => { e.preventDefault(); post('/login'); }}>
                <div className="w-14 h-14 rounded-2xl bg-[#c9a227] text-[#062e22] grid place-items-center font-bold text-3xl mb-3">م</div>
                <h1 className="text-2xl font-bold">মাদ্রাসা ম্যানেজমেন্ট</h1>
                <p className="text-sm opacity-70 mb-5">লগইন করুন</p>
                <label className="text-sm font-semibold">ইমেইল</label>
                <input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                {errors.email && <p className="text-red-700 text-sm mt-1">{errors.email}</p>}
                <label className="text-sm font-semibold mt-3 block">পাসওয়ার্ড</label>
                <input type="password" value={data.password} onChange={(e) => setData('password', e.target.value)} required />
                <label className="flex items-center gap-2 mt-3 text-sm">
                    <input type="checkbox" className="w-auto" checked={data.remember}
                        onChange={(e) => setData('remember', e.target.checked)} /> আমাকে মনে রাখুন
                </label>
                <button className="btn btn-gold w-full mt-5" disabled={processing}>লগইন</button>
                            </form>
        </div>
    );
}
