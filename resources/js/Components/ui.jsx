import { Link } from '@inertiajs/react';
import { useLayoutEffect, useRef, useState } from 'react';

// Bengali numerals for every displayed count/amount/date (inputs stay numeric).
export const bn = (v) => String(v ?? '').replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
// '2026-12-21' -> '২১/১২/২০২৬'; datetimes keep the time, Bengali digits.
export const bnDate = (v) => {
    if (!v) return '';
    const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!m) return bn(v);
    return bn(`${m[3]}/${m[2]}/${m[1]}${m[4] ? ` ${m[4]}:${m[5]}` : ''}`);
};
// '2026-12' -> 'ডিসেম্বর ২০২৬'
const MONTHS = ['জানুয়ারি','ফেব্রুয়ারি','মার্চ','এপ্রিল','মে','জুন','জুলাই','আগস্ট','সেপ্টেম্বর','অক্টোবর','নভেম্বর','ডিসেম্বর'];
export const bnMonth = (v) => {
    const m = String(v ?? '').match(/^(\d{4})-(\d{2})$/);
    return m ? `${MONTHS[Number(m[2]) - 1]} ${bn(m[1])}` : bn(v);
};

// Paisa -> '৳১,৫০০' with Bengali numerals.
export const taka = (paisa) => '৳' + bn(((paisa ?? 0) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 }));

// ভর্তির ধাপ: আবেদন → প্রাথমিক অনুমোদন → টাকা → চূড়ান্ত অনুমোদন।
export const ADMISSION_STAGE = {
    submitted: ['আবেদন জমা', 'bg-slate-100 text-slate-700', ''],
    awaiting_payment: ['টাকা বাকি', 'bg-amber-100 text-amber-900', ''],
    paid: ['টাকা দেওয়া', 'bg-emerald-100 text-emerald-900', 'ribbon-green'],
    final: ['ছাত্র যোগ হয়েছে', 'bg-emerald-100 text-emerald-900', 'ribbon-green'],
    rejected: ['বাতিল', 'bg-red-100 text-red-900', 'ribbon-red'],
};

// Thin outline icons in the sample style (orange stroke, no fill).
const PATHS = {
    home: 'M3 11.5 12 4l9 7.5M5.5 10v9h13v-9M9.5 19v-5h5v5',
    students: 'M16 19v-1.5c0-2-1.8-3.5-4-3.5s-4 1.5-4 3.5V19M12 11a3.2 3.2 0 1 0 0-6.4A3.2 3.2 0 0 0 12 11ZM19 19v-1.2c0-1.7-1-3-2.6-3.4M16.8 4.9a3.2 3.2 0 0 1 0 5.9',
    teacher: 'M4 4h16v11H4zM12 15v3M8.5 21l3.5-3 3.5 3M9 11.5a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4ZM6.8 13c.5-1.2 6-1.2 6.4 0',
    attendance: 'M7 4h10M9 3h6v3H9zM6 5H5v16h14V5h-1M9 14l2 2 4-4.5',
    money: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM9 8h6M9 11h6M10 8c2.5 0 4 1.2 4 3s-1.8 3-4.5 3H9l4.5 4',
    book: 'M12 6c-1.8-1.6-4.5-2-8-2v14c3.5 0 6.2.4 8 2 1.8-1.6 4.5-2 8-2V4c-3.5 0-6.2.4-8 2ZM12 6v14',
    exam: 'M7 3h8l4 4v14H7zM15 3v4h4M10 12h6M10 16h6',
    notice: 'M4 11v3l11 4V6L4 11zM7 13.5V18a2 2 0 0 0 4 0v-3.2M18.5 9.5a4.5 4.5 0 0 1 0 6',
    report: 'M4 20V6a2 2 0 0 1 2-2h9l5 5v11zM15 4v5h5M8 16v-4M12 16V9M16 16v-6',
    madrasa: 'M12 3a5 5 0 0 1 5 5v2H7V8a5 5 0 0 1 5-5ZM5 21v-8M19 21v-8M3 21h18M10 21v-4a2 2 0 0 1 4 0v4M12 3V1.5',
    plus: 'M12 5v14M5 12h14',
    crown: 'M4 17 3 8l5.5 4L12 5l3.5 7L21 8l-1 9zM4 20h16',
    settings: 'M12 9.5A2.5 2.5 0 1 0 12 14.5 2.5 2.5 0 0 0 12 9.5ZM12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1',
    bell: 'M6 16v-5a6 6 0 0 1 12 0v5l1.5 3h-15zM10 21a2.2 2.2 0 0 0 4 0',
    search: 'M11 5a6 6 0 1 0 0 12 6 6 0 0 0 0-12ZM15.5 15.5 20 20',
    grid: 'M4.5 4.5h6v6h-6zM13.5 4.5h6v6h-6zM4.5 13.5h6v6h-6zM13.5 13.5h6v6h-6z',
    profile: 'M12 11a3.6 3.6 0 1 0 0-7.2A3.6 3.6 0 0 0 12 11ZM5 20c.8-3.2 3.6-5 7-5s6.2 1.8 7 5',
    eye: 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
    eyeOff: 'M4 4l16 16M9.9 6.2A9.5 9.5 0 0 1 12 6c6 0 9.5 6 9.5 6a17 17 0 0 1-3 3.6M6 8.5A16.6 16.6 0 0 0 2.5 12S6 18 12 18c1.2 0 2.3-.2 3.3-.6',
    logout: 'M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 8l-4 4 4 4M6 12h10',
    phone: 'M6 3h4l1.5 5L9 10a12 12 0 0 0 5 5l2-2.5 5 1.5v4a2 2 0 0 1-2.2 2A17.5 17.5 0 0 1 4 5.2 2 2 0 0 1 6 3Z',
    calendar: 'M5 5h14v15H5zM5 10h14M8.5 3v4M15.5 3v4M9 15l2 2 4-4',
    calc: 'M7 3h10v18H7zM10 7h4M10 12h.01M14 12h.01M10 16h.01M14 16h.01',
    admission: 'M15 19v-1.5c0-2-1.6-3.5-3.5-3.5S8 15.5 8 17.5V19M11.5 11a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4ZM18.5 8v6M15.5 11h6',
    check: 'M4.5 12.5 10 18 19.5 6.5',
    arrow: 'M5 19 19 5M9 5h10v10',
};
export function Icon({ name, className = 'h-6 w-6' }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7"
            strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
            <path d={PATHS[name] || PATHS.grid} />
        </svg>
    );
}

