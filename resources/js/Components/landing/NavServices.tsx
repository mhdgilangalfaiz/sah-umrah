import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Landmark, Plane, Stamp, User, Users, type LucideIcon } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { cn } from './lib';

interface SubLink { label: string; params: Record<string, string>; icon: LucideIcon; text: string }
export interface ServiceLink { label: string; route: string; icon: LucideIcon; image: string; text: string; children?: SubLink[] }

/** Isi dropdown "Layanan Kami": masing-masing ke halaman layanannya. Paket Umrah dibuka dulu → pilih Umrah Grup / Umrah Private. */
export const SERVICE_LINKS: ServiceLink[] = [
    {
        label: 'Paket Umrah', route: 'packages.index', icon: Landmark, image: '/images/landing/layanan/kaabah.webp', text: 'Umrah Grup & Umrah Private',
        children: [
            { label: 'Umrah Grup', params: { kategori: 'grup' }, icon: Users, text: 'Bersama rombongan' },
            { label: 'Umrah Private', params: { kategori: 'private' }, icon: User, text: 'Keluarga / tim sendiri' },
        ],
    },
    { label: 'Tiket Pesawat', route: 'flights.index', icon: Plane, image: '/images/landing/layanan/pesawat.webp', text: 'Tiket keberangkatan umrah' },
    { label: 'Layanan Visa', route: 'visa.index', icon: Stamp, image: '/images/landing/layanan/paspor.webp', text: 'Pengurusan visa cepat & resmi' },
];

/**
 * Daftar layanan (dipakai dropdown desktop & menu HP). Layanan yang punya sub-pilihan (Paket Umrah) tidak langsung pindah halaman:
 * diklik → sub-pilihan terbuka (desktop: panel di samping dropdown, HP: di bawahnya), lalu membawa ke halaman tipe paket yang dipilih.
 */
