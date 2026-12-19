import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';

const TYPES = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export default function Madrasas({ madrasas }) {
    const { data, setData, post, processing, reset } = useForm({ name: '', address: '', phone: '', types: ['hifz'] });
    const toggleType = (t) => setData('types', data.types.includes(t) ? data.types.filter((x) => x !== t) : [...data.types, t]);
    return (
        <Layout title="মাদ্রাসা">
            <form className="card mb-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); post('/madrasas', { onSuccess: () => reset() }); }}>
                <h2 className="font-bold">নতুন মাদ্রাসা যোগ করুন</h2>
                <input placeholder="মাদ্রাসার নাম" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                <div className="grid md:grid-cols-2 gap-3">
                    <input placeholder="ঠিকানা" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                    <input placeholder="মোবাইল" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                </div>
                <div className="flex flex-wrap gap-2">
                    {Object.entries(TYPES).map(([k, v]) => (
                        <button type="button" key={k} onClick={() => toggleType(k)}
                            className={`px-3 py-1.5 rounded-full border ${data.types.includes(k) ? 'bg-[#0b4a36] text-white' : 'bg-white'}`}>{v}</button>
                    ))}
                </div>
                <button className="btn" disabled={processing}>যোগ করুন</button>
            </form>
            <div className="grid gap-3">
                {madrasas.map((m) => (
                    <div key={m.id} className="card flex items-center gap-3">
                        <div className="flex-1">
                            <div className="font-bold">{m.name}</div>
                            <div className="text-sm opacity-70">{(m.types || []).map((t) => TYPES[t]).join(' · ')} · ছাত্র {m.students_count} · স্টাফ {m.users_count}</div>
                        </div>
                        <span className={`text-xs px-2 py-1 rounded-full ${m.status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>{m.status === 'active' ? 'চালু' : 'বন্ধ'}</span>
                        <button className="btn !py-1.5 text-sm" onClick={() => router.post(`/madrasas/${m.id}/toggle`)}>{m.status === 'active' ? 'বন্ধ করুন' : 'চালু করুন'}</button>
                    </div>
                ))}
            </div>
        </Layout>
    );
}
