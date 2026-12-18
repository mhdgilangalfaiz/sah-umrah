import { ArrowLeftRight, ArrowRight, Clock, Luggage, Plane, PlaneLanding, PlaneTakeoff, RefreshCw } from 'lucide-react';
import { date, dateTime, rupiah, time } from '@/lib/format';
import { cx } from './ui';

export const CLASS_LABEL = { ekonomi: 'Ekonomi', bisnis: 'Bisnis', first: 'First' };

/** Status seat: warna & teks dipakai konsisten di kartu, tabel, dan panel admin. */
export function seatStatus(available, pax = 1) {
    if (available <= 0) return { label: 'Habis', tone: 'bg-slate-100 text-slate-500 ring-slate-200', bar: 'bg-slate-300', text: 'text-slate-500' };
    if (available < pax) return { label: `Sisa ${available}`, tone: 'bg-red-50 text-red-700 ring-red-200', bar: 'bg-red-500', text: 'text-red-600' };
    if (available <= 5) return { label: 'Hampir habis', tone: 'bg-red-50 text-red-700 ring-red-200', bar: 'bg-red-500', text: 'text-red-600' };
    if (available <= 15) return { label: 'Terbatas', tone: 'bg-amber-50 text-amber-800 ring-amber-200', bar: 'bg-amber-500', text: 'text-amber-700' };
    return { label: 'Tersedia', tone: 'bg-emerald-50 text-emerald-700 ring-emerald-200', bar: 'bg-emerald-500', text: 'text-emerald-700' };
}

export function TripBadges({ f, className = '', compact = false }) {
    const stops = f.itinerary?.outbound?.stops ?? f.transit_count;
    return (
        <div className={cx('flex flex-wrap font-semibold', compact ? 'gap-1 text-[11px]' : 'gap-1.5 text-[11px]', className)}>
            <span className={cx('inline-flex items-center gap-1 rounded-full px-2 py-0.5 ring-1', f.trip_type === 'pp' ? 'bg-brand-700 text-white ring-brand-700' : 'bg-white text-brand-800 ring-brand-200')}>
                {f.trip_type === 'pp' ? <><ArrowLeftRight className="h-3 w-3" />Pulang-Pergi{f.trip_days ? <b className="ml-0.5">· {f.trip_days}D</b> : null}</> : <><ArrowRight className="h-3 w-3" />Sekali Jalan</>}
            </span>
            <span className={cx('rounded-full px-2 py-0.5 ring-1', stops ? 'bg-amber-50 text-amber-800 ring-amber-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200')}>
                {stops ? `${stops}x Transit` : 'Langsung'}
            </span>
            {!compact && <span className="rounded-full bg-slate-100 px-2 py-0.5 text-slate-600 ring-1 ring-slate-200">{CLASS_LABEL[f.cabin_class] ?? f.cabin_class}</span>}
        </div>
    );
}

/** Satu arah perjalanan: jam berangkat — garis rute dengan titik transit — jam tiba. */
export function ItineraryRow({ dir, label, icon: Icon = PlaneTakeoff }) {
    if (!dir) return null;
    const first = dir.legs[0];
    const last = dir.legs[dir.legs.length - 1];
    return (
        <div>
            <p className="mb-1.5 flex items-center justify-between gap-1.5 text-[11px] text-slate-500 sm:justify-start">
                <span className="flex items-center gap-1.5 font-bold uppercase tracking-wide"><Icon className="h-3.5 w-3.5 text-brand-600" />{label}<span className="hidden sm:inline">·</span></span>
                <span className="font-semibold text-slate-600 sm:font-bold sm:uppercase sm:tracking-wide sm:text-slate-500">{date(dir.depart_at, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })}</span>
            </p>
            <div className="flex items-center gap-2 sm:gap-3">
                <div className="w-[4.5rem] shrink-0">
                    <p className="whitespace-nowrap text-lg font-bold leading-none text-slate-900 sm:text-xl">{time(dir.depart_at)}</p>
                    <p className="mt-1 text-xs font-bold text-slate-600">{first.origin_code}</p>
                    <p className="truncate text-[11px] text-slate-400">{first.origin_city}</p>
                </div>
                <div className="flex min-w-0 flex-1 flex-col items-center">
                    <span className="flex items-center gap-1 text-[11px] text-slate-500"><Clock className="h-3 w-3" />{dir.duration}</span>
                    <div className="relative my-1.5 flex w-full items-center">
                        <span className="h-0.5 flex-1 rounded bg-brand-200" />
                        {dir.layovers.map((l) => (
                            <span key={l.code} className="flex flex-1 items-center">
                                <span className="relative grid place-items-center">
                                    <span className="h-2.5 w-2.5 rounded-full border-2 border-amber-500 bg-white" />
                                    <span className="absolute top-3 hidden whitespace-nowrap sm:block text-[11px] font-bold text-amber-700">{l.code}</span>
                                </span>
                                <span className="h-0.5 flex-1 rounded bg-brand-200" />
                            </span>
                        ))}
                        <Plane className="ml-1 h-4 w-4 text-brand-600" />
                    </div>
                    <span className={cx('mt-1.5 text-center text-[11px] leading-tight sm:mt-2', dir.stops ? 'text-amber-700' : 'text-emerald-700')}>
                        {dir.stops ? dir.layovers.map((l) => `Transit di ${l.city}`).join(' · ') : 'Penerbangan langsung'}
                    </span>
                </div>
                <div className="w-[4.5rem] shrink-0 text-right">
                    <p className="whitespace-nowrap text-lg font-bold leading-none text-slate-900 sm:text-xl">{time(dir.arrive_at)}{dir.next_day > 0 && <sup className="ml-0.5 text-[11px] font-bold text-red-600">+{dir.next_day}</sup>}</p>
                    <p className="mt-1 text-xs font-bold text-slate-600">{last.destination_code}</p>
                    <p className="truncate text-[11px] text-slate-400">{last.destination_city}</p>
                </div>
            </div>
            <p className="mt-1.5 hidden text-[11px] text-slate-400 sm:block">{dir.legs.map((l) => `${l.flight_number || '-'} ${l.origin_code}–${l.destination_code}`).join('  ·  ')}</p>
        </div>
    );
}

