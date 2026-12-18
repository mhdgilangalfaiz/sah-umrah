import { Link } from '@inertiajs/react';
import { BedDouble, CalendarDays, Plane, PlaneTakeoff, Star } from 'lucide-react';
import { date, rupiah } from '@/lib/format';
import { Badge, CoverImage, cx } from './ui';

const TYPE_LABEL = { hemat: 'Hemat', reguler: 'Reguler', plus: 'Plus', vip: 'VIP' };

/**
 * Penanda tiket pesawat: harga "termasuk tiket PP" vs "tanpa tiket" (land arrangement) bisa selisih belasan juta,
 * jadi dibuat mencolok di kartu & halaman detail agar jamaah tidak salah membandingkan harga.
 */
export function TicketTag({ p, className, compact = false }) {
    // compact: kartu 2 kolom di HP → label lebih pendek & kecil
    const size = compact ? 'gap-1 px-1.5 py-0.5 text-[11px] sm:gap-1.5 sm:px-2.5 sm:py-1 sm:text-xs' : 'gap-1.5 px-2.5 py-1 text-xs';
    const label = (short, full) => (compact ? <><span className="sm:hidden">{short}</span><span className="hidden sm:inline">{full}</span></> : full);
    return p.includes_flight === false ? (
        <span className={cx('inline-flex items-center rounded-lg bg-amber-50 font-bold text-amber-800 ring-1 ring-inset ring-amber-200', size, className)}>
            <PlaneTakeoff className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{label('Tanpa tiket', 'Tanpa tiket pesawat')}
        </span>
    ) : (
        <span className={cx('inline-flex items-center rounded-lg bg-emerald-50 font-bold text-emerald-800 ring-1 ring-inset ring-emerald-200', size, className)}>
            <Plane className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />{label('Termasuk tiket', 'Termasuk tiket pesawat PP')}
        </span>
    );
}

