import { ArrowRight, ArrowLeftRight, CalendarDays, Users } from 'lucide-react';
import { cx } from '@/Components/ui';
import { date } from '@/lib/format';

/** Logo maskapai; tanpa logo → inisial nama */
export function AirlineLogo({ src, name, className = 'h-10 w-20' }) {
    if (src) return <img src={src} alt={name ?? ''} className={cx('rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200', className)} />;
    const initials = (name ?? '?').split(/\s+/).map((w) => w[0]).join('').slice(0, 3).toUpperCase();
    return <span className={cx('grid place-items-center rounded-lg bg-brand-50 text-sm font-bold text-brand-700 ring-1 ring-brand-100', className)}>{initials}</span>;
}

/**
 * Ringkasan tiket (pengajuan alur baru): maskapai, asal → tujuan, tanggal pergi/pulang, jumlah penumpang.
 * `trip` = FlightOrder::tripSummary() dari server.
 */
export function TripCard({ trip, pax, children, className = '' }) {
    return (
        <div className={cx('card card-pad', className)}>
            <div className="flex flex-wrap items-center gap-3">
                <AirlineLogo src={trip.logo} name={trip.airline} />
                <div className="min-w-0">
                    <p className="font-semibold">{trip.airline}</p>
                    <p className="text-xs text-slate-500">{trip.round_trip ? 'Pulang-pergi (PP)' : 'Sekali jalan'}</p>
                </div>
            </div>
            <div className="mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-3 rounded-xl bg-sand-50 p-3">
                <div><p className="text-xl font-bold text-brand-800">{trip.origin_code}</p><p className="text-xs text-slate-500">{trip.origin_city}</p></div>
                {trip.round_trip ? <ArrowLeftRight className="h-5 w-5 text-gold-600" /> : <ArrowRight className="h-5 w-5 text-gold-600" />}
                <div className="text-right"><p className="text-xl font-bold text-brand-800">{trip.destination_code}</p><p className="text-xs text-slate-500">{trip.destination_city}</p></div>
            </div>
            <div className="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-sm text-slate-600">
                <span className="inline-flex items-center gap-1.5"><CalendarDays className="h-4 w-4 text-brand-600" />Berangkat <b className="text-slate-800">{trip.depart ? date(trip.depart) : '-'}</b></span>
                {trip.round_trip && <span className="inline-flex items-center gap-1.5"><CalendarDays className="h-4 w-4 text-brand-600" />Pulang <b className="text-slate-800">{trip.return ? date(trip.return) : '-'}</b></span>}
                {pax != null && <span className="inline-flex items-center gap-1.5"><Users className="h-4 w-4 text-brand-600" /><b className="text-slate-800">{pax}</b> penumpang</span>}
            </div>
            {children}
        </div>
    );
}