export function ServiceMenuItems({ onNavigate, compact = false, onShift }: { onNavigate: () => void; compact?: boolean; onShift?: (px: number) => void }) {
    const [expanded, setExpanded] = useState<string | null>(null);
    // desktop: panel sub-pilihan selalu di kanan dropdown; bila layar kurang lebar, dropdown digeser ke kiri secukupnya
    const toggle = (r: string, el: HTMLElement) => {
        const opening = expanded !== r;
        if (!compact) onShift?.(opening ? Math.max(0, Math.ceil(el.getBoundingClientRect().right + 272 + 12 - document.documentElement.clientWidth)) : 0);
        setExpanded(opening ? r : null);
    };
    const row = cn('group flex w-full items-center gap-3 px-3 py-2.5 text-left transition hover:bg-primary-50 focus-visible:bg-primary-50 focus-visible:outline-none', compact ? 'rounded-2xl' : 'rounded-xl');
    const thumb = (image: string, r: string) => (
        <span className={cn('grid shrink-0 place-items-center rounded-full bg-gold-100', compact ? 'h-10 w-10' : 'h-11 w-11')}>
            <img src={image} alt="" className={`h-auto object-contain transition-transform duration-300 group-hover:scale-110 ${r === 'flights.index' ? 'w-[125%] max-w-none' : 'w-[78%]'}`} />
        </span>
    );
    const caption = (label: string, text: string) => (
        <span className="min-w-0 flex-1">
            <span className="block text-sm font-bold text-neutral-900">{label}</span>
            <span className="block truncate text-xs text-neutral-600">{text}</span>
        </span>
    );

    return (
        <>
            {SERVICE_LINKS.map(({ label, route: r, image, text, children }) => {
                if (!children) {
                    return (
                        <li key={r}>
                            <Link href={route(r)} onClick={onNavigate} className={row}>{thumb(image, r)}{caption(label, text)}</Link>
                        </li>
                    );
                }
                const open = expanded === r;
                const subId = `sub-${r.replace('.', '-')}`;
                const subLinks = (
                    <ul className={compact ? 'ml-6 mt-1 space-y-1 border-l-2 border-gold-200 pb-1 pl-3' : 'space-y-1 rounded-2xl border border-primary-100 bg-white p-2 shadow-[0_18px_40px_-14px_rgba(11,77,42,0.3)]'}>
                        {!compact && <li className="px-3 pb-1 pt-1.5 text-[11px] font-bold uppercase tracking-wider text-gold-700">Pilih tipe paket</li>}
                        {children.map(({ label: l, params, icon: Icon, text: t }) => (
                            <li key={l}>
                                <Link href={route(r, params)} onClick={onNavigate}
                                    className="group flex items-center gap-3 rounded-xl px-3 py-2 transition hover:bg-primary-50 focus-visible:bg-primary-50 focus-visible:outline-none">
                                    <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-primary-100 text-primary-700"><Icon className="h-4 w-4" aria-hidden="true" /></span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-semibold text-neutral-900">{l}</span>
                                        <span className="block truncate text-xs text-neutral-600">{t}</span>
                                    </span>
                                    <ChevronRight className="h-4 w-4 shrink-0 text-neutral-400 transition group-hover:translate-x-0.5 group-hover:text-primary-700" aria-hidden="true" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                );
                return (
                    <li key={r} className={compact ? undefined : 'relative'}>
                        <button type="button" onClick={(e) => toggle(r, e.currentTarget)} aria-expanded={open} aria-controls={subId}
                            className={cn(row, open && 'bg-primary-50')}>
                            {thumb(image, r)}{caption(label, text)}
                            {compact
                                ? <ChevronDown className={cn('h-4 w-4 shrink-0 text-primary-700 transition-transform', open && 'rotate-180')} aria-hidden="true" />
                                : <ChevronRight className={cn('h-4 w-4 shrink-0 text-primary-700 transition-transform', open && 'translate-x-0.5')} aria-hidden="true" />}
                        </button>
                        <AnimatePresence initial={false}>
                            {open && (compact ? (
                                <motion.div id={subId} className="overflow-hidden" initial={{ height: 0, opacity: 0 }} animate={{ height: 'auto', opacity: 1 }} exit={{ height: 0, opacity: 0 }} transition={{ duration: 0.2 }}>
                                    {subLinks}
                                </motion.div>
                            ) : (
                                <motion.div id={subId} className="absolute left-full top-0 z-10 w-[17rem] pl-4"
                                    initial={{ opacity: 0, x: -8 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -8 }} transition={{ duration: 0.18 }}>
                                    {subLinks}
                                </motion.div>
                            ))}
                        </AnimatePresence>
                    </li>
                );
            })}
        </>
    );
}

interface NavServicesProps {
    active: boolean;
    onHome: boolean;
    onSection: () => void;
}

/** Menu "Layanan Kami" desktop: terbuka saat hover / klik / fokus keyboard, tutup dengan Esc atau klik di luar. */
export default function NavServices({ active, onHome, onSection }: NavServicesProps) {
    const [open, setOpen] = useState(false);
    const [shift, setShift] = useState(0);
    const ref = useRef<HTMLLIElement>(null);
    useEffect(() => { if (!open) setShift(0); }, [open]);

    useEffect(() => {
        if (!open) return;
        const outside = (e: MouseEvent) => { if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false); };
        const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false); };
        document.addEventListener('mousedown', outside);
        document.addEventListener('keydown', esc);
        return () => { document.removeEventListener('mousedown', outside); document.removeEventListener('keydown', esc); };
    }, [open]);

    return (
        <li ref={ref} className="relative" onMouseEnter={() => setOpen(true)} onMouseLeave={() => setOpen(false)}
            onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node)) setOpen(false); }}>
            {active && <motion.span layoutId="nav-active" className="absolute inset-0 rounded-full bg-primary-100" transition={{ type: 'spring', stiffness: 380, damping: 32 }} />}
            <button type="button" onClick={() => setOpen((o) => !o)} aria-expanded={open} aria-haspopup="true"
                className={cn('relative flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 xl:px-4',
                    active || open ? 'text-primary-900' : 'text-neutral-600 hover:text-primary-700')}>
                Layanan Kami
                <ChevronDown className={cn('h-3.5 w-3.5 transition-transform', open && 'rotate-180')} aria-hidden="true" />
            </button>
            <AnimatePresence>
                {open && (
                    <motion.div className="absolute left-1/2 top-full z-50 w-80 pt-3"
                        initial={{ opacity: 0, x: '-50%', y: -6 }} animate={{ opacity: 1, x: '-50%', y: 0, marginLeft: -shift }} exit={{ opacity: 0, x: '-50%', y: -6 }} transition={{ duration: 0.18 }}>
                        <ul className="rounded-2xl border border-primary-100 bg-white p-2 shadow-[0_18px_40px_-14px_rgba(11,77,42,0.3)]">
                            <ServiceMenuItems onNavigate={() => setOpen(false)} onShift={setShift} />
                            <li className="mt-1 border-t border-primary-100 pt-1">
                                {onHome ? (
                                    <a href="#layanan" onClick={(e) => { e.preventDefault(); setOpen(false); onSection(); }}
                                        className="block rounded-xl px-3 py-2 text-center text-xs font-bold text-primary-700 hover:bg-primary-50">Lihat semua layanan</a>
                                ) : (
                                    <Link href={`${route('home')}#layanan`} className="block rounded-xl px-3 py-2 text-center text-xs font-bold text-primary-700 hover:bg-primary-50">Lihat semua layanan</Link>
                                )}
                            </li>
                        </ul>
                    </motion.div>
                )}
            </AnimatePresence>
        </li>
    );
}
