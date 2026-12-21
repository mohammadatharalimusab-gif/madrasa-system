import Layout from '../Layouts/Layout';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { bn, Icon, StudentAvatar } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
export default function Students({ students, q, guardians = [] }) {
    const rows = students.data ?? students;
    const canManage = usePage().props.auth.user.permissions.includes('students.manage');
    const [dept, setDept] = useState('');
    const [preview, setPreview] = useState(null);
    const { data, setData, post, processing, reset, errors } = useForm({
        name: '', admission_no: '', roll_no: '', department: 'hifz', class_name: '', guardian_user_id: '', photo: null,
    });
    const shown = dept ? rows.filter((s) => s.department === dept) : rows;
    return (
        <Layout title="ছাত্র">
            {canManage && (
                <form className="card mb-4 grid gap-3" onSubmit={(e) => {
                    e.preventDefault();
                    post('/students', { forceFormData: true, onSuccess: () => { reset(); setPreview(null); } });
                }}>
                    <h2 className="font-extrabold">নতুন ছাত্র যোগ করুন</h2>
                    <div className="flex items-center gap-4">
                        {preview
                            ? <img src={preview} alt="" className="h-20 w-20 rounded-full border-2 border-emerald-300 object-cover" />
                            : <span className="grid h-20 w-20 place-items-center rounded-full bg-emerald-100 text-[#0b6b57]"><Icon name="profile" className="h-10 w-10" /></span>}
                        <label className="btn-outline cursor-pointer">
                            ছবি বাছুন
                            <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden"
                                onChange={(e) => {
                                    const f = e.target.files[0] || null;
                                    setData('photo', f);
                                    setPreview(f ? URL.createObjectURL(f) : null);
                                }} />
                        </label>
                        <span className="text-sm text-slate-500">ছবি ঐচ্ছিক, সর্বোচ্চ ২ MB</span>
                    </div>
                    {errors.photo && <p className="text-sm font-semibold text-red-600">{errors.photo}</p>}
                    <div className="grid gap-3 md:grid-cols-2">
                        <input placeholder="নাম" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <input placeholder="ভর্তি নম্বর" value={data.admission_no} onChange={(e) => setData('admission_no', e.target.value)} required />
                        <input placeholder="রোল নম্বর" value={data.roll_no} onChange={(e) => setData('roll_no', e.target.value)} />
                        <select value={data.department} onChange={(e) => setData('department', e.target.value)}>
                            {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                        <input placeholder="শ্রেণি/জামাত" value={data.class_name} onChange={(e) => setData('class_name', e.target.value)} />
                        <select value={data.guardian_user_id} onChange={(e) => setData('guardian_user_id', e.target.value)}>
                            <option value="">গার্জিয়ান নেই / পরে যোগ করবো</option>
                            {guardians.map((g) => <option key={g.id} value={g.id}>{g.name}{g.phone ? ` · ${bn(g.phone)}` : ''}</option>)}
                        </select>
                    </div>
                    {guardians.length === 0 && <p className="text-sm text-slate-500">গার্জিয়ান যোগ করতে আগে স্টাফ পেজ থেকে গার্জিয়ান অ্যাক্সেস দিন, তারপর এখানে বেছে নিন।</p>}
                    {Object.entries(errors).filter(([k]) => k !== 'photo').map(([k, e]) => <p key={k} className="text-sm font-semibold text-red-600">{e}</p>)}
                    <button className="btn-go" disabled={processing}>{processing ? 'যোগ হচ্ছে…' : 'ছাত্র যোগ করুন'}</button>
                </form>
            )}
            <form className="relative mb-3" onSubmit={(e) => {
                e.preventDefault();
                router.get('/students', { q: new FormData(e.target).get('q') }, { preserveScroll: true });
            }}>
                <input name="q" defaultValue={q || ''} placeholder="নাম, রোল, ভর্তি নম্বর, শ্রেণি বা গার্জিয়ান খুঁজুন" className="!rounded-2xl !border-0 !bg-[#f2f6f4] !py-3 !pr-11" />
                <button type="submit" aria-label="খুঁজুন" className="absolute right-2 top-1/2 -translate-y-1/2 p-1.5 text-slate-600">
                    <Icon name="search" className="h-6 w-6" />
                </button>
            </form>
            <div className="no-scrollbar -mx-4 mb-3 flex gap-5 overflow-x-auto px-4">
                {[['', 'সবাই'], ...Object.entries(DEPT)].map(([k, v]) => (
                    <button key={k} type="button" onClick={() => setDept(k)}
                        className={`shrink-0 border-b-[3px] pb-1.5 text-[15px] font-bold ${dept === k ? 'border-[#0b6b57] text-[#0b6b57]' : 'border-transparent text-slate-500'}`}>
                        {v}
                    </button>
                ))}
            </div>
            <div className="grid gap-3 md:grid-cols-2">
                {shown.map((s) => (
                    <Link key={s.id} href={`/students/${s.id}`} className="card ribbon-card flex items-center gap-3 !p-4">
                        <span className="ribbon">{DEPT[s.department]}</span>
                        <StudentAvatar student={s} size="h-14 w-14" text="text-xl" />
                        <span className="min-w-0 flex-1">
                            <span className="block truncate font-extrabold">{s.name}</span>
                            <span className="block text-sm text-slate-500">{s.class_name || 'শ্রেণি নেই'}{s.roll_no ? ` · রোল ${bn(s.roll_no)}` : ''} · ভর্তি {bn(s.admission_no)}{s.guardian?.name ? ` · গার্জিয়ান ${s.guardian.name}` : ''}</span>
                        </span>
                        <span className="text-slate-300">›</span>
                    </Link>
                ))}
                {shown.length === 0 && <p className="card font-semibold text-slate-500">কোনো ছাত্র পাওয়া যায়নি।</p>}
            </div>
            {students.links && students.last_page > 1 && (
                <div className="mt-4 flex flex-wrap gap-2">
                    {students.links.map((l, i) => l.url
                        ? <Link key={i} href={l.url} className={`rounded-xl px-3.5 py-2 font-bold ${l.active ? 'bg-[#0b6b57] text-white' : 'bg-emerald-50 text-[#084c3e]'}`} dangerouslySetInnerHTML={{ __html: l.label }} />
                        : <span key={i} className="rounded-xl bg-slate-50 px-3.5 py-2 opacity-40" dangerouslySetInnerHTML={{ __html: l.label }} />)}
                </div>
            )}
        </Layout>
    );
}