export function StudentAvatar({ student, size = 'h-12 w-12', text = 'text-lg' }) {
    if (student?.photo_url) {
        return <img src={student.photo_url} alt={student.name}
            className={`${size} shrink-0 rounded-full border border-[#d8e2dd] object-cover`} />;
    }
    return (
        <div className={`${size} ${text} grid shrink-0 place-items-center rounded-full bg-[#e8f3ef] font-bold text-[#0b6b57]`}>
            {(student?.name || '?').trim()[0]}
        </div>
    );
}

// Cover: deep teal-green professional panel with a quiet geometric
// pattern (no AI illustration, no gold). Title left, role chip below.
export function Cover({ title, subtitle }) {
    return (
        <div className="relative -mx-4 overflow-hidden bg-[#06382e] sm:rounded-b-[24px]">
            <svg className="absolute inset-0 h-full w-full opacity-[.06]" aria-hidden="true">
                <defs>
                    <pattern id="cover-grid" width="44" height="44" patternUnits="userSpaceOnUse">
                        <path d="M44 0H0v44" fill="none" stroke="#ffffff" strokeWidth="1" />
                        <circle cx="0" cy="0" r="2.2" fill="#ffffff" />
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#cover-grid)" />
            </svg>
            <div className="absolute -right-10 -top-14 h-44 w-44 rounded-full border-[22px] border-white/[.07]" aria-hidden="true" />
            <div className="absolute -bottom-20 right-16 h-40 w-40 rounded-full border-[18px] border-white/[.05]" aria-hidden="true" />
            <div className="relative px-5 pb-12 pt-6">
                <div className="text-[24px] font-bold leading-snug text-white">{title}</div>
                {subtitle && (
                    <span className="mt-2 inline-block rounded-full bg-white/12 px-3 py-1 text-[13px] font-semibold text-emerald-50 ring-1 ring-white/20">{subtitle}</span>
                )}
            </div>
        </div>
    );
}