export function PackageCard({ p }) {
    const next = p.upcoming_departures?.[0];
    const remaining = next?.remaining ?? 0;
    return (
        <Link href={route('packages.show', p.slug)} className="card group flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lift">
            <div className="relative overflow-hidden bg-slate-50">
                {p.cover_url
                    // Poster tampil utuh; tinggi kartu mengikuti rasio poster
                    ? <img src={p.cover_url} alt={`Poster ${p.name}`} loading="lazy" className="block h-auto w-full transition duration-500 group-hover:scale-[1.03]" />
                    : <div className="aspect-[16/10]"><CoverImage src={null} alt={p.name} /></div>}
                {/* Label di atas gambar hanya untuk sampul bawaan, agar tidak menutupi isi poster */}
                {!p.cover_url && (
                    <div className="absolute left-3 top-3 flex gap-2">
                        <Badge className="bg-white/95 text-brand-800 ring-white">{TYPE_LABEL[p.type] ?? p.type}</Badge>
                        <Badge className="bg-brand-800/90 text-white ring-brand-800">{p.duration_days} Hari</Badge>
                    </div>
                )}
                {/* penanda jadwal: terlihat tanpa harus membuka detail paket */}
                {!p.flexible_date && (
                    <div className={cx('absolute left-2 top-2 rounded-lg px-1.5 py-0.5 text-[11px] font-bold shadow sm:left-3 sm:top-3 sm:px-2.5 sm:py-1 sm:text-xs', next ? 'bg-emerald-600 text-white' : 'bg-slate-700/90 text-white', !p.cover_url && 'top-11 sm:top-12')}>
                        {next ? '✓ Ada jadwal' : 'Belum ada jadwal'}
                    </div>
                )}
                {next && !p.flexible_date && (
                    <div className={cx('absolute bottom-2 right-2 rounded-lg px-1.5 py-0.5 text-[11px] font-semibold shadow sm:bottom-3 sm:right-3 sm:px-2.5 sm:py-1 sm:text-xs', !next.unlimited && remaining <= 10 ? 'bg-red-600 text-white' : 'bg-white/95 text-slate-700')}>
                        {next.unlimited ? 'Kuota fleksibel' : `Sisa ${remaining} kursi`}
                    </div>
                )}
            </div>
            {/* HP: 2 kartu per baris → isi diringkas; detail lengkap mulai layar sm */}
            <div className="flex flex-1 flex-col p-2.5 sm:p-4">
                {p.cover_url && (
                    <div className="mb-2 hidden gap-2 sm:flex">
                        {p.category === 'private' ? <Badge className="bg-sky-50 text-sky-700 ring-sky-200">Private</Badge> : <Badge className="bg-emerald-50 text-emerald-700 ring-emerald-200">Grup</Badge>}
                        <Badge className="bg-gold-50 text-gold-800 ring-gold-200">{TYPE_LABEL[p.type] ?? p.type}</Badge>
                        <Badge className="bg-brand-50 text-brand-800 ring-brand-200">{p.duration_days} Hari</Badge>
                    </div>
                )}
                <h3 className="line-clamp-2 text-sm leading-snug group-hover:text-brand-700 sm:line-clamp-none sm:text-base">{p.name}</h3>
                <p className="mt-1 text-[11px] text-slate-500 sm:hidden">{p.duration_days} Hari · {p.flexible_date ? 'Tanggal bebas' : next ? date(next.departure_date) : 'Jadwal segera hadir'}</p>
                <div className="mt-2.5 hidden space-y-1 text-xs text-slate-600 sm:block">
                    <p className="flex items-center gap-2"><CalendarDays className="h-4 w-4 text-gold-500" />{p.flexible_date ? 'Tanggal keberangkatan bebas (pilih sendiri)' : next ? `Berangkat ${date(next.departure_date)}` : 'Jadwal segera hadir'}</p>
                    {p.includes_flight === false
                        ? <p className="flex items-center gap-2"><PlaneTakeoff className="h-4 w-4 text-gold-500" />Bebas pilih kota keberangkatan & maskapai</p>
                        : <p className="flex items-center gap-2">{p.airline_logo ? <img src={p.airline_logo} alt={p.airline} className="h-5 w-auto max-w-[90px] object-contain" /> : <Plane className="h-4 w-4 text-gold-500" />}{p.airline} · dari {p.departure_city}</p>}
                    <p className="flex items-center gap-2"><BedDouble className="h-4 w-4 text-gold-500" /><span className="truncate">Makkah: {p.hotel_makkah}</span><span className="flex shrink-0 text-gold-400">{Array.from({ length: p.hotel_makkah_star }).map((_, i) => <Star key={i} className="h-3 w-3 fill-current" />)}</span></p>
                    <p className="flex items-center gap-2"><BedDouble className="h-4 w-4 text-gold-500" /><span className="truncate">Madinah: {p.hotel_madinah}</span><span className="flex shrink-0 text-gold-400">{Array.from({ length: p.hotel_madinah_star }).map((_, i) => <Star key={i} className="h-3 w-3 fill-current" />)}</span></p>
                </div>
                <TicketTag p={p} compact className="mb-2 mt-2 self-start sm:mb-3 sm:mt-3" />
                <div className="mt-auto flex items-center justify-between gap-1.5 border-t border-slate-100 pt-2 sm:items-end sm:pt-3">
                    <div className="min-w-0">
                        <p className="hidden text-xs text-slate-500 sm:block">Mulai dari</p>
                        <p className="text-xs font-bold text-brand-700 sm:text-lg">{rupiah(p.price_quad)}<span className="hidden text-xs font-medium text-slate-500 sm:inline"> /orang</span></p>
                        <p className="hidden text-[11px] text-slate-500 sm:block">DP {rupiah(p.min_deposit)}/jamaah</p>
                    </div>
                    <span className="btn-gold shrink-0 rounded-lg px-2 py-1 text-[11px] font-bold uppercase tracking-wide sm:btn-sm sm:px-3 sm:text-xs">Detail</span>
                </div>
            </div>
        </Link>
    );
}

// Kartu penerbangan (sekali jalan / PP, transit, sisa seat) ada di FlightOffer.jsx
export { FlightCard } from './FlightOffer';
