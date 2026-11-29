import { Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, CircleCheckBig, FileWarning, Wallet, type LucideIcon } from 'lucide-react';
import { cn, formatDate, formatRupiah } from '@/Components/landing/lib';
import type { ActiveTrip, CalendarEvent, DashboardStats } from './types';

interface Step {
    key: string;
    icon: LucideIcon;
    title: string;
    detail: string;
    cta: string;
    href: string;
    tone: 'danger' | 'warn' | 'info' | 'ok';
}

const TONE = {
    danger: { box: 'border-red-200 bg-gradient-to-br from-red-50 to-white', icon: 'bg-red-100 text-red-600', btn: 'from-red-600 to-red-700 shadow-red-600/25' },
    warn: { box: 'border-amber-200 bg-gradient-to-br from-[#FFF7E6] to-white', icon: 'bg-amber-100 text-amber-700', btn: 'from-primary-700 to-primary-900 shadow-primary-700/25' },
    info: { box: 'border-sky-200 bg-gradient-to-br from-sky-50 to-white', icon: 'bg-sky-100 text-sky-700', btn: 'from-primary-700 to-primary-900 shadow-primary-700/25' },
    ok: { box: 'border-primary-100 bg-gradient-to-br from-primary-50 to-white', icon: 'bg-primary-100 text-primary-700', btn: 'from-primary-700 to-primary-900 shadow-primary-700/25' },
} as const;

const todayIso = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date());

/**
 * "Langkah Berikutnya": apa yang perlu jamaah lakukan sekarang, paling mendesak di atas.
 * Urutan: pembayaran terlambat → pembayaran berikutnya → dokumen → (bila semua beres) siap berangkat.
 * Tidak tampil bila jamaah belum punya pesanan apa pun.
 */
export default function NextStep({ stats, trip, events }: { stats: DashboardStats; trip: ActiveTrip | null; events: CalendarEvent[] }) {
    const today = todayIso();
    const steps: Step[] = [];

    const pay = events
        .filter((e) => (e.type === 'installment' || e.type === 'deadline') && (e.date >= today || e.overdue))
        .sort((a, b) => Number(!!b.overdue) - Number(!!a.overdue) || a.date.localeCompare(b.date))[0];
    if (pay) {
        const amount = pay.amount ?? stats.outstanding;
        steps.push({
            key: 'pay', icon: pay.overdue ? AlertTriangle : Wallet, tone: pay.overdue ? 'danger' : 'warn',
            title: pay.overdue ? 'Terlambat bayar' : pay.type === 'deadline' ? 'Pelunasan berikutnya' : 'Cicilan berikutnya',
            detail: `${amount ? `${formatRupiah(amount)} · ` : ''}${pay.overdue ? 'jatuh tempo' : 'paling lambat'} ${formatDate(pay.date)}`,
            cta: 'Bayar Sekarang', href: pay.url,
        });
    }
    if (stats.documents_pending > 0) {
        steps.push({
            key: 'docs', icon: FileWarning, tone: 'info',
            title: 'Lengkapi dokumen',
            detail: `${stats.documents_pending} dokumen belum terverifikasi`,
            cta: 'Cek Dokumen', href: route('customer.documents.index'),
        });
    }
    if (steps.length === 0 && trip) {
        steps.push({
            key: 'ready', icon: CircleCheckBig, tone: 'ok',
            title: 'Semua beres, siap berangkat!',
            detail: trip.days_left >= 0 ? `Keberangkatan H-${trip.days_left} · ${formatDate(trip.departure_date)}` : trip.package,
            cta: 'Lihat Detail', href: trip.url,
        });
    }
    if (steps.length === 0) return null;

    return (
        <section aria-labelledby="next-step-title">
            <h2 id="next-step-title" className="mb-2 px-1 text-xs font-extrabold uppercase tracking-wider text-primary-700">Langkah Berikutnya</h2>
            <div className="space-y-2">
                {steps.slice(0, 2).map((s) => {
                    const t = TONE[s.tone];
                    const Icon = s.icon;
                    return (
                        <div key={s.key} className={cn('flex items-center gap-3 rounded-2xl border p-3 shadow-[0_8px_24px_-18px_rgba(11,77,42,0.45)] sm:p-4', t.box)}>
                            <span className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-full sm:h-11 sm:w-11', t.icon)}><Icon className="h-5 w-5" aria-hidden="true" /></span>
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-jakarta text-sm font-extrabold text-neutral-900 sm:text-base">{s.title}</p>
                                <p className="line-clamp-2 text-xs leading-snug text-neutral-600 sm:text-sm">{s.detail}</p>
                            </div>
                            <Link href={s.href}
                                className={cn('group inline-flex shrink-0 items-center gap-1.5 rounded-full bg-gradient-to-r px-3.5 py-2 text-xs font-bold text-white shadow-md transition hover:shadow-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 sm:px-5 sm:text-sm', t.btn)}>
                                {s.cta}<ArrowRight className="hidden h-4 w-4 transition-transform group-hover:translate-x-0.5 sm:block" aria-hidden="true" />
                            </Link>
                        </div>
                    );
                })}
            </div>
        </section>
    );
}
