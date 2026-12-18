import { router } from '@inertiajs/react';
import { ArrowRight, CalendarDays, Info, MapPin, Minus, Plane, Plus, Send } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import PublicLayout from '@/Layouts/PublicLayout';
import FilterSelect from '@/Components/FilterSelect';
import { AirlineLogo } from '@/Components/TicketTrip';
import { Empty, cx } from '@/Components/ui';
import { date, rupiah } from '@/lib/format';

/**
 * Tiket Pesawat — form pengajuan di atas (maskapai, tanggal pergi/pulang, dari, ke, jumlah penumpang),
 * daftar rute yang kami layani + perkiraan harga per orang di bawahnya.
 * Rute & harga diatur admin; harga final dikonfirmasi admin setelah pengajuan dikirim.
 */
export default function Flights({ routes = [], airlines = [], airports = [], minDate }) {
    const byCode = useMemo(() => Object.fromEntries(airports.map((a) => [a.code, a])), [airports]);
    const formRef = useRef(null);
    const [f, setF] = useState({ airline: (airlines.find((a) => a.has_routes) ?? airlines[0])?.id ?? '', dari: '', rute: '', berangkat: '', pp: false, pulang: '', penumpang: 1 });
    const [errors, setErrors] = useState({});
    const set = (patch) => { setF((s) => ({ ...s, ...patch })); setErrors({}); };

    const airlineRoutes = routes.filter((r) => r.airline_id === Number(f.airline));
    const countries = [...new Set(airlineRoutes.map((r) => r.origin_country))];
    const originOptions = airports.filter((a) => countries.includes(a.country));
    const originCountry = byCode[f.dari]?.country;
    const destOptions = airlineRoutes.filter((r) => r.origin_country === originCountry);
    const picked = routes.find((r) => r.id === Number(f.rute));
    const unit = picked ? (f.pp ? picked.price_pp : picked.price_oneway) : null;
    const pax = Math.max(1, Number(f.penumpang) || 1);

    // ganti maskapai/asal → tujuan yang tidak tersedia dikosongkan
    const chooseAirline = (id) => {
        const rs = routes.filter((r) => r.airline_id === Number(id));
        const keepOrigin = rs.some((r) => r.origin_country === byCode[f.dari]?.country);
        set({ airline: id, dari: keepOrigin ? f.dari : '', rute: rs.some((r) => r.id === Number(f.rute)) ? f.rute : '' });
    };
    const chooseOrigin = (code) => set({ dari: code, rute: picked && picked.origin_country === byCode[code]?.country ? f.rute : '' });

    // pilih dari daftar rute di bawah → isi form lalu gulir ke atas
    const pickRoute = (r) => {
        const home = airports.find((a) => a.country === r.origin_country && a.code === 'KNO') ?? airports.find((a) => a.country === r.origin_country);
        set({ airline: r.airline_id, rute: r.id, dari: byCode[f.dari]?.country === r.origin_country ? f.dari : home?.code ?? '' });
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const submit = (e) => {
        e.preventDefault();
        const err = {};
        if (!f.airline) err.airline = 'Pilih maskapai.';
        if (!f.dari) err.dari = 'Pilih kota asal.';
        if (!f.rute) err.rute = 'Pilih tujuan.';
        if (!f.berangkat) err.berangkat = 'Isi tanggal berangkat.';
        else if (f.berangkat < minDate) err.berangkat = `Paling cepat ${date(minDate)} (minimal 7 hari dari hari ini).`;
        if (f.pp && !f.pulang) err.pulang = 'Isi tanggal pulang.';
        else if (f.pp && f.pulang < f.berangkat) err.pulang = 'Tanggal pulang tidak boleh sebelum tanggal berangkat.';
        if (Object.keys(err).length) return setErrors(err);
        router.get(route('checkout.flight'), { rute: f.rute, dari: f.dari, berangkat: f.berangkat, ...(f.pp ? { pulang: f.pulang } : {}), penumpang: pax });
    };

    return (
        <PublicLayout title="Tiket Pesawat">
            <section className="relative overflow-hidden bg-brand-900 pb-28 pt-12 text-white">
                <div className="absolute inset-0 bg-pattern opacity-40" />
                <div className="container-app relative">
                    <h1 className="text-3xl text-white sm:text-4xl">Tiket Pesawat</h1>
                    <p className="mt-2 max-w-2xl text-brand-100">Isi rencana perjalanan Anda, kirim permohonan, dan tim kami mengecek harga terkini maskapai lalu mengirimkan invoice. Pembayaran bisa DP lalu dicicil sampai lunas.</p>
                </div>
            </section>

            <div className="container-app relative -mt-20 pb-12">
                <form ref={formRef} onSubmit={submit} className="card scroll-mt-24 space-y-5 p-4 sm:p-6">
                    {airlines.length === 0 ? (
                        <Empty icon={Plane} title="Belum ada rute tiket yang dibuka" text="Silakan hubungi kami melalui Pusat Bantuan untuk pemesanan tiket." />
                    ) : (<>
                        <div>
                            <p className="label">Pilih maskapai</p>
                            <div className="flex flex-wrap gap-2">
                                {airlines.map((a) => (
                                    <button type="button" key={a.id} onClick={() => chooseAirline(a.id)}
                                        className={cx('flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold transition', Number(f.airline) === a.id ? 'border-brand-600 bg-brand-50 text-brand-800 ring-1 ring-brand-600' : 'border-slate-200 text-slate-700 hover:border-slate-300')}>
                                        <AirlineLogo src={a.logo} name={a.name} className="h-8 w-16" />{a.name}
                                    </button>
                                ))}
                            </div>
                            {errors.airline && <p className="error">{errors.airline}</p>}
                            {f.airline && airlineRoutes.length === 0 && (
                                <p className="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 ring-1 ring-amber-200">Rute & jadwal penerbangan maskapai ini belum tersedia. Silakan pilih maskapai lain atau tanyakan ke admin melalui Pusat Bantuan.</p>
                            )}
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div>
                                <label className="label" htmlFor="tk-dari"><MapPin className="mr-1 inline h-3.5 w-3.5 text-gold-500" />Dari</label>
                                <FilterSelect id="tk-dari" label="Kota asal" value={f.dari} onChange={chooseOrigin} disabled={airlineRoutes.length === 0}
                                    options={[{ value: '', label: 'Pilih kota asal' }, ...originOptions.map((a) => ({ value: a.code, label: `${a.city} (${a.code})${countries.length > 1 ? ` — ${a.country}` : ''}` }))]} />
                                {errors.dari && <p className="error">{errors.dari}</p>}
                            </div>
                            <div>
                                <label className="label" htmlFor="tk-ke"><MapPin className="mr-1 inline h-3.5 w-3.5 text-gold-500" />Ke</label>
                                <FilterSelect id="tk-ke" label="Tujuan" value={f.rute} disabled={!f.dari} onChange={(v) => set({ rute: v })}
                                    options={[{ value: '', label: f.dari ? (destOptions.length ? 'Pilih tujuan' : 'Tidak ada tujuan dari kota ini') : 'Pilih kota asal dulu' },
                                        ...destOptions.map((r) => ({ value: r.id, label: `${r.destination_city} (${r.destination_code}) — ${r.destination_country}` }))]} />
                                {errors.rute && <p className="error">{errors.rute}</p>}
                            </div>
                        </div>

                        <div className="grid gap-4 md:grid-cols-[1fr_1fr_auto]">
                            <div>
                                <label className="label" htmlFor="tk-pergi"><CalendarDays className="mr-1 inline h-3.5 w-3.5 text-gold-500" />Tanggal berangkat</label>
                                <input id="tk-pergi" type="date" className={cx('input', errors.berangkat && 'border-red-400')} min={minDate} value={f.berangkat}
                                    onChange={(e) => set({ berangkat: e.target.value, pulang: f.pulang && f.pulang < e.target.value ? '' : f.pulang })} />
                                {errors.berangkat ? <p className="error">{errors.berangkat}</p> : <p className="mt-1 text-xs text-slate-500">Minimal 7 hari dari hari ini (paling cepat {date(minDate)}).</p>}
                            </div>
                            <div>
                                <label className="label flex items-center gap-2">
                                    <input type="checkbox" checked={f.pp} onChange={(e) => set({ pp: e.target.checked, pulang: e.target.checked ? f.pulang : '' })} />
                                    Pulang-pergi — tanggal pulang
                                </label>
                                <input type="date" className={cx('input', errors.pulang && 'border-red-400')} disabled={!f.pp} min={f.berangkat || minDate} value={f.pulang}
                                    onChange={(e) => set({ pulang: e.target.value })} aria-label="Tanggal pulang" />
                                {errors.pulang ? <p className="error">{errors.pulang}</p> : <p className="mt-1 text-xs text-slate-500">{f.pp ? 'Boleh di hari yang sama atau setelah tanggal berangkat.' : 'Centang bila sekalian tiket pulang.'}</p>}
                            </div>
                            <div>
                                <label className="label">Jumlah penumpang</label>
                                <div className="flex items-center gap-1.5">
                                    <button type="button" onClick={() => set({ penumpang: Math.max(1, pax - 1) })} className="btn-outline h-[42px] w-10 !p-0" aria-label="Kurangi"><Minus className="h-4 w-4" /></button>
                                    <input type="number" min={1} max={999} inputMode="numeric" className="input w-20 text-center font-semibold" value={f.penumpang}
                                        onChange={(e) => set({ penumpang: e.target.value })} onBlur={() => set({ penumpang: Math.min(999, pax) })} aria-label="Jumlah penumpang" />
                                    <button type="button" onClick={() => set({ penumpang: Math.min(999, pax + 1) })} className="btn-outline h-[42px] w-10 !p-0" aria-label="Tambah"><Plus className="h-4 w-4" /></button>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="text-sm">
                                {picked ? (unit ? (<>
                                    <p className="text-slate-500">Perkiraan {rupiah(unit)}/orang × {pax} penumpang</p>
                                    <p className="text-xl font-bold text-brand-700">± {rupiah(unit * pax)}</p>
                                </>) : <p className="text-slate-600">Harga {f.pp ? 'pulang-pergi' : ''} rute ini dikonfirmasi admin setelah pengajuan.</p>)
                                    : <p className="text-slate-500">Pilih maskapai, kota asal & tujuan untuk melihat perkiraan biaya.</p>}
                            </div>
                            <button className="btn-primary px-6 py-3">Lanjutkan<ArrowRight className="h-4 w-4" /></button>
                        </div>
                        <p className="flex items-start gap-1.5 text-xs text-slate-500"><Info className="mt-0.5 h-3.5 w-3.5 shrink-0" />Harga di website adalah perkiraan. Harga final mengikuti harga maskapai saat permohonan diproses dan tertera di invoice.</p>
                    </>)}
                </form>

                {routes.length > 0 && (
                    <section className="mt-10">
                        <h2 className="font-sans text-lg font-semibold">Rute & layanan tiket kami</h2>
                        <p className="note mt-0.5 text-slate-500">Perkiraan harga per orang. Klik <b>Pilih</b> untuk mengisi form di atas.</p>
                        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {routes.map((r) => (
                                <div key={r.id} className="card flex flex-col p-4">
                                    <div className="flex items-center gap-3">
                                        <AirlineLogo src={r.logo} name={r.airline} className="h-10 w-20" />
                                        <p className="min-w-0 font-semibold leading-tight">{r.airline}</p>
                                    </div>
                                    <p className="mt-3 flex flex-wrap items-center gap-1.5 text-sm font-medium text-slate-700">
                                        {r.origin_country}<ArrowRight className="h-3.5 w-3.5 text-gold-600" />{r.destination_city} <span className="text-slate-400">({r.destination_code})</span>
                                    </p>
                                    {r.note && <p className="mt-1 text-xs text-slate-500">{r.note}</p>}
                                    <div className="mt-3 grid grid-cols-2 gap-2 text-sm">
                                        <div className="rounded-lg bg-sand-50 p-2"><p className="text-[11px] text-slate-500">Sekali jalan</p><p className="font-bold text-brand-700">{rupiah(r.price_oneway)}</p></div>
                                        <div className="rounded-lg bg-sand-50 p-2"><p className="text-[11px] text-slate-500">Pulang-pergi</p><p className="font-bold text-brand-700">{r.price_pp ? rupiah(r.price_pp) : <span className="text-xs font-medium text-slate-500">Tanya admin</span>}</p></div>
                                    </div>
                                    <button type="button" onClick={() => pickRoute(r)} className="btn-outline btn-sm mt-3 w-full"><Send className="h-3.5 w-3.5" />Pilih</button>
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
