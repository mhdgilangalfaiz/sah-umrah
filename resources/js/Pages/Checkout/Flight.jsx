import { useForm } from '@inertiajs/react';
import { BadgeCheck, Building2, FileSpreadsheet, Minus, Plus, Receipt, Send, User, Users, Wallet } from 'lucide-react';
import PublicLayout from '@/Layouts/PublicLayout';
import FilterSelect from '@/Components/FilterSelect';
import { AirlineLogo } from '@/Components/TicketTrip';
import { cx, Input, PageHeader, Stepper, Textarea } from '@/Components/ui';
import { date, rupiah } from '@/lib/format';

const BUYERS = [
    { value: 'agen', label: 'Agen / Travel', hint: 'Pembelian grup atas nama travel atau perusahaan', icon: Building2 },
    { value: 'perorangan', label: 'Perorangan / Keluarga', hint: 'Tiket untuk diri sendiri atau keluarga', icon: User },
];

export const TICKET_STEPS = ['Pilih Penerbangan', 'Jumlah Seat & Invoice', 'Harga dari Admin', 'Bayar / Cicil', 'Upload Manifest', 'E-Ticket'];

/**
 * Langkah 2 pengajuan tiket: jumlah penumpang, perkiraan biaya, data pemesan & catatan → Ajukan Permohonan.
 * Admin mengecek harga maskapai lalu menetapkan harga final; setelah itu invoice terbit dan bisa dibayar.
 */
