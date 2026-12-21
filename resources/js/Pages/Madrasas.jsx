import Layout from '../Layouts/Layout';
import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { bn, Icon } from '../Components/ui';

const TYPES = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export default function Madrasas({ madrasas }) {
    const q = new URLSearchParams(window.location.search).get('q') || '';
    const [tab, setTab] = useState('all');
    const { data, setData, post, processing, reset } = useForm({ name: '', address: '', phone: '', types: ['hifz'] });
    const toggleType = (t) => setData('types', data.types.includes(t) ? data.types.filter((x) => x !== t) : [...data.types, t]);
    const shown = madrasas.filter((m) =>
        (tab === 'all' || m.status === tab) && (!q || m.name.includes(q)));
    return (
        <Layout title="মাদ্রাসা">
            <form className="card mb-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); post('/madrasas', { onSuccess: () => reset() }); }}>
                <h2 className="font-extrabold">নতুন মাদ্রাসা যোগ করুন</h2>
                <input placeholder="মাদ্রাসার নাম" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                <div className="grid gap-3 md:grid-cols-2">
                    <input placeholder="ঠিকানা" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                    <input placeholder="মোবাইল" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                </div>
                <div className="flex flex-wrap gap-2">
                    {Object.entries(TYPES).map(([k, v]) => (
                        <button type="button" key={k} onClick={() => toggleType(k)}
                            className={`min-h-10 rounded-full px-4 py-1.5 font-bold transition ${data.types.includes(k) ? 'bg-[#0b6b57] text-white' : 'bg-emerald-50 text-[#084c3e]'}`}>{v}</button>
                    ))}
                </div>
                <button className="btn-go" disabled={processing}>মাদ্রাসা যোগ করুন</button>
            </form>
            <div className="mb-3 flex gap-5">
                {[['all', 'সব মাদ্রাসা'], ['active', 'চালু'], ['suspended', 'বন্ধ']].map(([k, v]) => (
                    <button key={k} type="button" onClick={() => setTab(k)}
                        className={`border-b-[3px] pb-1.5 text-[15px] font-bold ${tab === k ? 'border-[#0b6b57] text-[#0b6b57]' : 'border-transparent text-slate-500'}`}>
                        {v}
                    </button>
                ))}
            </div>
            <div className="grid gap-3 md:grid-cols-2">
                {shown.map((m) => (
                    <div key={m.id} className="card ribbon-card !p-4">
                        <span className={`ribbon ${m.status === 'active' ? 'ribbon-green' : 'ribbon-red'}`}>{m.status === 'active' ? 'চালু' : 'বন্ধ'}</span>
                        <div className="flex items-start gap-3">
                            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-[#e8f3ef] text-[#0b6b57]">
                                <Icon name="madrasa" className="h-7 w-7" />
                            </span>
                            <div className="min-w-0 flex-1 pr-10">
                                <div className="font-extrabold leading-snug">{m.name}</div>
                                <div className="mt-0.5 text-sm text-slate-500">
                                    {(m.types || []).map((t) => TYPES[t]).join(' · ')} · ছাত্র {bn(m.students_count)} · স্টাফ {bn(m.users_count)}
                                </div>
                            </div>
                        </div>
                        <button className={`mt-3 w-full ${m.status === 'active' ? 'btn-outline' : 'btn-go'}`}
                            onClick={() => router.post(`/madrasas/${m.id}/toggle`, {}, { preserveScroll: true })}>
                            {m.status === 'active' ? 'বন্ধ করুন' : 'চালু করুন'}
                        </button>
                    </div>
                ))}
                {shown.length === 0 && <p className="card font-semibold text-slate-500">এই তালিকায় কোনো মাদ্রাসা নেই।</p>}
            </div>
        </Layout>
    );
}
