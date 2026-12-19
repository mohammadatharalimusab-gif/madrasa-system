import Layout from '../Layouts/Layout';
import { Link, usePage } from '@inertiajs/react';

const LABELS = { madrasas: 'মোট মাদ্রাসা', active_madrasas: 'চালু মাদ্রাসা', students: 'ছাত্র', staff: 'স্টাফ', children: 'আমার সন্তান', present_today: 'আজ উপস্থিত', absent_today: 'আজ অনুপস্থিত', collected_month: 'এই মাসে আদায়', due_total: 'মোট বকেয়া', defaulters: 'বকেয়াদার ছাত্র' };
export default function Dashboard({ stats }) {
    const u = usePage().props.auth.user;
    return (
        <Layout title="ড্যাশবোর্ড">
            <p className="mb-4">আসসালামু আলাইকুম, <b>{u.name}</b> ({u.role_label})</p>
            <div className="grid grid-cols-2 md:grid-cols-3 gap-3">
                {Object.entries(stats).map(([k, v]) => (
                    <div key={k} className="card"><div className="text-3xl font-bold text-[#0b4a36]">{v}</div><div className="text-sm opacity-70">{LABELS[k] || k}</div></div>
                ))}
            </div>
            <div className="card mt-4">
                <h2 className="font-bold mb-2">পরের মডিউলগুলো আসছে</h2>
                <p className="text-sm opacity-80">পরীক্ষা → গার্জিয়ান প্যানেল বিস্তারিত → নোটিশ/SMS। প্রতিটা একটা একটা করে, টেস্টসহ।</p>
            </div>
            {u.is_super_admin && <Link href="/madrasas" className="btn mt-4">মাদ্রাসা ব্যবস্থাপনা</Link>}
        </Layout>
    );
}