/** Panel sisa seat yang menonjol (angka besar + bar alokasi bila diketahui). */
export function SeatPanel({ f, pax = 1, className = '' }) {
    const s = seatStatus(f.seats_available, pax);
    const pct = f.seats_total ? Math.max(0, Math.min(100, (f.seats_available / f.seats_total) * 100)) : null;
    return (
        <div className={cx('rounded-xl p-3 ring-1', s.tone, className)}>
            <div className="flex items-baseline justify-between gap-2">
                <span className="text-[11px] font-bold uppercase tracking-wide">Sisa seat</span>
                <span className="text-[11px] font-semibold">{s.label}</span>
            </div>
            <p className={cx('mt-0.5 text-3xl font-extrabold leading-none tabular-nums', s.text)}>
                {Math.max(0, f.seats_available)}
                {f.seats_total ? <span className="text-sm font-semibold text-slate-400"> / {f.seats_total}</span> : <span className="text-sm font-semibold"> kursi</span>}
            </p>
            {pct !== null && <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-white/70"><div className={cx('h-full rounded-full', s.bar)} style={{ width: `${pct}%` }} /></div>}
        </div>
    );
}

/** Logo maskapai (dipaskan ke kotak tanpa terpotong); tanpa logo → kode maskapai. */
export function AirlineMark({ f, className = '' }) {
    if (f.airline_logo) {
        return (
            <div className={cx('grid h-9 w-16 shrink-0 place-items-center rounded-xl bg-white p-1 ring-1 ring-slate-100 sm:h-11 sm:w-20', className)}>
                <img src={f.airline_logo} alt={f.airline} loading="lazy" className="max-h-full max-w-full object-contain" />
            </div>
        );
    }
    return <div className={cx('grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-brand-50 text-sm font-bold text-brand-700 sm:h-11 sm:w-11 sm:text-base', className)}>{f.airline_code || <PlaneTakeoff className="h-5 w-5" />}</div>;
}

export function SeatUpdated({ at, className = '' }) {
    if (!at) return null;
    return <span className={cx('inline-flex items-center gap-1', className)}><RefreshCw className="h-3 w-3" />Seat diperbarui {dateTime(at)}</span>;
}

/** booked: dipakai di halaman pesanan → sembunyikan stok seat publik, tampilkan jumlah seat yang dibeli */
export function FlightCard({ f, pax = 1, action, footer, booked = false }) {
    const it = f.itinerary ?? {};
    const s = seatStatus(f.seats_available, pax);
    return (
        <div className={cx('card overflow-hidden', !booked && f.seats_available <= 0 && 'opacity-75')}>
            <div className="grid gap-3 p-3 sm:gap-4 sm:p-5 lg:grid-cols-[minmax(0,1fr)_240px]">
                <div className="min-w-0">
                    <div className="mb-2 flex items-center justify-between gap-2 sm:mb-4 sm:flex-wrap">
                        <div className="flex min-w-0 items-center gap-2.5 sm:gap-3">
                            <AirlineMark f={f} />
                            <div className="min-w-0">
                                <p className="truncate text-sm font-bold text-slate-900 sm:text-base sm:font-semibold">{f.airline}</p>
                                <p className="hidden text-xs font-semibold text-brand-700 sm:block">{f.route_label}</p>
                            </div>
                        </div>
                        {/* HP: rute di sudut kanan atas */}
                        <p className="shrink-0 text-right text-[11px] font-semibold leading-tight text-brand-700 sm:hidden">{f.route_label}</p>
                        <TripBadges f={f} className="hidden sm:flex" />
                    </div>
                    <TripBadges f={f} compact className="mb-3 sm:hidden" />
                    <div className="space-y-2 sm:space-y-4">
                        <div className="rounded-xl bg-slate-50 p-2.5 ring-1 ring-slate-100 sm:rounded-none sm:bg-transparent sm:p-0 sm:ring-0"><ItineraryRow dir={it.outbound} label="Berangkat" icon={PlaneTakeoff} /></div>
                        {it.inbound && <div className="rounded-xl bg-slate-50 p-2.5 ring-1 ring-slate-100 sm:rounded-none sm:border-t sm:border-dashed sm:border-slate-200 sm:bg-transparent sm:p-0 sm:pt-4 sm:ring-0"><ItineraryRow dir={it.inbound} label="Kembali" icon={PlaneLanding} /></div>}
                    </div>
                </div>

                {/* HP: harga di kiri, sisa seat di atas tombol di kanan */}
                <div className="flex items-center justify-between gap-3 sm:hidden">
                    <div className="min-w-0">
                        <p className="text-[11px] font-medium uppercase tracking-wide text-slate-500">Harga /{booked ? 'seat' : 'orang'}{f.trip_type === 'pp' ? ' · PP' : ''}</p>
                        <p className="text-xl font-extrabold leading-tight text-brand-800">{rupiah(f.price)}</p>
                        {pax > 1 && <p className="text-[11px] text-slate-500">Total {pax} {booked ? 'seat' : 'org'}: <b className="text-slate-700">{rupiah(f.price * pax)}</b></p>}
                    </div>
                    <div className="flex w-32 shrink-0 flex-col items-stretch gap-1.5">
                        {booked
                            ? <span className="text-center text-[11px] font-bold text-brand-800">{pax} seat dipesan</span>
                            : <span className={cx('text-center text-[11px] font-bold', s.text)}>{f.seats_available > 0 ? <>Sisa {f.seats_available}{f.seats_total ? `/${f.seats_total}` : ''} seat</> : 'Seat habis'}</span>}
                        {action}
                    </div>
                </div>

                {/* Tablet: harga, sisa seat & tombol dalam satu baris ringkas */}
                <div className="hidden items-center gap-3 border-t border-slate-100 pt-3 sm:flex lg:hidden">
                    <div className="min-w-0 flex-1">
                        <p className="text-lg font-extrabold leading-tight text-brand-800">{rupiah(f.price)}<span className="text-xs font-medium text-slate-500"> /{booked ? 'seat' : 'org'}{f.trip_type === 'pp' ? ' PP' : ''}</span></p>
                        {booked
                            ? <p className="text-xs font-semibold text-brand-800">{pax} seat dipesan</p>
                            : <p className={cx('text-xs font-semibold', s.text)}>Sisa {Math.max(0, f.seats_available)}{f.seats_total ? `/${f.seats_total}` : ''} seat · {s.label}</p>}
                        {pax > 1 && <p className="text-[11px] text-slate-500">Total {pax} {booked ? 'seat' : 'org'}: <b className="text-slate-700">{rupiah(f.price * pax)}</b></p>}
                    </div>
                    {action && <div className="w-32 shrink-0">{action}</div>}
                </div>

                <div className="hidden flex-col gap-3 lg:flex lg:justify-center lg:border-l lg:border-slate-100 lg:pl-5">
                    {booked ? (
                        <div className="rounded-xl bg-brand-50 p-3 ring-1 ring-brand-100">
                            <span className="text-[11px] font-bold uppercase tracking-wide text-brand-800">Seat dipesan</span>
                            <p className="mt-0.5 text-3xl font-extrabold leading-none tabular-nums text-brand-800">{pax}<span className="text-sm font-semibold"> seat</span></p>
                        </div>
                    ) : <SeatPanel f={f} pax={pax} />}
                    <div>
                        <p className="text-[11px] text-slate-500">Harga per {booked ? 'seat' : 'orang'}{f.trip_type === 'pp' ? ' (PP)' : ''}</p>
                        <p className="text-2xl font-extrabold text-brand-800">{rupiah(f.price)}</p>
                        {pax > 1 && <p className="text-xs text-slate-500">Total {pax} {booked ? 'seat' : 'org'}: <b className="text-slate-700">{rupiah(f.price * pax)}</b></p>}
                    </div>
                    {action}
                </div>
            </div>
            {/* Bagasi & kebijakan refund sejajar satu baris (HP: tanpa wrap, font mengecil) */}
            <div className="flex flex-nowrap items-center gap-x-2 border-t border-slate-100 bg-slate-50/70 px-3 py-2 text-[11px] text-slate-500 sm:flex-wrap sm:gap-x-4 sm:gap-y-1 sm:px-5 sm:py-2.5 sm:text-xs">
                <span className="flex shrink-0 items-center gap-1 whitespace-nowrap text-xs"><Luggage className="h-3 w-3 sm:h-3.5 sm:w-3.5" />Bagasi {f.baggage_kg} kg + kabin {f.cabin_baggage_kg} kg</span>
                {!booked && <SeatUpdated at={f.seats_updated_at} className="hidden sm:inline-flex" />}
                {footer}
            </div>
        </div>
    );
}
