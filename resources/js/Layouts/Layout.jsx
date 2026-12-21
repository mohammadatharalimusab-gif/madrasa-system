import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '../Components/ui';

export function navLinks(u) {
    const can = (p) => u?.permissions?.includes(p);
    return [
        { href: '/dashboard', label: 'হোম', icon: 'home', show: true },
        { href: '/madrasas', label: 'মাদ্রাসা', icon: 'madrasa', show: u?.is_super_admin },
        { href: '/students', label: 'ছাত্র', icon: 'students', show: can('students.view') },
        { href: '/admissions', label: 'ভর্তি', icon: 'admission', show: can('admissions.view') },
        { href: '/attendance', label: 'হাজিরা', icon: 'attendance', show: can('attendance.view') },
        { href: '/progress', label: 'পড়া', icon: 'book', show: can('progress.view') },
        { href: '/exams', label: 'পরীক্ষা', icon: 'exam', show: can('exams.view') },
        { href: '/money', label: 'বেতন', icon: 'money', show: can('money.view') },
        { href: '/staff', label: 'স্টাফ', icon: 'teacher', show: can('staff.manage') },
        { href: '/notices', label: 'নোটিশ', icon: 'notice', show: true },
        { href: '/guardian', label: 'আমার সন্তান', icon: 'profile', show: can('guardian.view-own') },
    ].filter((l) => l.show);
}

function bottomLinks(u) {
    const can = (p) => u?.permissions?.includes(p);
    const home = { href: '/dashboard', label: 'হোম', icon: 'home' };
    const notices = { href: '/notices', label: 'নোটিশ', icon: 'notice' };
    if (u?.is_super_admin) return [home,
        { href: '/madrasas', label: 'মাদ্রাসা', icon: 'madrasa' },
        { href: '/madrasas', label: 'যোগ', icon: 'plus', center: true }, notices];
    if (can('guardian.view-own') && !can('students.view')) return [home,
        { href: '/guardian', label: 'হাজিরা', icon: 'attendance', match: '/guardian' },
        { href: '/guardian?view=fee', label: 'বেতন', icon: 'money', match: '/guardian?view=fee' }, notices];
    const mid = [];
    if (can('students.view')) mid.push({ href: '/students', label: 'ছাত্র', icon: 'students' });
    if (can('money.view')) mid.push({ href: '/money', label: 'বেতন', icon: 'money' });
    if (mid.length < 2 && can('attendance.view')) mid.push({ href: '/attendance', label: 'হাজিরা', icon: 'attendance' });
    return [home, ...mid.slice(0, 2), notices];
}

