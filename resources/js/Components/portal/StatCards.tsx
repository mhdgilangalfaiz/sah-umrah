import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { cn, formatRupiah } from '@/Components/landing/lib';
import { Stagger, StaggerItem } from '@/Components/landing/motion';
import type { DashboardStats } from './types';

interface StatDef {
    label: string;
    value: string;
    unit?: string;
    href: string;
    /** foto latar kartu (memenuhi bagian atas, memudar ke warna kartu di bawah) */
    image: string;
    tone: { bg: string; arrow: string };
    /** posisi foto di dalam lingkaran (HP) agar objek utamanya terlihat */
    focus?: string;
}

/**
 * Empat kartu ringkasan bergaya foto: Umrah (Ka'bah), Tiket (boarding pass), Visa (stempel), Sisa Tagihan (struk).
 * Foto di atas memudar ke warna pastel kartu; label + angka di kiri bawah; tombol panah bulat di kanan atas.
 * 2 kolom di HP & tablet, 4 sejajar mulai 1280px.
 */
export default function StatCards({ stats, overdue = false }: { stats: DashboardStats; /** ada cicilan/pelunasan yang lewat jatuh tempo */ overdue?: boolean }) {
    const items: StatDef[] = [
        { label: 'Umrah', value: String(stats.umrah), unit: 'Paket', href: route('customer.bookings.index'), image: '/images/portal/stat-umrah.webp',
            tone: { bg: 'bg-[#EAF3EA]', arrow: 'text-primary-900' } },
        { label: 'Tiket', value: String(stats.tiket), unit: 'Tiket', href: route('customer.flight-orders.index'), image: '/images/portal/stat-tiket.webp', focus: 'object-[92%_70%]',
            tone: { bg: 'bg-[#DEF0FD]', arrow: 'text-sky-900' } },
        { label: 'Visa', value: String(stats.visa), unit: 'Visa', href: route('customer.visa.index'), image: '/images/portal/stat-visa.webp', focus: 'object-[30%_45%]',
            tone: { bg: 'bg-[#F8F1E2]', arrow: 'text-amber-700' } },
        { label: 'Sisa Tagihan', value: formatRupiah(stats.outstanding), href: route('customer.billing'), image: '/images/portal/stat-tagihan.webp', focus: 'object-[28%_60%]',
            tone: { bg: 'bg-[#FDE9EA]', arrow: 'text-red-600' } },
    ];

    return (
        <>
        {/* HP: 4 tombol bulat berfoto dalam satu baris (hemat tempat); nominal tagihan diringkas, mis. Rp55 jt */}
        <Stagger gap={0.06} className="grid grid-cols-4 gap-2 sm:hidden">
            {items.map((s) => (
                <StaggerItem key={s.label}>
                    <Link href={s.href} aria-label={`${s.label}: ${s.value}${s.unit ? ` ${s.unit}` : ''}${!s.unit && overdue ? ', terlambat bayar' : ''}`}
                        className="group flex flex-col items-center rounded-2xl px-0.5 py-1 text-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        <span className="relative transition group-active:scale-95">
                            {!s.unit && overdue && (
                                /* pembayaran lewat jatuh tempo: cincin neon merah berputar mengelilingi lingkaran Tagihan */
                                <span aria-hidden="true" className="absolute -inset-[4px] rounded-full">
                                    <span className="absolute inset-0 rounded-full bg-[conic-gradient(from_0deg,transparent_0deg,#f87171_70deg,#fee2e2_115deg,#ef4444_165deg,transparent_235deg,transparent_360deg)] motion-safe:animate-[spin_2s_linear_infinite]" />
                                    <span className="absolute inset-0 rounded-full shadow-[0_0_16px_3px_rgba(239,68,68,0.55)] motion-safe:animate-pulse" />
                                </span>
                            )}
                            <span className={cn('relative block h-[3.75rem] w-[3.75rem] overflow-hidden rounded-full border-[3px] border-white shadow-[0_8px_20px_-10px_rgba(11,77,42,0.45)]', s.tone.bg)}>
                                <img src={s.image} alt="" loading="lazy" decoding="async" draggable={false} className={cn('h-full w-full select-none object-cover', s.focus)} />
                            </span>
                            {s.unit ? (
                                /* jumlah sebagai badge di pojok (hijau bila ada, abu bila 0) */
                                <span aria-hidden="true" className={cn('absolute -right-1 -top-1 grid h-5 min-w-[1.25rem] place-items-center rounded-full px-1 text-[11px] font-extrabold tabular-nums ring-2 ring-white',
                                    Number(s.value) > 0 ? 'bg-primary-700 text-white' : 'bg-slate-200 text-slate-600')}>{s.value}</span>
                            ) : stats.outstanding > 0 && !overdue && (
                                /* masih ada sisa tagihan (normal, belum terlambat): titik merah diam */
                                <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 h-4 w-4 rounded-full bg-red-500 ring-2 ring-white" />
                            )}
                        </span>
                        <span className="mt-1.5 block w-full truncate text-[11px] font-bold text-neutral-900">{s.unit ? s.label : 'Tagihan'}</span>
                        {!s.unit && (
                            <span className={cn('block w-full truncate font-jakarta text-xs font-extrabold leading-tight', stats.outstanding > 0 ? 'text-red-600' : 'text-primary-700')}>
                                {stats.outstanding > 0 ? compactRupiah(stats.outstanding) : 'Lunas'}
                            </span>
                        )}
                    </Link>
                </StaggerItem>
            ))}
        </Stagger>

        <Stagger gap={0.08} className="hidden grid-cols-2 gap-4 sm:grid xl:grid-cols-4">
            {items.map((s) => (
                <StaggerItem key={s.label}>
                    <Link href={s.href} aria-label={`${s.label}: ${s.value}${s.unit ? ` ${s.unit}` : ''}`}
                        className={cn('group relative block aspect-[3/2] overflow-hidden rounded-[1.35rem] border-[3px] border-white shadow-[0_10px_28px_-16px_rgba(11,77,42,0.4)] transition hover:-translate-y-0.5 hover:shadow-[0_16px_34px_-16px_rgba(11,77,42,0.45)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 sm:aspect-[5/2] xl:aspect-[16/9]', s.tone.bg)}>
                        <img src={s.image} alt="" loading="lazy" decoding="async" draggable={false}
                            className="absolute inset-x-0 top-0 h-[78%] w-full select-none object-cover object-center transition-transform duration-500 [mask-image:linear-gradient(to_bottom,#000_35%,transparent_92%)] group-hover:scale-[1.04]" />
                        <span className="absolute right-2 top-2 grid h-7 w-7 place-items-center rounded-full bg-white/95 shadow-md sm:right-3 sm:top-3 sm:h-8 sm:w-8">
                            <ChevronRight className={cn('h-4 w-4 transition-transform group-hover:translate-x-0.5', s.tone.arrow)} aria-hidden="true" />
                        </span>
                        <span className="absolute inset-x-3 bottom-2 sm:inset-x-4 sm:bottom-3">
                            <span className="block truncate font-jakarta text-[11px] font-extrabold uppercase tracking-wide text-neutral-900 sm:text-xs">{s.label}</span>
                            <span className="block whitespace-nowrap font-jakarta text-[clamp(0.95rem,4.3vw,1.25rem)] font-extrabold leading-tight tracking-tight text-neutral-900 sm:text-xl xl:text-[clamp(1rem,1.3vw,1.4rem)]">
                                {s.value}{s.unit && <span className="ml-1 font-semibold">{s.unit}</span>}
                            </span>
                        </span>
                    </Link>
                </StaggerItem>
            ))}
        </Stagger>
        </>
    );
}

/** Nominal ringkas untuk tombol bulat HP: Rp55 jt, Rp1,2 M, Rp750 rb. */
function compactRupiah(n: number): string {
    const fmt = (v: number) => v.toLocaleString('id-ID', { maximumFractionDigits: 1 });
    if (n >= 1e9) return `Rp${fmt(n / 1e9)} M`;
    if (n >= 1e6) return `Rp${fmt(n / 1e6)} jt`;
    if (n >= 1e3) return `Rp${fmt(n / 1e3)} rb`;
    return `Rp${n}`;
}
