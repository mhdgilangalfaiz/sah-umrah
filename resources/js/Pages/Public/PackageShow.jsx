import { Link, usePage } from '@inertiajs/react';
import { BedDouble, Calculator, CalendarDays, CheckCircle2, Clock, FileText, MapPin, Plane, PlaneTakeoff, Star, X, XCircle, ZoomIn } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import PublicLayout from '@/Layouts/PublicLayout';
import BackButton from '@/Components/BackButton';
import { Badge, CoverImage, cx } from '@/Components/ui';
import { TicketTag } from '@/Components/Cards';
import { addDaysIso, date, daysUntil, rupiah } from '@/lib/format';

export default function PackageShow({ package: p, roomTypes, payment, flexible = null }) {
    const { auth } = usePage().props;
    const hasItinerary = (p.itinerary ?? []).length > 0;
    const [tab, setTab] = useState(hasItinerary ? 'itinerary' : 'fasilitas');
    const [zoom, setZoom] = useState(false);
    // kamar default = tipe pertama yang dijual (paket bisa saja tidak menjual Quad)
    const [room, setRoom] = useState(() => ['quad', 'triple', 'double'].find((k) => ({ quad: p.price_quad, triple: p.price_triple, double: p.price_double })[k] > 0) ?? 'quad');
    const [pax, setPax] = useState(1);
    const [depId, setDepId] = useState(p.upcoming_departures.find((d) => d.remaining > 0)?.id);
    const [img, setImg] = useState(0);

    const prices = { quad: p.price_quad, triple: p.price_triple, double: p.price_double };
    const price = prices[room];
    // harga 0 = tipe kamar tidak dijual online (mis. brosur hanya mencantumkan Quad)
    const rooms = Object.entries(roomTypes).filter(([k]) => prices[k] > 0);
    const hiddenRooms = Object.entries(roomTypes).filter(([k]) => !(prices[k] > 0)).map(([, l]) => l.split(' ')[0]);
    const noFlight = p.includes_flight === false;
    // Umrah Private: jamaah memilih tanggal keberangkatan sendiri
    const [customDate, setCustomDate] = useState('');
    // Tanggal yang diketik manual tidak dibatasi kalender (min/max) → cek sendiri agar tanggal lampau / di luar rentang tidak bisa dipesan
    const dateError = flexible && customDate
        ? (!/^\d{4}-\d{2}-\d{2}$/.test(customDate) ? 'Format tanggal tidak valid.'
            : customDate < flexible.min ? `Tanggal terlalu dekat atau sudah lewat. Paling cepat ${date(flexible.min)}.`
                : customDate > flexible.max ? `Paling lambat ${date(flexible.max)}.` : null)
        : null;
    const dep = flexible
        ? (customDate && !dateError ? { departure_date: customDate, return_date: addDaysIso(customDate, Math.max(1, p.duration_days) - 1), remaining: 10, unlimited: true } : undefined)
        : p.upcoming_departures.find((d) => d.id === depId);
    // Batas pelunasan H-30: masih > 7 hari lagi → boleh dicicil, selain itu wajib lunas
    const settleBy = dep ? addDaysIso(dep.departure_date, -payment.settlement_days) : null;
    const mustPayFull = dep ? daysUntil(dep.departure_date) - payment.settlement_days <= 7 : false;

    // Simulasi cicilan
    const sim = useMemo(() => {
        const total = price * pax;
        const deposit = Math.min(total, p.min_deposit * (payment.deposit_per_pax ? pax : 1));
        const days = dep ? daysUntil(dep.departure_date) - payment.settlement_days : 0;
        const months = Math.max(1, Math.min(6, Math.floor(days / 30)));
        const per = Math.floor((total - deposit) / months / 1000) * 1000;
        return { total, deposit, months, per, last: total - deposit - per * (months - 1), canInstall: days > 7 };
    }, [price, pax, dep, p.min_deposit, payment]);

    const images = [p.cover_url, ...(p.gallery_urls ?? [])].filter(Boolean);

    return (
        <PublicLayout title={p.name}>
            <div className="container-app pb-8 pt-0 sm:pt-2">
                <BackButton fallback={route('packages.index', { kategori: p.category })} className="mb-3 sm:mb-4" />
                <div className="grid gap-8 lg:grid-cols-[1fr_380px]">
                    <div className="min-w-0 space-y-6">
                        {/* Poster paket — ukuran kartu mengikuti rasio poster (potret, persegi, maupun lanskap) */}
                        <div>
                            {images[img] ? (
                                <button type="button" onClick={() => setZoom(true)} className="group relative mx-auto block w-fit max-w-full cursor-zoom-in overflow-hidden rounded-2xl border border-slate-200/70 bg-white shadow-soft">
                                    <img src={images[img]} alt={`Poster ${p.name}`} className="block h-auto max-h-[85vh] w-auto max-w-full" />
                                    <span className="absolute bottom-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-slate-900/70 px-3 py-1.5 text-xs font-medium text-white opacity-0 transition group-hover:opacity-100">
                                        <ZoomIn className="h-3.5 w-3.5" /> Perbesar
                                    </span>
                                </button>
                            ) : (
                                <div className="card overflow-hidden"><div className="aspect-[16/8]"><CoverImage src={null} alt={p.name} /></div></div>
                            )}
                            {images.length > 1 && (
                                <div className="mt-3 flex justify-center gap-2 overflow-x-auto scrollbar-none">
                                    {images.map((src, i) => <button key={i} onClick={() => setImg(i)} className={cx('h-20 shrink-0 overflow-hidden rounded-lg ring-2', img === i ? 'ring-brand-600' : 'ring-transparent opacity-70 hover:opacity-100')}><img src={src} alt="" className="h-full w-auto" /></button>)}
                                </div>
                            )}
                        </div>
                        {zoom && images[img] && <Lightbox src={images[img]} alt={`Poster ${p.name}`} onClose={() => setZoom(false)} />}

                        <div>
                            <div className="flex flex-wrap gap-2"><Badge className={p.category === 'private' ? 'bg-sky-50 text-sky-700 ring-sky-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200'}>{p.category === 'private' ? 'UMRAH PRIVATE' : 'UMRAH GRUP'}</Badge><Badge className="bg-gold-50 text-gold-800 ring-gold-200">{p.type.toUpperCase()}</Badge><Badge className="bg-brand-50 text-brand-800 ring-brand-200">{p.duration_days} Hari</Badge></div>
                            <h1 className="mt-3 text-3xl sm:text-4xl">{p.name}</h1>
                            <p className="mt-3 whitespace-pre-line leading-relaxed text-slate-600">{p.description || p.summary}</p>
                        </div>

                        {noFlight ? (
                            <div className="flex gap-3 rounded-2xl bg-amber-50 p-3 ring-1 ring-inset ring-amber-200 sm:p-4">
                                <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-100 text-amber-700 sm:h-10 sm:w-10"><PlaneTakeoff className="h-4 w-4 sm:h-5 sm:w-5" aria-hidden="true" /></span>
                                <div className="note min-w-0 text-amber-900">
                                    <p className="font-bold">Harga belum termasuk tiket pesawat</p>
                                    <p className="mt-0.5">Paket ini hanya mencakup hotel & transportasi di Tanah Suci, jadi harganya lebih murah. Anda bebas berangkat dari kota mana pun dengan maskapai pilihan sendiri. Tiket pulang-pergi bisa diurus sendiri atau dipesan lewat menu{' '}
                                        <Link href={route('flights.index')} className="font-semibold underline underline-offset-2">Tiket Pesawat</Link>.</p>
                                </div>
                            </div>
                        ) : (
                            <div className="flex gap-3 rounded-2xl bg-emerald-50 p-3 ring-1 ring-inset ring-emerald-200 sm:p-4">
                                <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-700 sm:h-10 sm:w-10"><Plane className="h-4 w-4 sm:h-5 sm:w-5" aria-hidden="true" /></span>
                                <div className="note min-w-0 text-emerald-900">
                                    <p className="font-bold">Harga sudah termasuk tiket pesawat pulang-pergi</p>
                                    <p className="mt-0.5">{p.airline ? `Maskapai ${p.airline}, ` : ''}berangkat dari {p.departure_city}. Anda tidak perlu memesan tiket lagi.</p>
                                </div>
                            </div>
                        )}

                        {(p.hotel_makkah || p.hotel_madinah) && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                {p.hotel_makkah && <Hotel city="Makkah" name={p.hotel_makkah} star={p.hotel_makkah_star} distance={p.hotel_makkah_distance} />}
                                {p.hotel_madinah && <Hotel city="Madinah" name={p.hotel_madinah} star={p.hotel_madinah_star} distance={p.hotel_madinah_distance} />}
                            </div>
                        )}

                        <div className="card">
                            <div className="flex overflow-x-auto border-b border-slate-100 scrollbar-none">
                                {[hasItinerary && ['itinerary', 'Itinerary'], ['fasilitas', 'Fasilitas'], ['dokumen', 'Syarat Dokumen'], ['jadwal', 'Jadwal & Kuota']].filter(Boolean).map(([k, l]) => (
                                    <button key={k} onClick={() => setTab(k)} className={cx('shrink-0 border-b-2 px-5 py-3.5 text-sm font-semibold', tab === k ? 'border-gold-400 text-brand-800' : 'border-transparent text-slate-500')}>{l}</button>
                                ))}
                            </div>
                            <div className="card-pad">
                                {tab === 'itinerary' && (
                                    <ol className="relative space-y-6 border-l-2 border-gold-200 pl-6">
                                        {(p.itinerary ?? []).map((it) => (
                                            <li key={it.day} className="relative">
                                                <span className="absolute -left-[37px] grid h-7 w-7 place-items-center rounded-full bg-brand-700 text-xs font-bold text-white">{it.day}</span>
                                                <p className="font-semibold text-slate-900">Hari {it.day} — {it.title}</p>
                                                <p className="mt-1 text-sm text-slate-600">{it.description}</p>
                                            </li>
                                        ))}
                                    </ol>
                                )}
                                {tab === 'fasilitas' && (
                                    <div className={cx('grid gap-6', p.excludes?.length > 0 && 'sm:grid-cols-2')}>
                                        <div><p className="mb-3 font-semibold">Termasuk</p><ul className="space-y-2">{(p.facilities ?? []).map((f) => <li key={f} className="flex gap-2 text-sm"><CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />{f}</li>)}</ul></div>
                                        {p.excludes?.length > 0 && <div><p className="mb-3 font-semibold">Tidak termasuk</p><ul className="space-y-2">{p.excludes.map((f) => <li key={f} className="flex gap-2 text-sm"><XCircle className="h-4 w-4 shrink-0 text-red-500" />{f}</li>)}</ul></div>}
                                    </div>
                                )}
                                {tab === 'dokumen' && <ul className="space-y-2">{(p.document_requirements ?? []).map((d) => <li key={d} className="flex gap-2 text-sm"><FileText className="h-4 w-4 shrink-0 text-gold-500" />{d}</li>)}</ul>}
                                {tab === 'jadwal' && flexible && (
                                    <div className="flex gap-3 rounded-xl bg-sky-50 p-4 text-sm leading-relaxed text-sky-900 ring-1 ring-inset ring-sky-200">
                                        <CalendarDays className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                                        <p><b>Tanggal keberangkatan bebas.</b> Paket private berangkat sesuai tanggal pilihan Anda sendiri, tanpa menunggu rombongan. Pilih tanggal di panel pemesanan, paling cepat {date(flexible.min)} (agar ada waktu pelunasan H-{payment.settlement_days}) dan paling lambat {date(flexible.max)}. Kuota fleksibel.</p>
                                    </div>
                                )}
                                {tab === 'jadwal' && !flexible && (
                                    <div className="space-y-2">
                                        {p.upcoming_departures.length === 0 && <p className="text-sm text-slate-500">Belum ada jadwal keberangkatan yang dibuka. Silakan hubungi kami melalui Pusat Bantuan untuk info jadwal terbaru.</p>}
                                        {p.upcoming_departures.map((d) => (
                                            <div key={d.id} className="flex items-center justify-between rounded-xl border border-slate-100 p-3 text-sm">
                                                <span className="flex items-center gap-2"><CalendarDays className="h-4 w-4 text-gold-500" />{date(d.departure_date)} – {date(d.return_date)}</span>
                                                <span className={cx('font-semibold', !d.unlimited && d.remaining <= 10 ? 'text-red-600' : 'text-emerald-700')}>{d.unlimited ? 'Kuota fleksibel' : d.remaining > 0 ? `Sisa ${d.remaining} / ${d.quota}` : 'Penuh'}</span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Panel pemesanan */}
                    <aside className="space-y-4 lg:sticky lg:top-24 lg:self-start">
                        <div className="card card-pad">
                            <p className="text-xs text-slate-500">Harga per jamaah</p>
                            <p className="text-3xl font-bold text-brand-700">{rupiah(price)}</p>
                            <TicketTag p={p} className="mt-2" />
                            <div className="mt-5 space-y-4">
                                <div>
                                    {flexible ? (
                                        <>
                                            <label htmlFor="tanggal-berangkat" className="label">Tanggal keberangkatan</label>
                                            <input id="tanggal-berangkat" type="date" className="input" min={flexible.min} max={flexible.max} value={customDate} onChange={(e) => setCustomDate(e.target.value)} />
                                            {dateError ? <p className="error">{dateError}</p> : (
                                                <p className="note mt-1.5 text-slate-500">
                                                    {dep ? <>Pulang {date(dep.return_date)} ({p.duration_days} hari). </> : null}
                                                    Pilih sendiri tanggalnya, paling cepat {date(flexible.min)}.
                                                </p>
                                            )}
                                        </>
                                    ) : (
                                        <>
                                            <p className="label">Jadwal keberangkatan</p>
                                            <select className="input" value={depId ?? ''} onChange={(e) => setDepId(Number(e.target.value))}>
                                                {p.upcoming_departures.length === 0 && <option>Belum ada jadwal</option>}
                                                {p.upcoming_departures.map((d) => <option key={d.id} value={d.id} disabled={d.remaining <= 0}>{date(d.departure_date)} — {d.unlimited ? 'kuota fleksibel' : d.remaining > 0 ? `sisa ${d.remaining} kursi` : 'penuh'}</option>)}
                                            </select>
                                        </>
                                    )}
                                    {/* Skema bayar langsung terlihat begitu tanggal dipilih */}
                                    {dep && (
                                        <p className={cx('mt-2 rounded-lg px-3 py-2 text-xs', mustPayFull ? 'bg-amber-50 text-amber-900' : 'bg-emerald-50 text-emerald-900')}>
                                            {mustPayFull
                                                ? <><b>Wajib bayar lunas.</b> Keberangkatan sudah dekat (batas pelunasan H-{payment.settlement_days}).</>
                                                : <><b>Bisa dicicil.</b> Bayar deposit dulu, cicil kapan saja, lunas paling lambat {date(settleBy)}.</>}
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <p className="label">Tipe kamar</p>
                                    <div className={cx('grid gap-2', rooms.length === 1 ? 'grid-cols-1' : rooms.length === 2 ? 'grid-cols-2' : 'grid-cols-3')}>
                                        {rooms.map(([k, l]) => (
                                            <button key={k} onClick={() => setRoom(k)} className={cx('rounded-xl border p-2 text-center text-xs', room === k ? 'border-brand-600 bg-brand-50 font-semibold text-brand-800' : 'border-slate-200 text-slate-600')}>
                                                {l.split(' ')[0]}<span className="block text-xs text-slate-500">{l.match(/\((.*)\)/)?.[1]}</span>
                                            </button>
                                        ))}
                                    </div>
                                    {hiddenRooms.length > 0 && <p className="note mt-1.5 text-slate-500">Kamar {hiddenRooms.join(' / ')}: hubungi admin untuk harga.</p>}
                                </div>
                                <div>
                                    <p className="label">Jumlah jamaah</p>
                                    <div className="flex items-center gap-3">
                                        <button onClick={() => setPax(Math.max(1, pax - 1))} className="btn-outline h-10 w-10 !p-0">−</button>
                                        <span className="w-10 text-center text-lg font-bold">{pax}</span>
                                        <button onClick={() => setPax(Math.min(10, pax + 1, dep?.remaining ?? 10))} className="btn-outline h-10 w-10 !p-0">+</button>
                                    </div>
                                </div>
                            </div>
                            <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                                <span className="text-sm text-slate-600">Total</span>
                                <span className="text-xl font-bold">{rupiah(sim.total)}</span>
                            </div>
                            {dep && dep.remaining > 0 ? (
                                <Link href={route('checkout.package', { package: p.slug, ...(flexible ? { tanggal: customDate } : { departure: depId }), kamar: room, jamaah: pax })} className="btn-primary mt-4 w-full py-3">
                                    {auth.user ? 'Pesan Sekarang' : 'Masuk untuk Memesan'}
                                </Link>
                            ) : (
                                <button disabled className="btn-primary mt-4 w-full py-3">{dep ? 'Kuota penuh' : flexible ? 'Pilih tanggal keberangkatan dulu' : 'Belum ada jadwal keberangkatan'}</button>
                            )}
                            <p className="mt-2 text-center text-xs text-slate-500">Wajib login — semua transaksi tercatat di akun Anda.</p>
                        </div>

                        <div className="card card-pad">
                            <p className="flex items-center gap-2 font-semibold"><Calculator className="h-4 w-4 text-gold-500" />Simulasi cicilan</p>
                            {!dep ? (
                                <p className="mt-2 text-sm text-slate-500">{flexible ? 'Pilih tanggal keberangkatan untuk melihat simulasi cicilan.' : 'Simulasi tersedia setelah jadwal keberangkatan dibuka.'}</p>
                            ) : sim.canInstall ? (
                                <div className="mt-3 space-y-2 text-sm">
                                    <Row k={`Deposit awal${payment.deposit_per_pax ? ` (${pax} × ${rupiah(p.min_deposit)})` : ''}`} v={rupiah(sim.deposit)} strong />
                                    <Row k="Sisa tagihan" v={rupiah(sim.total - sim.deposit)} />
                                    <Row k={`Contoh ${sim.months}× cicilan`} v={`± ${rupiah(sim.per)}/bln`} />
                                    <p className="note rounded-lg bg-sand-100 p-2 text-slate-600">Nominal cicilan bebas (min. {rupiah(payment.min_installment)}) — wajib lunas H-{payment.settlement_days} sebelum keberangkatan ({dep && date(new Date(new Date(dep.departure_date).getTime() - payment.settlement_days * 864e5))}).</p>
                                </div>
                            ) : (
                                <p className="mt-2 text-sm text-amber-700">Keberangkatan sudah dekat — hanya tersedia pembayaran lunas, karena pelunasan wajib paling lambat H-{payment.settlement_days} sebelum keberangkatan.</p>
                            )}
                        </div>
                        {noFlight
                            ? <div className="card flex items-center gap-3 p-4 text-sm text-slate-600"><PlaneTakeoff className="h-5 w-5 text-gold-500" />Tiket pesawat tidak termasuk · bebas pilih kota & maskapai</div>
                            : <div className="card flex items-center gap-3 p-4 text-sm text-slate-600">{p.airline_logo ? <img src={p.airline_logo} alt={p.airline} className="h-8 w-auto max-w-[120px] object-contain" /> : <Plane className="h-5 w-5 text-gold-500" />}{p.airline ? `${p.airline} · berangkat` : 'Berangkat'} dari {p.departure_city}</div>}
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}

const Row = ({ k, v, strong }) => <div className="flex justify-between gap-3"><span className="text-slate-500">{k}</span><span className={strong ? 'font-bold text-brand-700' : 'font-semibold'}>{v}</span></div>;

function Hotel({ city, name, star, distance }) {
    return (
        <div className="card flex gap-4 p-5">
            <div className="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-gold-50 text-gold-600"><BedDouble className="h-6 w-6" /></div>
            <div className="min-w-0">
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Hotel {city}</p>
                <p className="font-semibold text-slate-900">{name}</p>
                <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500"><span className="flex text-gold-400">{Array.from({ length: star }).map((_, i) => <Star key={i} className="h-3 w-3 fill-current" />)}</span>{distance && <><MapPin className="h-3 w-3" />{/pelataran|dari|ke /i.test(distance) ? distance : `${distance} dari ${city === 'Makkah' ? 'Masjidil Haram' : 'Masjid Nabawi'}`}</>}</p>
            </div>
        </div>
    );
}

function Lightbox({ src, alt, onClose }) {
    useEffect(() => {
        const esc = (e) => e.key === 'Escape' && onClose();
        document.addEventListener('keydown', esc);
        document.body.style.overflow = 'hidden';
        return () => { document.removeEventListener('keydown', esc); document.body.style.overflow = ''; };
    }, [onClose]);
    return (
        <div className="fixed inset-0 z-[60] grid place-items-center bg-slate-950/85 p-4 animate-pop" onClick={onClose} role="dialog" aria-modal="true">
            <button onClick={onClose} className="absolute right-4 top-4 rounded-full bg-white/10 p-2 text-white hover:bg-white/20" aria-label="Tutup"><X className="h-6 w-6" /></button>
            <img src={src} alt={alt} className="max-h-[94vh] max-w-full rounded-lg shadow-2xl" onClick={(e) => e.stopPropagation()} />
        </div>
    );
}