// Summary card, Banglalink geometry: the active tab is raised and its
// right edge curves (S-curve) down into the card's top border; inactive
// tabs sit on a white strip whose right end is cut diagonally. The
// outline is one measured SVG path, so the tab and card share a single
// continuous border exactly like the sample.
export function SummaryCard({ tabs, active, onTab, children }) {
    const wrapRef = useRef(null);
    const tabRefs = useRef([]);
    const [geo, setGeo] = useState(null);
    const TAB_H = 46, R = 22;
    useLayoutEffect(() => {
        const measure = () => {
            const wrap = wrapRef.current;
            if (!wrap) return;
            const idx = Math.max(0, tabs.findIndex((t) => t.key === active));
            const tab = tabRefs.current[idx];
            setGeo({
                w: wrap.offsetWidth, h: wrap.offsetHeight,
                aL: tab ? tab.offsetLeft : 0,
                aR: tab ? tab.offsetLeft + tab.offsetWidth : 130,
            });
        };
        measure();
        const ro = new ResizeObserver(measure);
        if (wrapRef.current) ro.observe(wrapRef.current);
        document.fonts?.ready.then(measure);
        return () => ro.disconnect();
    }, [active, tabs.length]);
    let outline = null, strip = null;
    if (geo && geo.w > 0) {
        const { w, h, aL, aR } = geo;
        const curveR = `C ${aR + 4} 0, ${aR + 8} ${TAB_H - 12}, ${aR + 30} ${TAB_H}`;
        const curveL = `C ${aL - 8} ${TAB_H - 12}, ${aL - 4} 0, ${aL + 22} 0`;
        outline = aL <= 2
            ? `M ${R} 1 L ${aR - 16} 1 ${curveR} L ${w - R} ${TAB_H} Q ${w - 1} ${TAB_H} ${w - 1} ${TAB_H + R} L ${w - 1} ${h - R} Q ${w - 1} ${h - 1} ${w - R} ${h - 1} L ${R} ${h - 1} Q 1 ${h - 1} 1 ${h - R} L 1 ${R} Q 1 1 ${R} 1 Z`
            : `M 1 ${TAB_H + R} L 1 ${TAB_H} L ${aL - 30} ${TAB_H} ${curveL} L ${aR - 16} 1 ${curveR} L ${w - R} ${TAB_H} Q ${w - 1} ${TAB_H} ${w - 1} ${TAB_H + R} L ${w - 1} ${h - R} Q ${w - 1} ${h - 1} ${w - R} ${h - 1} L ${R} ${h - 1} Q 1 ${h - 1} 1 ${h - R} Z`;
        strip = `M 0 ${TAB_H} L 0 ${R} Q 0 0 ${R} 0 L ${w - 74} 0 L ${w - 34} ${TAB_H} Z`;
    }
    return (
        <div ref={wrapRef} className="relative z-10 -mt-6">
            {geo && (
                <svg className="absolute inset-0 h-full w-full" viewBox={`0 0 ${geo.w} ${geo.h}`}
                    preserveAspectRatio="none" aria-hidden="true"
                    style={{ filter: 'drop-shadow(0 2px 8px rgba(18,33,29,.07))' }}>
                    <path d={strip} fill="#ffffff" />
                    <path d={outline} fill="#ffffff" stroke="#0b6b57" strokeWidth="1.6" />
                </svg>
            )}
            <div className="relative flex" style={{ height: TAB_H }}>
                {tabs.map((t, i) => (
                    <button key={t.key} ref={(el) => (tabRefs.current[i] = el)} type="button"
                        onClick={() => onTab?.(t.key)}
                        className={`cursor-pointer whitespace-nowrap px-5 text-[16px] transition sm:px-7 ${
                            active === t.key ? 'font-bold text-[#0b6b57]' : 'font-medium text-slate-500'}`}>
                        {t.label}
                    </button>
                ))}
            </div>
            <div className="summary-card relative !pt-3">{children}</div>
        </div>
    );
}

export function NoticeStrip({ title, text, href = '/notices', button = 'দেখুন' }) {
    return (
        <Link href={href} className="mt-4 flex items-center gap-3 rounded-[20px] border border-[#e4ebe8] bg-[#f2f7f4] p-3.5 transition hover:bg-[#e8f3ef]">
            <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-[#0b6b57] text-white">
                <Icon name="notice" className="h-[22px] w-[22px]" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[15px] font-bold text-[#12211d]">{title}</span>
                {text && <span className="block truncate text-sm text-slate-500">{text}</span>}
            </span>
            <span className="shrink-0 rounded-[10px] border-[1.5px] border-[#0b6b57] bg-white px-3.5 py-1.5 text-sm font-bold text-[#0b6b57]">{button} ›</span>
        </Link>
    );
}

export function SectionTitle({ children, href }) {
    return (
        <div className="mb-1 mt-7 flex items-center justify-between">
            <h2 className="text-[20px] font-bold tracking-tight">{children}</h2>
            {href && <Link href={href} aria-label="সব দেখুন" className="text-[#0b6b57]"><Icon name="arrow" className="h-5 w-5" /></Link>}
        </div>
    );
}

// 4-column shortcut grid: consistent outline icons in soft tint tiles.
export function ShortcutGrid({ items }) {
    return (
        <div className="grid grid-cols-4">
            {items.map((it) => (
                <Link key={it.href + it.label} href={it.href}
                    className="flex flex-col items-center gap-2 border-b border-r border-[#eef3f0] px-1 py-4 text-center transition active:scale-95 [&:nth-child(4n)]:border-r-0">
                    <span className="grid h-[52px] w-[52px] place-items-center rounded-[18px] bg-[#f2f7f4] text-[#0b6b57]">
                        <Icon name={it.icon} className="h-7 w-7" />
                    </span>
                    <span className="text-[14px] font-medium leading-tight text-slate-700">{it.label}</span>
                </Link>
            ))}
        </div>
    );
}

export function NewsCard({ title, text }) {
    return (
        <Link href="/notices" className="relative mt-2 block overflow-hidden rounded-[20px] bg-[#06382e] p-5 shadow-sm transition hover:bg-[#084c3e]">
            <span className="absolute -right-8 -top-10 h-32 w-32 rounded-full border-[18px] border-white/[.07]" aria-hidden="true" />
            <span className="relative block">
                <span className="block text-[17px] font-bold leading-snug text-white">{title}</span>
                {text && <span className="mt-1 block truncate text-sm text-emerald-50/80">{text}</span>}
            </span>
        </Link>
    );
}
