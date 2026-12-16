import { Link, router } from '@inertiajs/react';
import { ArrowLeftRight, Info, MapPin, Search, Zap } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import PublicLayout from '@/Layouts/PublicLayout';
import { FlightCard } from '@/Components/FlightOffer';
import { Empty, cx } from '@/Components/ui';
import FilterSelect from '@/Components/FilterSelect';
import { time } from '@/lib/format';

const REFRESH_MS = 30000; // ketersediaan seat dicek ulang otomatis tiap 30 detik

export default function Flights({ criteria, results, searched, airports, checkedAt, tripDays = [] }) {
    const [f, setF] = useState({
        asal: criteria.asal ?? 'KNO', tujuan: criteria.tujuan ?? 'JED', tanggal: criteria.tanggal ?? '',
        jenis: criteria.jenis ?? '', hari: criteria.hari ? String(criteria.hari) : '',
    });
    const [policy, setPolicy] = useState(null);
    // jumlah seat tidak dipilih di sini — ditentukan pembeli di halaman pemesanan
    const pax = 1;

    // tanggal lampau tidak bisa dicari (kalender sudah dibatasi, tapi tanggal masih bisa diketik manual)
    const today = new Date().toLocaleDateString('en-CA');
    const dateError = f.tanggal && f.tanggal < today ? 'Tanggal berangkat tidak boleh sebelum hari ini.' : null;
    const search = (e) => {
        e.preventDefault();
        if (dateError) return;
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
                <form onSubmit={search} className="card grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] gap-x-2 gap-y-3 p-4 sm:gap-x-3 sm:p-5 md:grid-cols-[1fr_auto_1fr_1fr]">
                    <Airport label="Dari" align="left" value={f.asal} onChange={(v) => setF({ ...f, asal: v })} airports={airports} />
                    <button type="button" onClick={() => setF({ ...f, asal: f.tujuan, tujuan: f.asal })} className="btn-outline mx-auto mb-px h-10 w-10 self-end !p-0 md:mb-0.5" aria-label="Tukar asal dan tujuan"><ArrowLeftRight className="h-4 w-4" /></button>
                    <Airport label="Ke" align="right" value={f.tujuan} onChange={(v) => setF({ ...f, tujuan: v })} airports={airports} />
                    <div className="col-span-3 md:col-span-1"><label className="label">Tanggal berangkat</label><input type="date" className={cx('input', dateError && 'border-red-400')} min={today} value={f.tanggal} onChange={(e) => setF({ ...f, tanggal: e.target.value })} />{dateError && <p className="error">{dateError}</p>}</div>
                    <div className="col-span-3 grid grid-cols-2 gap-3 md:col-span-4 md:grid-cols-[1fr_1fr_auto]">
                        {/* memilih "Sekali jalan" mengosongkan filter lama perjalanan (khusus PP) */}
                        <div><label className="label">Jenis perjalanan</label><FilterSelect label="Jenis perjalanan" value={f.jenis} onChange={(v) => setF({ ...f, jenis: v, hari: v === 'oneway' ? '' : f.hari })}
                            options={[{ value: '', label: 'Semua' }, { value: 'oneway', label: 'Sekali jalan' }, { value: 'pp', label: 'Pulang-pergi (PP)' }]} /></div>
                        {/* Lama perjalanan PP: "12D" = berangkat tgl 1, terbang pulang tgl 12 → memilih ini otomatis menampilkan tiket PP saja */}
                        <div>
                            <label className="label" htmlFor="flt-hari">Lama perjalanan (PP)</label>
                            <FilterSelect id="flt-hari" label="Lama perjalanan" value={f.hari} disabled={f.jenis === 'oneway'} onChange={(v) => setF({ ...f, hari: String(v), jenis: v ? 'pp' : f.jenis })}
                                options={[{ value: '', label: 'Semua durasi' }, ...[...new Set([...tripDays, ...(f.hari ? [Number(f.hari)] : [])])].sort((a, b) => a - b).map((d) => ({ value: d, label: `${d} hari (${d}D)` }))]} />
                        </div>
                        <button className="btn-primary col-span-2 h-[42px] self-end px-6 md:col-span-1"><Search className="h-4 w-4" />Cari Seat</button>
                    </div>
                </form>

                <div className="mt-8 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 className="font-sans text-lg font-semibold">{searched ? `${results.length} seat penerbangan ditemukan` : 'Seat penerbangan terdekat'}</h2>
                        <p className="note mt-0.5 flex items-center gap-1.5 text-slate-500">
                            <span className="relative flex h-2 w-2"><span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" /><span className="relative inline-flex h-2 w-2 rounded-full bg-emerald-500" /></span>
                            Sisa seat diperbarui otomatis · dicek {time(checkedAt)} WIB
                        </p>
                    </div>
                </div>

                <div className="mt-4">
                    {results.length === 0 ? (
                        <div className="card"><Empty title="Tidak ada seat tersedia" text="Coba ubah tanggal (kami mencari ±3 hari), jenis perjalanan, atau rute lain. Anda juga dapat bertanya melalui Pusat Bantuan." /></div>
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

/**
 * Kolom kota yang bisa diketik bebas.
 * Tanpa mengetik → saran kota yang tiketnya sedang tersedia; saat mengetik → saran dari semua bandara.
 * Nilai yang dikirim: kode bandara bila cocok dengan saran (mis. "SUB"), selain itu teks ketikan apa adanya
 * (server mencocokkan ke nama kota/kode bandara).
 */
const MAX_SUGGESTIONS = 8;

function Airport({ label, value, onChange, airports, align = 'left' }) {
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
                <MapPin className="pointer-events-none absolute left-3 top-1/2 hidden h-4 w-4 -translate-y-1/2 text-gold-500 sm:block" aria-hidden="true" />
                <input id={id} type="text" className="input pl-3 sm:pl-9" autoComplete="off" placeholder="Kota / bandara"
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
                <ul id={`${id}-list`} role="listbox" className={cx('absolute top-full z-30 mt-1 max-h-72 w-[min(18rem,calc(100vw-3rem))] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lift md:inset-x-0 md:w-auto', align === 'right' ? 'right-0' : 'left-0')}>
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
