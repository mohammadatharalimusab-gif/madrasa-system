import Layout from '../Layouts/Layout';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { bnDate } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };
const AUD = { all: 'সবার জন্য', guardians: 'গার্জিয়ানদের জন্য', teachers: 'শিক্ষক ও স্টাফদের জন্য', class: 'নির্দিষ্ট শ্রেণির জন্য' };

function CreateNotice({ classes, isSuper }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        title: '', body: '', audience: 'all', department: 'hifz', class_name: '',
        is_pinned: false, expires_on: '', scope: 'madrasa',
        idempotency_key: Math.random().toString(36).slice(2) + Date.now(),
    });
    if (!open) return (
        <button className="rounded-xl bg-[#0b6b57] text-white font-semibold px-4 py-3 w-full sm:w-auto mb-4"
            onClick={() => setOpen(true)}>+ নতুন নোটিশ দিন</button>
    );
    return (
        <form className="card grid gap-3 mb-4" onSubmit={(e) => {
            e.preventDefault();
            form.post('/notices', { preserveScroll: true, onSuccess: () => { setOpen(false); form.reset(); } });
        }}>
            <h2 className="font-bold text-lg">নতুন নোটিশ</h2>
            {isSuper && (
                <label className="text-sm font-semibold">কার জন্য যাবে
                    <select value={form.data.scope} onChange={(e) => form.setData('scope', e.target.value)}>
                        <option value="madrasa">এই মাদ্রাসায়</option>
                        <option value="global">সব মাদ্রাসায় (সুপার অ্যাডমিন)</option>
                    </select></label>
            )}
            <label className="text-sm font-semibold">শিরোনাম
                <input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required /></label>
            <label className="text-sm font-semibold">বিস্তারিত
                <textarea rows="4" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} required /></label>
            <div className="grid sm:grid-cols-2 gap-3">
                <label className="text-sm font-semibold">কাদের জন্য
                    <select value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                        {Object.entries(AUD).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </select></label>
                <label className="text-sm font-semibold">মেয়াদ শেষ (খালি = মেয়াদ নেই)
                    <input type="date" value={form.data.expires_on} onChange={(e) => form.setData('expires_on', e.target.value)} /></label>
            </div>
            {form.data.audience === 'class' && (
                <div className="grid sm:grid-cols-2 gap-3">
                    <label className="text-sm font-semibold">বিভাগ
                        <select value={form.data.department} onChange={(e) => form.setData('department', e.target.value)}>
                            {Object.entries(DEPT).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select></label>
                    <label className="text-sm font-semibold">শ্রেণি/জামাত (খালি = বিভাগের সবাই)
                        <input list="notice-classes" value={form.data.class_name}
                            onChange={(e) => form.setData('class_name', e.target.value)} />
                        <datalist id="notice-classes">
                            {classes.filter((c) => c.department === form.data.department && c.class_name)
                                .map((c) => <option key={c.class_name} value={c.class_name} />)}
                        </datalist></label>
                </div>
            )}
            <label className="flex items-center gap-2 text-sm font-semibold">
                <input type="checkbox" className="!w-auto" checked={form.data.is_pinned}
                    onChange={(e) => form.setData('is_pinned', e.target.checked)} />
                উপরে আটকে রাখুন (পিন)
            </label>
            {Object.values(form.errors).map((e, i) => <p key={i} className="text-red-700 text-sm">{e}</p>)}
            <div className="flex gap-2">
                <button disabled={form.processing} className="rounded-xl bg-[#0b6b57] text-white font-semibold px-5 py-3">নোটিশ দিন</button>
                <button type="button" className="btn-outline" onClick={() => setOpen(false)}>বাতিল</button>
            </div>
        </form>
    );
}

export default function Notices({ notices, can_post, is_super_admin, classes }) {
    return (
        <Layout title="নোটিশ">
            {can_post && <CreateNotice classes={classes} isSuper={is_super_admin} />}
            {!notices.length && <p className="opacity-60">এখন কোনো নোটিশ নেই।</p>}
            <div className="grid gap-3">
                {notices.map((n) => (
                    <article key={n.id} className={`card ${n.is_pinned ? 'border-2 !border-[#0b6b57]' : ''} ${n.is_expired ? 'opacity-60' : ''}`}>
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <h2 className="font-bold text-lg">{n.is_pinned && <span className="chip mr-1 bg-[#e8f3ef] text-[#084c3e]">পিন</span>}{n.title}</h2>
                            <div className="flex flex-wrap gap-1.5 text-xs">
                                {n.is_global && <span className="rounded-full bg-[#0b6b57] text-white px-2.5 py-1 font-semibold">সব মাদ্রাসার নোটিশ</span>}
                                <span className="rounded-full bg-emerald-100 px-2.5 py-1 font-semibold">{n.audience_label}</span>
                                {n.audience === 'class' && <span className="rounded-full bg-slate-200 px-2.5 py-1">{DEPT[n.department]}{n.class_name ? ` · ${n.class_name}` : ' · সব শ্রেণি'}</span>}
                                {n.is_expired && <span className="rounded-full bg-red-100 text-red-900 px-2.5 py-1 font-semibold">মেয়াদ শেষ</span>}
                            </div>
                        </div>
                        <p className="mt-2 whitespace-pre-wrap">{n.body}</p>
                        <div className="mt-3 flex flex-wrap justify-between gap-2 text-sm opacity-70">
                            <span>{n.author || ''} · {bnDate(n.created_at)}{n.expires_on ? ` · মেয়াদ ${bnDate(n.expires_on)}` : ''}</span>
                            {can_post && (!n.is_global || is_super_admin) && (
                                <button className="text-red-700 font-semibold underline"
                                    onClick={() => { if (confirm('নোটিশটি মুছে ফেলবেন?')) router.delete(`/notices/${n.id}`, { preserveScroll: true }); }}>
                                    মুছুন</button>
                            )}
                        </div>
                    </article>
                ))}
            </div>
        </Layout>
    );
}