export default function CheckoutFlight({ ticketRoute: r, origins, initial, minDate, billing, holdHours, dpPercent, settlementDays = 30 }) {
    const holdLabel = holdHours % 24 === 0 ? `${holdHours / 24}×24 jam` : `${holdHours} jam`;
    const { data, setData, post, processing, errors } = useForm({ ...initial, request_note: '', agree: false, ...billing });
    const pax = Math.min(999, Math.max(1, Number(data.pax_count) || 0));
    const unit = data.round_trip ? r.price_pp : r.price_oneway;
    const agent = data.buyer_type === 'agen';
    const setPax = (n) => setData('pax_count', Math.min(999, Math.max(1, n)));

    return (
        <PublicLayout title="Ajukan Tiket">
            <div className="container-app max-w-4xl py-8">
                <PageHeader title="Pengajuan Tiket Pesawat" back={route('flights.index')} />
                <div className="card mb-6 p-4"><Stepper steps={TICKET_STEPS} current={1} /></div>

                <form onSubmit={(e) => { e.preventDefault(); post(route('checkout.flight.store')); }} className="space-y-4">
                    {/* 1. Perjalanan */}
                    <div className="card card-pad space-y-4">
                        <div className="flex flex-wrap items-center gap-3">
                            <AirlineLogo src={r.logo} name={r.airline} />
                            <div><p className="font-semibold">{r.airline}</p><p className="text-sm text-slate-500">{r.origin_country} → {r.destination_city} ({r.destination_code}){r.note && ` · ${r.note}`}</p></div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="label" htmlFor="co-dari">Dari</label>
                                <FilterSelect id="co-dari" label="Kota asal" value={data.origin_code} onChange={(v) => setData('origin_code', v)}
                                    options={origins.map((o) => ({ value: o.code, label: `${o.city} (${o.code})` }))} />
                                {errors.origin_code && <p className="error">{errors.origin_code}</p>}
                            </div>
                            <div>
                                <label className="label">Ke</label>
                                <div className="input flex items-center gap-2 bg-slate-50 text-slate-700">{r.destination_city} ({r.destination_code})</div>
                                {errors.flight_route_id && <p className="error">{errors.flight_route_id}</p>}
                            </div>
                            <Input label="Tanggal berangkat" type="date" min={minDate} value={data.depart_date} error={errors.depart_date}
                                hint={`Paling cepat ${date(minDate)} (minimal 7 hari dari hari ini).`}
                                onChange={(e) => { setData((d) => ({ ...d, depart_date: e.target.value, return_date: d.return_date && d.return_date < e.target.value ? '' : d.return_date })); }} />
                            <div>
                                <label className="label flex items-center gap-2">
                                    <input type="checkbox" checked={data.round_trip} onChange={(e) => setData((d) => ({ ...d, round_trip: e.target.checked, return_date: e.target.checked ? d.return_date : '' }))} />
                                    Pulang-pergi — tanggal pulang
                                </label>
                                <input type="date" className={cx('input', errors.return_date && 'border-red-400')} disabled={!data.round_trip} min={data.depart_date || minDate}
                                    value={data.return_date} onChange={(e) => setData('return_date', e.target.value)} aria-label="Tanggal pulang" />
                                {errors.return_date && <p className="error">{errors.return_date}</p>}
                            </div>
                        </div>
                    </div>

                    {/* 2. Jumlah penumpang + perkiraan */}
                    <div className="card card-pad">
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="font-semibold">Jumlah seat / penumpang</p>
                                <p className="text-sm text-slate-500">{unit ? `Perkiraan ${rupiah(unit)}/orang` : 'Harga dikonfirmasi admin'}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <button type="button" onClick={() => setPax(pax - 1)} disabled={pax <= 1} className="btn-outline h-11 w-11 !p-0" aria-label="Kurangi"><Minus className="h-4 w-4" /></button>
                                <input type="number" inputMode="numeric" min={1} max={999} value={data.pax_count}
                                    onChange={(e) => setData('pax_count', e.target.value)} onBlur={() => setPax(pax)}
                                    className="input h-11 w-24 text-center text-lg font-bold" aria-label="Jumlah penumpang" />
                                <button type="button" onClick={() => setPax(pax + 1)} disabled={pax >= 999} className="btn-outline h-11 w-11 !p-0" aria-label="Tambah"><Plus className="h-4 w-4" /></button>
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {[1, 2, 4, 10, 20, 30, 45].map((n) => (
                                <button type="button" key={n} onClick={() => setPax(n)} className={cx('rounded-full border px-3 py-1 text-xs font-medium', pax === n ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-slate-200 text-slate-600 hover:border-slate-300')}>{n} seat</button>
                            ))}
                        </div>
                        {errors.pax_count && <p className="error mt-2">{errors.pax_count}</p>}
                    </div>

                    {/* 3. Pemesan & penerima invoice */}
                    <div className="card card-pad space-y-4">
                        <div>
                            <p className="font-semibold">Data pemesan & penerima invoice</p>
                            <p className="text-sm text-slate-500">Data ini dicantumkan sebagai penerima pada invoice.</p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {BUYERS.map((b) => (
                                <label key={b.value} className={cx('flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition', data.buyer_type === b.value ? 'border-brand-600 bg-brand-50 ring-1 ring-brand-600' : 'border-slate-200 hover:border-slate-300')}>
                                    <input type="radio" name="buyer_type" className="mt-1" checked={data.buyer_type === b.value} onChange={() => setData('buyer_type', b.value)} />
                                    <b.icon className="mt-0.5 h-5 w-5 shrink-0 text-brand-700" />
                                    <span><span className="block text-sm font-semibold">{b.label}</span><span className="block text-xs text-slate-500">{b.hint}</span></span>
                                </label>
                            ))}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {agent && <Input label="Nama travel / perusahaan" placeholder="PT. Contoh Travel Umrah" value={data.bill_company} onChange={(e) => setData('bill_company', e.target.value)} error={errors.bill_company} />}
                            <Input label={agent ? 'Nama penanggung jawab' : 'Nama pemesan'} value={data.bill_name} onChange={(e) => setData('bill_name', e.target.value)} error={errors.bill_name} />
                            <Input label="Email" type="email" value={data.contact_email} onChange={(e) => setData('contact_email', e.target.value)} error={errors.contact_email} />
                            <Input label="No. HP / WhatsApp" value={data.contact_phone} onChange={(e) => setData('contact_phone', e.target.value)} error={errors.contact_phone} />
                            <div className="sm:col-span-2">
                                <Textarea label={agent ? 'Alamat kantor (opsional)' : 'Alamat (opsional)'} rows={2} value={data.bill_address ?? ''} onChange={(e) => setData('bill_address', e.target.value)} error={errors.bill_address} />
                            </div>
                            <div className="sm:col-span-2">
                                <Textarea label="Catatan untuk admin (opsional)" rows={3} maxLength={1000} placeholder="Mis. ingin jam penerbangan pagi, bagasi tambahan, atau rombongan umrah tanggal sekian."
                                    value={data.request_note} onChange={(e) => setData('request_note', e.target.value)} error={errors.request_note} />
                            </div>
                        </div>
                    </div>

                    {/* 4. Alur setelah mengajukan */}
                    <div className="card card-pad">
                        <p className="mb-3 font-semibold">Langkah setelah mengajukan</p>
                        <ol className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <li className="flex gap-3 rounded-xl bg-sand-50 p-3"><BadgeCheck className="h-5 w-5 shrink-0 text-brand-700" /><span><b>Admin cek harga</b><br /><span className="text-slate-600">Harga final mengikuti harga maskapai saat ini.</span></span></li>
                            <li className="flex gap-3 rounded-xl bg-sand-50 p-3"><Receipt className="h-5 w-5 shrink-0 text-brand-700" /><span><b>Invoice terbit</b><br /><span className="text-slate-600">Anda mendapat notifikasi & email.</span></span></li>
                            <li className="flex gap-3 rounded-xl bg-sand-50 p-3"><Wallet className="h-5 w-5 shrink-0 text-brand-700" /><span><b>Bayar DP / lunas</b><br /><span className="text-slate-600">DP min. {dpPercent}% dalam {holdLabel}, lunas H-{settlementDays}. Berangkat &lt; {settlementDays} hari: wajib lunas.</span></span></li>
                            <li className="flex gap-3 rounded-xl bg-sand-50 p-3"><FileSpreadsheet className="h-5 w-5 shrink-0 text-brand-700" /><span><b>Upload manifest</b><br /><span className="text-slate-600">Setelah lunas, unggah data penumpang (Excel).</span></span></li>
                        </ol>
                    </div>

                    <div className="card card-pad space-y-3">
                        <label className="flex items-start gap-3 text-sm"><input type="checkbox" className="mt-0.5" checked={data.agree} onChange={(e) => setData('agree', e.target.checked)} />Saya memahami bahwa harga di website adalah perkiraan, harga final ditetapkan admin di invoice, dan saya akan mengunggah manifest penumpang sesuai paspor setelah pembayaran lunas.</label>
                        {errors.agree && <p className="error">{errors.agree}</p>}
                        <div className="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="flex items-center gap-1.5 text-sm text-slate-500"><Users className="h-4 w-4" />Perkiraan {pax} penumpang{unit ? ` × ${rupiah(unit)}` : ''}</p>
                                <p className="text-2xl font-bold text-brand-700">{unit ? `± ${rupiah(unit * pax)}` : 'Dikonfirmasi admin'}</p>
                                <p className="text-xs text-slate-500">Belum perlu membayar — tunggu invoice dari admin.</p>
                            </div>
                            <button disabled={processing || !data.agree} className="btn-gold px-8 py-3">{processing ? 'Mengirim…' : <><Send className="h-4 w-4" />Ajukan Permohonan</>}</button>
                        </div>
                    </div>
                </form>
            </div>
        </PublicLayout>
    );
}
