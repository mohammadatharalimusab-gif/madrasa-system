import { Link, router, usePage } from '@inertiajs/react';

export default function Layout({ title, children }) {
    const { auth, flash } = usePage().props;
    const u = auth.user;
    const can = (p) => u?.permissions?.includes(p);
    const links = [
        ['/dashboard', 'ড্যাশবোর্ড', true],
        ['/madrasas', 'মাদ্রাসা', u?.is_super_admin],
        ['/students', 'ছাত্র', can('students.view')],
        ['/attendance', 'হাজিরা', can('attendance.view')],
        ['/progress', 'পড়ার হিসাব', can('progress.view')],
        ['/exams', 'পরীক্ষা ও ফলাফল', can('exams.view')],
        ['/money', 'টাকার হিসাব', can('money.view')],
        ['/staff', 'স্টাফ ও অ্যাক্সেস', can('staff.manage')],
        ['/notices', 'নোটিশ', true],
        ['/guardian', 'আমার সন্তান', can('guardian.view-own')],
    ].filter(([, , show]) => show);
    const path = window.location.pathname;
    return (
        <div className="min-h-screen pb-24 md:pb-8">
            <header className="bg-[#062e22] text-white sticky top-0 z-10 shadow">
                <div className="max-w-5xl mx-auto px-4 py-3 flex items-center gap-3">
                    <div className="w-10 h-10 rounded-xl bg-[#c9a227] text-[#062e22] grid place-items-center font-bold text-xl">م</div>
                    <div className="flex-1 min-w-0">
                        <div className="font-bold leading-tight">মাদ্রাসা ম্যানেজমেন্ট</div>
                        <div className="text-xs text-emerald-100/80 truncate">{u?.name} · {u?.role_label}</div>
                    </div>
                    {u?.madrasas?.length > 0 && (
                        <select className="!w-auto !py-1.5 text-sm text-emerald-950" value={u.current_madrasa_id || ''}
                            onChange={(e) => router.post('/switch-madrasa', { madrasa_id: e.target.value })}>
                            <option value="">মাদ্রাসা বাছুন</option>
                            {u.madrasas.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                        </select>
                    )}
                    <button className="text-sm underline" onClick={() => router.post('/logout')}>লগআউট</button>
                </div>
                <nav className="hidden md:flex max-w-5xl mx-auto px-4 gap-1 pb-2">
                    {links.map(([href, label]) => (
                        <Link key={href} href={href} className={`px-3 py-1.5 rounded-lg text-sm ${path === href ? 'bg-[#c9a227] text-[#062e22] font-bold' : 'hover:bg-white/10'}`}>{label}</Link>
                    ))}
                </nav>
            </header>
            <main className="max-w-5xl mx-auto px-4 py-5">
                <h1 className="text-2xl font-bold mb-4">{title}</h1>
                {flash?.success && <div className="mb-4 rounded-xl bg-emerald-100 border border-emerald-300 px-4 py-3">{flash.success}</div>}
                {children}
            </main>
            <nav className="md:hidden fixed bottom-0 inset-x-0 bg-[#062e22] text-white flex justify-around py-2 z-10">
                {links.slice(0, 6).map(([href, label]) => (
                    <Link key={href} href={href} className={`px-2 py-1 rounded-lg text-xs text-center ${path === href ? 'bg-[#c9a227] text-[#062e22] font-bold' : ''}`}>{label}</Link>
                ))}
            </nav>
        </div>
    );
}
