import { Link, router } from '@inertiajs/react';
import { ArrowLeftRight, Info, LayoutGrid, List, MapPin, Search, Zap } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import PublicLayout from '@/Layouts/PublicLayout';
import { FlightCard, SeatUpdated, seatStatus } from '@/Components/FlightOffer';
import { Empty, cx } from '@/Components/ui';
import { date, rupiah, time } from '@/lib/format';

const REFRESH_MS = 30000; // ketersediaan seat dicek ulang otomatis tiap 30 detik

export default function Flights({ criteria, results, searched, airports, checkedAt, tripDays = [] }) {
    const [f, setF] = useState({
        asal: criteria.asal ?? 'KNO', tujuan: criteria.tujuan ?? 'JED', tanggal: criteria.tanggal ?? '',
        jenis: criteria.jenis ?? '', hari: criteria.hari ? String(criteria.hari) : '',
    });
    const [policy, setPolicy] = useState(null);
    const [view, setView] = useState(() => { try { return localStorage.getItem('flights.view') || 'kartu'; } catch { return 'kartu'; } });
    // jumlah seat tidak dipilih di sini — ditentukan pembeli di halaman pemesanan
    const pax = 1;

    const changeView = (v) => { setView(v); try { localStorage.setItem('flights.view', v); } catch { /* abaikan */ } };

    const search = (e) => {
        e.preventDefault();
        router.get(route('flights.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true });
    };

    // Seat berkurang realtime saat ada pembelian — muat ulang daftar secara berkala tanpa mengganggu pengguna
    useEffect(() => {
        const id = setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['results', 'checkedAt'], preserveScroll: true, preserveState: true });
        }, REFRESH_MS);
        return () => clearInterval(id);
    }, []);

    return (
        <PublicLayout title="Tiket Pesawat">
            <section className="relative overflow-hidden bg-brand-900 pb-28 pt-12 text-white">
                <div className="absolute inset-0 bg-pattern opacity-40" />
                <div className="container-app relative">
                    <h1 className="text-3xl text-white sm:text-4xl">Tiket Pesawat Umrah</h1>
                    <p className="mt-2 max-w-2xl text-brand-100">Pesan tiket keberangkatan umrah ke Jeddah dan Madinah dengan mudah. Tersedia pilihan sekali jalan maupun pulang-pergi, penerbangan langsung maupun transit, lengkap dengan informasi sisa kursi dan harga terkini.</p>
                </div>
            </section>

            <div className="container-app relative -mt-20">
                <form onSubmit={search} className="card grid gap-3 p-4 sm:p-5 md:grid-cols-[1fr_auto_1fr_1fr]">
                    <Airport label="Dari" value={f.asal} onChange={(v) => setF({ ...f, asal: v })} airports={airports} />
                    <button type="button" onClick={() => setF({ ...f, asal: f.tujuan, tujuan: f.asal })} className="btn-outline mx-auto h-10 w-10 self-end !p-0 md:mb-0.5" aria-label="Tukar asal dan tujuan"><ArrowLeftRight className="h-4 w-4" /></button>
                    <Airport label="Ke" value={f.tujuan} onChange={(v) => setF({ ...f, tujuan: v })} airports={airports} />
                    <div><label className="label">Tanggal berangkat</label><input type="date" className="input" value={f.tanggal} onChange={(e) => setF({ ...f, tanggal: e.target.value })} /></div>
                    <div className="grid grid-cols-2 gap-3 md:col-span-4 md:grid-cols-[1fr_1fr_auto]">
                        {/* memilih "Sekali jalan" mengosongkan filter lama perjalanan (khusus PP) */}
                        <div><label className="label">Jenis perjalanan</label><select className="input" value={f.jenis} onChange={(e) => setF({ ...f, jenis: e.target.value, hari: e.target.value === 'oneway' ? '' : f.hari })}><option value="">Semua</option><option value="oneway">Sekali jalan</option><option value="pp">Pulang-pergi (PP)</option></select></div>
                        {/* Lama perjalanan PP: "12D" = berangkat tgl 1, terbang pulang tgl 12 → memilih ini otomatis menampilkan tiket PP saja */}
                        <div>
                            <label className="label" htmlFor="flt-hari">Lama perjalanan (PP)</label>
                            <select id="flt-hari" className="input" value={f.hari} disabled={f.jenis === 'oneway'} onChange={(e) => setF({ ...f, hari: e.target.value, jenis: e.target.value ? 'pp' : f.jenis })}>
                                <option value="">Semua durasi</option>
                                {[...new Set([...tripDays, ...(f.hari ? [Number(f.hari)] : [])])].sort((a, b) => a - b).map((d) => <option key={d} value={d}>{d} hari ({d}D)</option>)}
                            </select>
                        </div>
                        <button className="btn-primary col-span-2 h-[42px] self-end px-6 md:col-span-1"><Search className="h-4 w-4" />Cari Seat</button>
                    </div>
                </form>

                <div className="mt-8 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 className="font-sans text-lg font-semibold">{searched ? `${results.length} seat penerbangan ditemukan` : 'Seat penerbangan terdekat'}</h2>
                        <p className="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">
                            <span className="relative flex h-2 w-2"><span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" /><span className="relative inline-flex h-2 w-2 rounded-full bg-emerald-500" /></span>
                            Sisa seat diperbarui otomatis · dicek {time(checkedAt)} WIB
                        </p>
                    </div>
                    <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1 text-sm">
                        {[['kartu', LayoutGrid, 'Kartu'], ['tabel', List, 'Tabel']].map(([k, Icon, l]) => (
                            <button key={k} type="button" onClick={() => changeView(k)} className={cx('inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 font-medium', view === k ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-100')}>
                                <Icon className="h-4 w-4" />{l}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="mt-4">
                    {results.length === 0 ? (
                        <div className="card"><Empty title="Tidak ada seat tersedia" text="Coba ubah tanggal (kami mencari ±3 hari), jenis perjalanan, atau rute lain. Anda juga dapat bertanya melalui Pusat Bantuan." /></div>
                    ) : view === 'tabel' ? (
                        <SeatTable rows={results} pax={pax} />
                    ) : (
                        <div className="space-y-4">
                            {results.map((fl) => (
                                <div key={fl.id}>
                                    <FlightCard f={fl} pax={pax}
                                        action={<PickButton f={fl} pax={pax} className="w-full py-2.5" />}
                                        footer={<button type="button" onClick={() => setPolicy(policy === fl.id ? null : fl.id)} className="ml-auto inline-flex items-center gap-1 whitespace-nowrap text-[10px] font-semibold text-brand-700 hover:underline sm:text-xs"><Info className="h-3 w-3 shrink-0 sm:h-3.5 sm:w-3.5" />Kebijakan refund & reschedule</button>} />
                                    {policy === fl.id && (
                                        <div className="mt-2 grid animate-fade-up gap-3 rounded-2xl bg-gold-50 p-4 text-sm ring-1 ring-gold-200 sm:grid-cols-2">
                                            <div><p className="font-semibold text-gold-900">Kebijakan Refund</p><p className="mt-1 text-gold-900/80">{fl.refund_policy || '-'}</p></div>
                                            <div><p className="font-semibold text-gold-900">Kebijakan Reschedule</p><p className="mt-1 text-gold-900/80">{fl.reschedule_policy || '-'}</p></div>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </PublicLayout>
    );
}

function PickButton({ f, pax, className = '' }) {
    if (f.seats_available <= 0) return <button disabled className={cx('btn cursor-not-allowed bg-slate-200 text-slate-500', className)}>Seat habis</button>;
    if (f.seats_available < pax) return <button disabled className={cx('btn cursor-not-allowed bg-slate-200 text-slate-500', className)}>Sisa {f.seats_available} seat</button>;
    return <Link href={route('checkout.flight', { flight: f.id, penumpang: pax })} className={cx('btn-primary', className)}><Zap className="h-4 w-4" />Pilih Seat</Link>;
}

/** Tampilan ringkas untuk agen: bandingkan tanggal, rute, sisa seat & harga dalam satu tabel. */
function SeatTable({ rows, pax }) {
    return (
        <div className="card overflow-hidden">
            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead className="bg-brand-800 text-left text-xs uppercase tracking-wide text-white">
                        <tr>
                            <th className="px-4 py-3">Berangkat</th><th className="px-4 py-3">Maskapai</th><th className="px-4 py-3">Rute</th>
                            <th className="px-4 py-3">Kembali</th><th className="px-4 py-3 text-center">Sisa seat</th><th className="px-4 py-3 text-right">Harga / org</th><th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {rows.map((f) => {
                            const s = seatStatus(f.seats_available, pax);
                            const out = f.itinerary?.outbound;
                            const back = f.itinerary?.inbound;
                            return (
                                <tr key={f.id} className={cx('align-top hover:bg-brand-50/40', f.seats_available <= 0 && 'opacity-60')}>
                                    <td className="whitespace-nowrap px-4 py-3">
                                        <p className="font-semibold">{date(f.depart_at, { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' })}</p>
                                        <p className="text-xs text-slate-500">{time(f.depart_at)} – {time(f.arrive_at)}{out?.next_day > 0 && ` (+${out.next_day})`} · {f.duration_label}</p>
                                    </td>
                                    <td className="px-4 py-3"><div className="flex items-center gap-2.5">{f.airline_logo && <img src={f.airline_logo} alt="" loading="lazy" className="h-7 w-12 shrink-0 object-contain" />}<div><p className="font-semibold">{f.airline}</p><p className="text-xs text-slate-500">{f.flight_number}</p></div></div></td>
                                    <td className="px-4 py-3">
                                        <p className="whitespace-nowrap font-bold text-brand-800">{out?.path.join(' → ')}</p>
                                        <p className="mt-0.5 flex flex-wrap gap-1 text-[11px]">
                                            <span className={cx('rounded px-1.5 py-0.5 font-semibold', f.trip_type === 'pp' ? 'bg-brand-700 text-white' : 'bg-slate-100 text-slate-600')}>{f.trip_type === 'pp' ? `PP${f.trip_days ? ` ${f.trip_days}D` : ''}` : 'Sekali jalan'}</span>
                                            <span className={cx('rounded px-1.5 py-0.5 font-semibold', out?.stops ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700')}>{out?.stops ? out.layovers.map((l) => `via ${l.code}`).join(', ') : 'Langsung'}</span>
                                        </p>
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-3">
                                        {back ? (<><p className="font-semibold">{date(back.depart_at, { day: '2-digit', month: 'short', year: 'numeric' })}</p><p className="text-xs text-slate-500">{back.path.join(' → ')}</p></>) : <span className="text-slate-400">—</span>}
                                    </td>
                                    <td className="px-4 py-3 text-center">
                                        <p className={cx('text-2xl font-extrabold leading-none tabular-nums', s.text)}>{Math.max(0, f.seats_available)}{f.seats_total ? <span className="text-xs font-semibold text-slate-400">/{f.seats_total}</span> : null}</p>
                                        <span className={cx('mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-bold ring-1', s.tone)}>{s.label}</span>
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-3 text-right">
                                        <p className="text-base font-extrabold text-brand-800">{rupiah(f.price)}</p>
                                        {pax > 1 && <p className="text-[11px] text-slate-500">Total {rupiah(f.price * pax)}</p>}
                                        <SeatUpdated at={f.seats_updated_at} className="mt-0.5 justify-end text-[10px] text-slate-400" />
                                    </td>
                                    <td className="px-4 py-3 text-right"><PickButton f={f} pax={pax} className="btn-sm whitespace-nowrap" /></td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

/**
 * Kolom kota yang bisa diketik bebas.
 * Tanpa mengetik → saran kota yang tiketnya sedang tersedia; saat mengetik → saran dari semua bandara.
 * Nilai yang dikirim: kode bandara bila cocok dengan saran (mis. "SUB"), selain itu teks ketikan apa adanya
 * (server mencocokkan ke nama kota/kode bandara).
 */
const MAX_SUGGESTIONS = 8;

function Airport({ label, value, onChange, airports }) {
    const id = useId();
    const byCode = Object.fromEntries(airports.map((a) => [a.code, a]));
    const show = (v) => (byCode[v] ? `${byCode[v].city} (${v})` : v ?? '');
    const [text, setText] = useState(show(value));
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const [typed, setTyped] = useState(false); // true selama customer mengetik (saran disaring dari teksnya)
    const emitted = useRef(value);

    // nilai berubah dari luar (mis. tombol tukar asal/tujuan) → tampilkan ulang
    useEffect(() => {
        if (value !== emitted.current) { emitted.current = value; setText(show(value)); }
    }, [value]);

    const resolve = (t) => {
        const q = t.trim().toLowerCase();
        const hit = airports.find((a) => a.code.toLowerCase() === q || a.city.toLowerCase() === q || `${a.city} (${a.code})`.toLowerCase() === q);
        return hit ? hit.code : t.trim();
    };
    const emit = (v) => { emitted.current = v; onChange(v); };

    const q = text.trim().toLowerCase();
    const typing = typed && q !== '';
    const available = airports.filter((a) => a.available);
    const list = (typing
        ? airports.filter((a) => a.city.toLowerCase().includes(q) || a.code.toLowerCase().startsWith(q))
        : (available.length ? available : airports)
    ).slice(0, MAX_SUGGESTIONS);

    const pick = (a) => { setText(show(a.code)); emit(a.code); setOpen(false); setTyped(false); };

    return (
        <div className="relative">
            <label className="label" htmlFor={id}>{label}</label>
            <div className="relative">
                <MapPin className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gold-500" aria-hidden="true" />
                <input id={id} type="text" className="input pl-9" autoComplete="off" placeholder="Ketik nama kota / kode bandara"
                    role="combobox" aria-expanded={open && list.length > 0} aria-controls={`${id}-list`} aria-autocomplete="list"
                    value={text}
                    onFocus={(e) => { setOpen(true); setActive(0); setTyped(false); e.target.select(); }}
                    onChange={(e) => { setText(e.target.value); emit(resolve(e.target.value)); setOpen(true); setActive(0); setTyped(true); }}
                    onBlur={() => setOpen(false)}
                    onKeyDown={(e) => {
                        if (!open || !list.length) return;
                        if (e.key === 'ArrowDown') { e.preventDefault(); setActive((i) => (i + 1) % list.length); }
                        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive((i) => (i - 1 + list.length) % list.length); }
                        else if (e.key === 'Enter' && typing) { e.preventDefault(); pick(list[active]); }
                        else if (e.key === 'Escape') setOpen(false);
                    }} />
            </div>
            {open && list.length > 0 && (
                <ul id={`${id}-list`} role="listbox" className="absolute inset-x-0 top-full z-30 mt-1 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lift">
                    {!typing && <li className="px-3 pb-1 pt-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">{available.length ? 'Kota dengan tiket tersedia' : 'Pilihan kota'}</li>}
                    {list.map((a, i) => (
                        <li key={a.code} role="option" aria-selected={i === active}
                            onMouseDown={(e) => { e.preventDefault(); pick(a); }} onMouseEnter={() => setActive(i)}
                            className={cx('flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm', i === active ? 'bg-brand-50 text-brand-900' : 'text-slate-700')}>
                            <span className="min-w-0 truncate">{a.city} <span className="text-slate-400">({a.code})</span></span>
                            {a.available && <span className="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200">tersedia</span>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
