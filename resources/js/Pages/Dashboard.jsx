import Layout from '../Layouts/Layout';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { bn, Cover, Icon, NewsCard, NoticeStrip, SectionTitle, ShortcutGrid, StudentAvatar, SummaryCard } from '../Components/ui';

const DEPT = { hifz: 'হিফজ', kitab: 'কিতাব', alia: 'আলিয়া', nurani: 'নূরানি' };

function Stat({ label, value, green }) {
    return (
        <div className="rounded-2xl bg-[#f2f6f4] px-4 py-3">
            <div className="text-sm font-semibold text-slate-500">{label}</div>
            <div className={`text-[28px] font-extrabold leading-tight ${green ? 'text-[#0b6b57]' : 'text-[#0b6b57]'}`}>{value}</div>
        </div>
    );
}

export default function Dashboard({ stats, madrasaName, latestNotice, child }) {
    const u = usePage().props.auth.user;
    const can = (p) => u.permissions?.includes(p);
    const [tab, setTab] = useState('summary');
    const isSuper = u.is_super_admin;
    const isGuardian = can('guardian.view-own') && !can('students.view');

    const shortcuts = isSuper
        ? [
            { href: '/madrasas', label: 'মাদ্রাসা', icon: 'madrasa' },
            { href: '/madrasas', label: 'যোগ করুন', icon: 'plus' },
            { href: '/notices', label: 'নোটিশ', icon: 'notice' },
            { href: '/dashboard', label: 'সারসংক্ষেপ', icon: 'report' },
        ]
        : isGuardian
            ? [
                { href: '/guardian', label: 'হাজিরা', icon: 'attendance' },
                { href: '/guardian', label: 'পড়া', icon: 'book' },
                { href: '/guardian', label: 'বেতন', icon: 'money' },
                { href: '/guardian', label: 'ফলাফল', icon: 'exam' },
                { href: '/notices', label: 'নোটিশ', icon: 'notice' },
                { href: '/guardian', label: 'রিপোর্ট', icon: 'report' },
            ]
            : [
                can('students.view') && { href: '/students', label: 'ছাত্র', icon: 'students' },
                can('admissions.view') && { href: '/admissions', label: 'ভর্তি', icon: 'admission' },
                can('staff.manage') && { href: '/staff', label: 'শিক্ষক', icon: 'teacher' },
                can('attendance.view') && { href: '/attendance', label: 'হাজিরা', icon: 'attendance' },
                can('money.view') && { href: '/money', label: 'বেতন', icon: 'money' },
                can('progress.view') && { href: '/progress', label: 'পড়া', icon: 'book' },
                can('exams.view') && { href: '/exams', label: 'পরীক্ষা', icon: 'exam' },
                { href: '/notices', label: 'নোটিশ', icon: 'notice' },
            ].filter(Boolean);

    return (
        <Layout title="হোম" bare>
            <Cover
                image={isSuper ? '/images/super-cover.jpg' : isGuardian ? '/images/guardian-cover.jpg' : '/images/madrasa-cover.jpg'}
                title={isSuper ? 'মাদ্রাসা ম্যানেজমেন্ট' : isGuardian ? 'আমার সন্তান' : (madrasaName || 'মাদ্রাসা ম্যানেজমেন্ট')}
                subtitle={u.name === u.role_label ? u.role_label : `${u.name} · ${u.role_label}`}
            />

            {isSuper && (
                <SummaryCard tabs={[{ key: 'summary', label: 'সব মাদ্রাসা' }, { key: 'active', label: 'চালু' }, { key: 'off', label: 'বন্ধ' }]}
                    active={tab} onTab={setTab}>
                    <div className="grid grid-cols-2 gap-3">
                        <Stat label="মোট মাদ্রাসা" value={bn(stats.madrasas)} />
                        <Stat label="চালু আছে" value={bn(stats.active_madrasas)} green />
                    </div>
                    <Link href="/madrasas" className="btn-go mt-3 w-full">মাদ্রাসা যোগ করুন</Link>
                    <div className="mt-3 flex items-center justify-center gap-2 font-semibold text-slate-600">
                        <span className="text-[#0b6b57]"><Icon name="students" className="h-5 w-5" /></span>
                        মোট ছাত্র {bn(stats.students)}
                    </div>
                </SummaryCard>
            )}

            {isGuardian && (
                <SummaryCard tabs={[{ key: 'summary', label: 'সারসংক্ষেপ' }, { key: 'att', label: 'হাজিরা' }, { key: 'fee', label: 'বেতন' }]}
                    active={tab} onTab={setTab}>
                    {child ? (
                        <div className="py-1">
                            <div className="flex items-center gap-4">
                                <StudentAvatar student={child} size="h-24 w-24" text="text-4xl" />
                                <div className="min-w-0 flex-1">
                                    <div className="truncate text-2xl font-extrabold">{child.name}</div>
                                    <div className="text-sm font-semibold text-slate-500">
                                        {DEPT[child.department]} বিভাগ{child.class_name && !child.class_name.includes(DEPT[child.department]) ? ` · ${child.class_name}` : ''}{child.roll_no ? ` · রোল ${bn(child.roll_no)}` : ''} · ভর্তি {bn(child.admission_no)}
                                    </div>
                                    <span className={`mt-2 inline-block rounded-full px-3 py-1 text-sm font-bold ${
                                        child.today_status === 'present' || child.today_status === 'late'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : child.today_status ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-500'}`}>
                                        {child.today_status === 'present' ? '✓ আজ উপস্থিত'
                                            : child.today_status === 'late' ? 'আজ দেরিতে এসেছে'
                                            : child.today_status === 'absent' ? 'আজ অনুপস্থিত'
                                            : child.today_status === 'leave' ? 'আজ ছুটিতে' : 'আজ হাজিরা দেওয়া হয়নি'}
                                    </span>
                                </div>
                            </div>
                            <div className="mt-4 flex items-center gap-3">
                                <div className="flex-1">
                                    <span className="text-sm font-semibold text-slate-500">বকেয়া </span>
                                    <span className="text-xl font-extrabold text-red-600">{child.due}</span>
                                </div>
                                <Link href="/guardian" className="btn-go flex-1">বেতন দেখুন</Link>
                            </div>
                        </div>
                    ) : <p className="py-2 font-semibold text-slate-500">কোনো সন্তান সংযুক্ত নেই। মাদ্রাসা অফিসে যোগাযোগ করুন।</p>}
                </SummaryCard>
            )}

            {!isSuper && !isGuardian && (
                <SummaryCard tabs={[{ key: 'summary', label: 'সারসংক্ষেপ' }, { key: 'att', label: 'হাজিরা' }, { key: 'fee', label: 'বেতন' }]}
                    active={tab} onTab={setTab}>
                    <div className="grid grid-cols-2 gap-3">
                        <Stat label="মোট ছাত্র" value={bn(stats.students)} />
                        <Stat label="আজ উপস্থিত" value={bn(stats.present_today ?? 0)} green />
                    </div>
                    <div className="mt-3 flex items-center gap-3">
                        <div className="min-w-0 flex-1 text-sm font-semibold text-slate-600">
                            {stats.collected_month !== undefined
                                ? <>এ মাসে আদায় <span className="text-lg font-extrabold text-[#0b6b57]">{stats.collected_month}</span></>
                                : <>স্টাফ <span className="text-lg font-extrabold text-[#0b6b57]">{bn(stats.staff ?? 0)} জন</span></>}
                        </div>
                        {can('money.view')
                            ? <Link href="/money" className="btn-go flex-1">বেতন নিন</Link>
                            : can('attendance.view') && <Link href="/attendance" className="btn-go flex-1">হাজিরা নিন</Link>}
                    </div>
                    {stats.due_total !== undefined && (
                        <div className="mt-3 flex flex-wrap gap-2 text-sm font-semibold">
                            <span className="chip bg-red-50 text-red-700">মোট বকেয়া {stats.due_total}</span>
                            <span className="chip bg-[#e8f3ef] text-[#084c3e]">বকেয়াদার {bn(stats.defaulters)} জন</span>
                            <span className="chip bg-slate-100 text-slate-600">আজ অনুপস্থিত {bn(stats.absent_today ?? 0)}</span>
                        </div>
                    )}
                </SummaryCard>
            )}

            <NoticeStrip
                title={latestNotice ? 'আজকের নোটিশ' : 'নোটিশ'}
                text={latestNotice ? latestNotice.title : 'এখন কোনো নোটিশ নেই'}
                button={isSuper ? 'পাঠান' : 'দেখুন'}
            />

            <SectionTitle>শর্টকাট</SectionTitle>
            <ShortcutGrid items={shortcuts} />

            <SectionTitle href="/notices">নতুন খবর</SectionTitle>
            <NewsCard
                title={latestNotice ? latestNotice.title : 'মাদ্রাসার খবর এখানে দেখাবে'}
                text={latestNotice ? latestNotice.body : 'নোটিশ দিলে এখানে বড় করে দেখাবে'}
            />
        </Layout>
    );
}