export default function Layout({ title, children, bare = false }) {
    const { auth, flash } = usePage().props;
    const u = auth.user;
    const [menu, setMenu] = useState(false);
    const [q, setQ] = useState('');
    const links = navLinks(u);
    const path = window.location.pathname;
    const fullPath = path + window.location.search;
    const isGuardianOnly = u?.permissions?.includes('guardian.view-own') && !u?.permissions?.includes('students.view');
    const searchTarget = u?.is_super_admin ? '/madrasas'
        : isGuardianOnly ? '/guardian'
        : u?.permissions?.includes('money.view') && !u?.permissions?.includes('students.view') ? '/money'
        : '/students';
    const doSearch = (e) => {
        e.preventDefault();
        if (!q.trim()) return;
        const key = searchTarget === '/money' ? 'search' : 'q';
        router.get(searchTarget, { [key]: q.trim() });
    };
    return (
        <div className="min-h-screen bg-white pb-28 md:pb-10">
            <header className="sticky top-0 z-30 bg-white/95 backdrop-blur">
                <div className="mx-auto flex max-w-5xl items-center gap-2.5 px-4 py-2.5">
                    <button type="button" onClick={() => setMenu(true)} aria-label="প্রোফাইল"
                        className="grid h-[54px] w-[54px] shrink-0 cursor-pointer place-items-center rounded-[18px] border border-[#d8e2dd] bg-white text-slate-600 transition hover:bg-[#f2f7f4]">
                        <Icon name="profile" className="h-7 w-7" />
                    </button>
                    <form onSubmit={doSearch} className="relative min-w-0 flex-1">
                        <input value={q} onChange={(e) => setQ(e.target.value)}
                            placeholder={u?.is_super_admin ? 'মাদ্রাসা খুঁজুন' : isGuardianOnly ? 'আমার সন্তান' : 'ছাত্র খুঁজুন'}
                            className="!h-[54px] !rounded-[18px] !border !border-transparent !bg-[#f2f6f4] !py-3 !pr-11 !text-[16px] focus:!border-[#0b6b57] focus:!bg-white" />
                        <button type="submit" aria-label="খুঁজুন"
                            className="absolute right-2 top-1/2 -translate-y-1/2 p-1.5 text-slate-600">
                            <Icon name="search" className="h-6 w-6" />
                        </button>
                    </form>
                    <Link href="/notices" aria-label="নোটিশ"
                        className="relative grid h-[54px] w-[54px] shrink-0 place-items-center rounded-[18px] bg-[#f2f6f4] text-slate-700 transition hover:bg-[#e8f3ef]">
                        <Icon name="bell" className="h-6 w-6" />
                    </Link>
                    <button type="button" onClick={() => setMenu(true)} aria-label="সব মেনু"
                        className="grid h-[54px] w-[54px] shrink-0 cursor-pointer place-items-center rounded-[18px] bg-[#f2f6f4] text-slate-700 transition hover:bg-[#e8f3ef]">
                        <Icon name="grid" className="h-6 w-6" />
                    </button>
                </div>
                <nav className="mx-auto hidden max-w-5xl gap-1 px-4 pb-2 md:flex">
                    {links.map((l) => (
                        <Link key={l.href + l.label} href={l.href}
                            className={`rounded-full px-3.5 py-1.5 text-sm font-semibold ${path === l.href ? 'bg-[#e8f3ef] text-[#0b6b57]' : 'text-slate-600 hover:bg-emerald-50'}`}>
                            {l.label}
                        </Link>
                    ))}
                </nav>
            </header>

            <main className="mx-auto max-w-5xl px-4">
                {!bare && <h1 className="mb-3 mt-1 text-[21px] font-bold tracking-tight">{title}</h1>}
                {flash?.success && (
                    <div className="mb-4 flex items-center gap-2 rounded-2xl bg-emerald-50 px-4 py-3 font-semibold text-emerald-800">
                        <Icon name="check" className="h-5 w-5" />{flash.success}
                    </div>
                )}
                {children}
            </main>

            {/* Floating bottom navigation (sample style) */}
            <nav className="fixed inset-x-3 bottom-3 z-30 mx-auto flex max-w-md items-end justify-around rounded-[1.6rem] bg-white px-2 py-2 shadow-[0_8px_30px_rgba(18,33,29,.13)] ring-1 ring-[#e4ebe8] md:hidden">
                {bottomLinks(u).map((l) => (
                    <Link key={l.label} href={l.href}
                        className={`flex flex-col items-center gap-0.5 px-2 text-[12px] font-semibold ${(l.match ? fullPath === l.match : path === l.href) && !l.center ? 'text-[#0b6b57]' : 'text-slate-500'}`}>
                        {l.center
                            ? <span className="-mt-7 grid h-14 w-14 place-items-center rounded-full bg-[#0b6b57] text-white shadow-lg ring-4 ring-white"><Icon name="plus" className="h-7 w-7" /></span>
                            : <Icon name={l.icon} className="h-6 w-6" />}
                        {l.label}
                    </Link>
                ))}
                <button type="button" onClick={() => setMenu(true)}
                    className="flex flex-col items-center gap-0.5 px-2 text-[12px] font-semibold text-slate-500">
                    <Icon name="profile" className="h-6 w-6" />প্রোফাইল
                </button>
            </nav>

            {/* Profile / all-menu sheet (profile-page style rows) */}
            {menu && (
                <div className="fixed inset-0 z-40 bg-black/40" onClick={() => setMenu(false)}>
                    <div className="absolute inset-x-0 bottom-0 mx-auto max-h-[88vh] max-w-lg overflow-y-auto rounded-t-[24px] bg-white p-5 pb-8"
                        onClick={(e) => e.stopPropagation()}>
                        <div className="mb-4 flex items-center gap-3 rounded-[20px] bg-[#f2f7f4] p-4">
                            <span className="grid h-14 w-14 place-items-center rounded-2xl bg-white text-slate-600">
                                <Icon name="profile" className="h-8 w-8" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="truncate text-lg font-extrabold">{u?.name}</div>
                                <div className="truncate text-sm text-slate-500">{u?.email}</div>
                                <span className="mt-1 inline-block rounded-full bg-[#e8f3ef] px-2.5 py-0.5 text-xs font-bold text-[#0b6b57]">{u?.role_label}</span>
                            </div>
                        </div>
                        {u?.madrasas?.length > 1 && (
                            <label className="mb-3 block text-sm font-bold">মাদ্রাসা বদলান
                                <select className="mt-1" value={u.current_madrasa_id || ''}
                                    onChange={(e) => router.post('/switch-madrasa', { madrasa_id: e.target.value })}>
                                    {u.madrasas.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                                </select>
                            </label>
                        )}
                        <div className="grid">
                            {links.map((l) => (
                                <Link key={l.href + l.label} href={l.href} onClick={() => setMenu(false)}
                                    className="flex items-center gap-3 border-b border-[#eef3f0] py-3 font-semibold">
                                    <span className="grid h-10 w-10 place-items-center rounded-xl bg-[#e8f3ef] text-[#0b6b57]">
                                        <Icon name={l.icon} className="h-5 w-5" />
                                    </span>
                                    <span className="flex-1">{l.label}</span>
                                    <span className="text-slate-300">›</span>
                                </Link>
                            ))}
                        </div>
                        <button type="button" onClick={() => router.post('/logout')}
                            className="mt-5 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl border-[1.5px] border-red-300 font-bold text-[#c0392b] transition hover:bg-red-50">
                            <Icon name="logout" className="h-5 w-5" /> লগআউট
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
