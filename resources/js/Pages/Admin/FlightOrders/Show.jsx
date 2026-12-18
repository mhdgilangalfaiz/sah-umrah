import { router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, BadgeDollarSign, CheckCircle2, Download, FilePenLine, FileSpreadsheet, Hourglass, Minus, Plus, Ticket, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ProofLink } from '@/Components/PaymentProof';
import InvoiceVersionList from '@/Components/admin/InvoiceVersionList';
import AdminLayout from '@/Layouts/AdminLayout';
import { FlightCard } from '@/Components/Cards';
import { TripCard } from '@/Components/TicketTrip';
import { Card, DefList, Input, PageHeader, StatusBadge, Textarea } from '@/Components/ui';
import { date, dateTime, rupiah } from '@/lib/format';

export default function Show({ order: o, trip, pricing, pricedBy, passengers, payments, documents, outstanding, overdue = false, flightDetails, extras, seatsAvailable, invoices, closed, billTo, manifest, ticketDescription, terms, defaultTerms }) {
    const { auth } = usePage().props;
    const isAdmin = auth.user.role === 'admin';
    const issue = useForm({ pnr: o.pnr ?? '', file: null });
    const canIssue = isAdmin && ['dibayar', 'tiket_terbit'].includes(o.status);
    const [revising, setRevising] = useState(false);

    return (
        <AdminLayout title="Detail Pesanan Tiket">
            <PageHeader back={route('admin.flight-orders.index')} actions={<StatusBadge status={o.status} />} />
            {overdue && (
                <div className="mb-6 flex gap-3 rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">
                    <AlertTriangle className="h-5 w-5 shrink-0" />
                    <span><b>Terlambat bayar.</b> Batas pelunasan ({dateTime(o.settlement_due_at)}) sudah lewat dan masih ada sisa tagihan {rupiah(outstanding)}. Pengingat dikirim otomatis ke pembeli setiap hari; pesanan tidak dibatalkan otomatis.</span>
                </div>
            )}
            <div className="grid gap-6 2xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="min-w-0 space-y-6">
                    {trip.legacy ? <FlightCard f={o.flight} pax={o.pax_count} /> : (
                        <TripCard trip={trip} pax={o.pax_count}>
                            {trip.request_note && <p className="mt-3 whitespace-pre-line rounded-xl bg-sand-50 p-3 text-sm"><b>Catatan pelanggan:</b> {trip.request_note}</p>}
                            {trip.estimated_unit_price != null && <p className="mt-2 text-xs text-slate-500">Perkiraan di website saat diajukan: {rupiah(trip.estimated_unit_price)}/orang</p>}
                            {trip.priced_at && <p className="mt-1 text-xs text-slate-500">Harga ditetapkan {dateTime(trip.priced_at)}{pricedBy && ` oleh ${pricedBy}`}{trip.price_note && ` · Catatan: ${trip.price_note}`}</p>}
                        </TripCard>
                    )}

                    {pricing && <PricingForm o={o} trip={trip} pricing={pricing} canEdit={isAdmin} />}

                    {!pricing && <Card title="Tagihan & invoice" actions={isAdmin && !closed && !revising && (
                        <button type="button" onClick={() => setRevising(true)} className="btn-outline btn-sm"><FilePenLine className="h-4 w-4" />Revisi invoice</button>
                    )}>
                        <div className="grid grid-cols-1 gap-2 text-sm sm:grid-cols-3 sm:gap-3 sm:text-center">
                            <div className="flex items-center justify-between gap-3 rounded-xl bg-sand-100 p-3 sm:block"><p className="text-slate-500">Total ({o.pax_count} seat)</p><p className="font-bold">{rupiah(o.total_amount)}</p></div>
                            <div className="flex items-center justify-between gap-3 rounded-xl bg-emerald-50 p-3 sm:block"><p className="text-slate-500">Dibayar</p><p className="font-bold text-emerald-700">{rupiah(o.paid_amount)}</p></div>
                            <div className="flex items-center justify-between gap-3 rounded-xl bg-amber-50 p-3 sm:block"><p className="text-slate-500">Sisa</p><p className="font-bold text-amber-700">{rupiah(outstanding)}</p></div>
                        </div>
                        {revising && <RevisionForm o={o} flightDetails={flightDetails} extras={extras} seatsAvailable={seatsAvailable} ticketDescription={ticketDescription} terms={terms} defaultTerms={defaultTerms} onClose={() => setRevising(false)} />}
                        <InvoiceHistory invoices={invoices} />
                    </Card>}

                    {!pricing && <ManifestCard o={o} manifest={manifest} passengers={passengers} files={documents.filter((d) => d.type === 'manifest')} canReview={isAdmin && o.status === 'dibayar'} />}
                    <Card title="Transaksi" pad={false}>
                        <div className="overflow-x-auto"><table className="table-app"><tbody className="divide-y divide-slate-100">{payments.map((p) => <tr key={p.id}><td>{p.code}</td><td>{p.method_label}</td><td>{rupiah(p.amount)}</td><td><StatusBadge status={p.status} /></td><td>{dateTime(p.paid_at ?? p.created_at)}</td><td><ProofLink p={p} /></td></tr>)}</tbody></table></div>
                    </Card>
                </div>
                <div className="grid content-start items-start gap-6 md:grid-cols-2 2xl:grid-cols-1">
                    <Card title="Penerima invoice">
                        <DefList items={[
                            ['Pembeli', o.buyer_type === 'agen' ? 'Agen / Travel' : 'Perorangan / Keluarga'],
                            billTo?.company && ['Travel / perusahaan', billTo.company],
                            ['Penanggung jawab', billTo?.name ?? o.user.name],
                            billTo?.address && ['Alamat', billTo.address],
                            ['Email', o.contact_email], ['HP', o.contact_phone],
                            o.status === 'menunggu_pembayaran' && ['Batas bayar DP', dateTime(o.expires_at)],
                            o.settlement_due_at && ['Batas pelunasan', dateTime(o.settlement_due_at)],
                        ].filter(Boolean)} />
                    </Card>
                    {!pricing && <Card title="Detail penerbangan berlaku">
                        <DefList items={[['Maskapai', flightDetails.airline], ['No. flight', flightDetails.flight_number], ['Rute', flightDetails.route], ['Berangkat', flightDetails.depart], ['Kembali', flightDetails.return], ['PNR', flightDetails.pnr ?? o.pnr]]} />
                        <p className="mt-3 text-xs text-slate-500">Mengikuti invoice terbaru. Ubah lewat <b>Revisi invoice</b>.</p>
                    </Card>}
                    {canIssue && (
                        <Card title={o.status === 'tiket_terbit' ? 'Terbitkan ulang e-ticket' : 'Terbitkan e-ticket'}>
                            {!manifest.accepted_at ? (
                                <p className="flex gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900"><AlertTriangle className="h-4 w-4 shrink-0" />
                                    {manifest.uploaded_at
                                        ? 'Periksa lalu klik "Terima manifest" terlebih dahulu. E-ticket baru dapat diterbitkan setelah manifest diterima.'
                                        : 'Manifest penumpang belum diunggah pembeli. E-ticket dapat diterbitkan setelah manifest diunggah dan diterima.'}
                                </p>
                            ) : <form onSubmit={(e) => { e.preventDefault(); issue.post(route('admin.flight-orders.issue', o.code), { forceFormData: true }); }} className="space-y-3">
                                <Input label="Kode booking (PNR)" value={issue.data.pnr} onChange={(e) => issue.setData('pnr', e.target.value.toUpperCase())} error={issue.errors.pnr} required />
                                <div><label className="label">File e-ticket (PDF/JPG)</label><input type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={(e) => issue.setData('file', e.target.files[0])} className="text-sm" />{issue.errors.file && <p className="error">{issue.errors.file}</p>}</div>
                                <button disabled={issue.processing} className="btn-primary w-full"><Ticket className="h-4 w-4" />Terbitkan & kirim ke pelanggan</button>
                            </form>}
                        </Card>
                    )}
                    {documents.some((d) => d.type !== 'manifest') && <Card title="Dokumen">{documents.filter((d) => d.type !== 'manifest').map((d) => <a key={d.id} href={d.url} className="block text-sm text-brand-700 hover:underline">{d.type_label}: {d.file_name}</a>)}</Card>}
                </div>
            </div>
        </AdminLayout>
    );
}

/**
 * Pengajuan tiket baru: admin mengecek harga maskapai saat ini lalu menetapkan harga jual per penumpang
 * (boleh beda dari perkiraan website). Setelah disimpan invoice terbit & pelanggan bisa membayar.
 */
function PricingForm({ o, trip, pricing, canEdit }) {
    const form = useForm({
        unit_price: trip.estimated_unit_price ?? pricing.route_price ?? '', pax_count: o.pax_count,
        depart_date: trip.depart ?? '', return_date: trip.return ?? '', ticket_info: '', price_note: '',
    });
    const reject = useForm({ reason: '' });
    const [rejecting, setRejecting] = useState(false);
    const d = form.data;
    const unit = Number(d.unit_price) || 0;
    const pax = Number(d.pax_count) || 0;
    const tomorrow = new Date(Date.now() + 86400000).toLocaleDateString('en-CA');
    const hold = pricing.hold_hours % 24 === 0 ? `${pricing.hold_hours / 24}×24 jam` : `${pricing.hold_hours} jam`;
    // sama dengan server: batas pelunasan H-30 dari tanggal berangkat; bila sudah lewat → wajib lunas
    const full = d.depart_date && new Date(`${d.depart_date}T00:00:00`).getTime() - pricing.settlement_days * 86400000 <= Date.now() + pricing.hold_hours * 3600000;

    if (!canEdit) {
        return <div className="flex gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200"><Hourglass className="h-5 w-5 shrink-0" />Pengajuan menunggu admin menetapkan harga.</div>;
    }

    return (
        <Card title="Tetapkan harga final" className="ring-2 ring-amber-300">
            <p className="mb-4 text-sm text-slate-600">Cek harga tiket {trip.airline} untuk rute & tanggal ini di maskapai/mitra, lalu masukkan <b>harga jual per penumpang</b> (sudah termasuk keuntungan). Setelah disimpan, invoice terbit dan pelanggan punya waktu {hold} untuk membayar DP {full ? <b>(keberangkatan &lt; {pricing.settlement_days} hari: wajib lunas)</b> : `min. ${pricing.dp_percent}%`}.</p>
            <form onSubmit={(e) => { e.preventDefault(); form.post(route('admin.flight-orders.price', o.code), { preserveScroll: true }); }} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Input label="Harga jual per penumpang (Rp)" type="number" min={1000} required value={d.unit_price} onChange={(e) => form.setData('unit_price', e.target.value)} error={form.errors.unit_price}
                        hint={`${rupiah(unit)}${trip.estimated_unit_price ? ` · perkiraan web ${rupiah(trip.estimated_unit_price)}` : ''}`} />
                    <Input label="Jumlah penumpang" type="number" min={1} max={999} required value={d.pax_count} onChange={(e) => form.setData('pax_count', e.target.value)} error={form.errors.pax_count} />
                    <Input label="Tanggal berangkat" type="date" min={tomorrow} required value={d.depart_date} onChange={(e) => form.setData('depart_date', e.target.value)} error={form.errors.depart_date}
                        hint={trip.depart && d.depart_date !== trip.depart ? `Diajukan pelanggan: ${date(trip.depart)}` : undefined} />
                    {trip.round_trip && <Input label="Tanggal pulang" type="date" min={d.depart_date || tomorrow} value={d.return_date} onChange={(e) => form.setData('return_date', e.target.value)} error={form.errors.return_date} />}
                </div>
                <Textarea label="Jadwal / no. flight untuk invoice (opsional, satu baris per segmen)" rows={3} placeholder={'OD361 29NOV KNOKUL 0810 1025\nOD360 11DEC KULKNO 1130 1145'} value={d.ticket_info} onChange={(e) => form.setData('ticket_info', e.target.value)} error={form.errors.ticket_info} />
                <Textarea label="Catatan untuk pelanggan (opsional)" rows={2} placeholder="Mis. harga naik karena musim liburan, sudah termasuk bagasi 30 kg." value={d.price_note} onChange={(e) => form.setData('price_note', e.target.value)} error={form.errors.price_note} />
                <div className="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <div><p className="text-sm text-slate-500">{pax} penumpang × {rupiah(unit)}</p><p className="text-2xl font-bold text-brand-700">{rupiah(unit * pax)}</p></div>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => setRejecting(!rejecting)} className="btn-outline">Tolak pengajuan</button>
                        <button disabled={form.processing || unit < 1000 || pax < 1} className="btn-primary"><BadgeDollarSign className="h-4 w-4" />Tetapkan harga & terbitkan invoice</button>
                    </div>
                </div>
            </form>
            {rejecting && (
                <form onSubmit={(e) => { e.preventDefault(); reject.post(route('admin.flight-orders.reject', o.code), { preserveScroll: true }); }} className="mt-4 space-y-2 rounded-xl border border-red-200 bg-red-50/50 p-3">
                    <Textarea label="Alasan penolakan (dikirim ke pelanggan)" rows={2} value={reject.data.reason} onChange={(e) => reject.setData('reason', e.target.value)} error={reject.errors.reason} placeholder="Mis. kursi untuk tanggal tersebut sudah penuh di maskapai." />
                    <button disabled={reject.processing} className="btn-sm rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700">Tolak & beri tahu pelanggan</button>
                </form>
            )}
        </Card>
    );
}

/**
 * Manifest dari pembeli (hanya pembeli yang mengunggah). Admin memeriksa file & data penumpang,
 * lalu "Terima manifest" (diajukan ke maskapai di luar sistem) atau "Minta perbaikan" dengan catatan.
 */
function ManifestCard({ o, manifest, passengers, files, canReview }) {
    const [fixing, setFixing] = useState(false);
    const fix = useForm({ note: '' });
    const latest = files[0];
    const accept = () => {
        if (confirm('Terima manifest ini? Pembeli tidak dapat mengganti manifest lagi setelah diterima.')) {
            router.post(route('admin.flight-orders.manifest.accept', o.code), {}, { preserveScroll: true });
        }
    };

    return (
        <Card title={`Manifest dari pembeli · ${passengers.length}/${o.pax_count} penumpang`} pad={false}>
            <div className="space-y-3 px-5 pb-4 pt-1">
                {!manifest.uploaded_at ? (
                    <p className="text-sm text-slate-500">{o.status === 'dibayar' ? 'Tagihan sudah lunas — menunggu pembeli mengunggah manifest.' : 'Pembeli mengunggah manifest setelah tagihan lunas.'}</p>
                ) : (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-slate-100 p-3 text-sm">
                        <FileSpreadsheet className="h-6 w-6 shrink-0 text-emerald-600" />
                        <span className="min-w-0 flex-1">
                            <b className="block truncate">{latest?.original_name || latest?.file_name || 'Manifest'}</b>
                            <span className="text-xs text-slate-500">Diunggah {manifest.uploaded_at} · terbaca {passengers.length} penumpang dari {o.pax_count} seat{files.length > 1 && ` · ${files.length - 1} versi sebelumnya`}</span>
                        </span>
                        {manifest.accepted_at
                            ? <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200"><CheckCircle2 className="h-3.5 w-3.5" />Diterima {manifest.accepted_at}{manifest.accepted_by && ` · ${manifest.accepted_by}`}</span>
                            : manifest.revision_note
                                ? <span className="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">Menunggu perbaikan</span>
                                : <span className="rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-800 ring-1 ring-sky-200">Perlu diperiksa</span>}
                        {latest && <a href={latest.url} className="btn-outline btn-sm"><Download className="h-4 w-4" />Unduh Excel</a>}
                    </div>
                )}

                {manifest.revision_note && <p className="rounded-xl bg-amber-50 p-3 text-xs text-amber-900 [overflow-wrap:anywhere]"><b>Catatan perbaikan ke pembeli:</b> {manifest.revision_note}</p>}
                {manifest.warnings.length > 0 && (
                    <ul className="space-y-1 rounded-xl bg-amber-50 p-3 text-xs text-amber-900">
                        {manifest.warnings.map((w, i) => <li key={i} className="flex gap-2 [overflow-wrap:anywhere]"><AlertTriangle className="h-3.5 w-3.5 shrink-0" />{w}</li>)}
                    </ul>
                )}

                {canReview && manifest.uploaded_at && !manifest.accepted_at && !manifest.revision_note && (
                    fixing ? (
                        <form onSubmit={(e) => { e.preventDefault(); fix.post(route('admin.flight-orders.manifest.reject', o.code), { preserveScroll: true, onSuccess: () => { fix.reset(); setFixing(false); } }); }} className="space-y-2 rounded-xl border border-amber-200 bg-amber-50/50 p-3">
                            <Textarea label="Catatan perbaikan untuk pembeli" rows={2} value={fix.data.note} onChange={(e) => fix.setData('note', e.target.value)} error={fix.errors.note}
                                placeholder="Mis. Nomor paspor penumpang no. 5 dan 12 masih kosong." />
                            <div className="flex flex-wrap gap-2">
                                <button disabled={fix.processing} className="btn-gold btn-sm">Kirim permintaan perbaikan</button>
                                <button type="button" onClick={() => setFixing(false)} className="btn-ghost btn-sm">Batal</button>
                            </div>
                        </form>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            <button type="button" onClick={accept} className="btn-primary btn-sm"><CheckCircle2 className="h-4 w-4" />Terima manifest</button>
                            <button type="button" onClick={() => setFixing(true)} className="btn-outline btn-sm">Minta perbaikan</button>
                        </div>
                    )
                )}
            </div>

            {passengers.length > 0 && (
                <div className="overflow-x-auto border-t border-slate-100"><table className="table-app">
                    <thead><tr><th>No</th><th>Nama</th><th>L/P</th><th>Lahir</th><th>Paspor</th><th>Exp</th><th>Negara</th></tr></thead>
                    <tbody className="divide-y divide-slate-100">{passengers.map((p, i) => <tr key={p.id}><td className="text-slate-500">{i + 1}</td><td className="font-medium">{p.title} {p.full_name}</td><td>{p.gender}</td><td>{p.birth_date}</td><td className="font-mono">{p.passport_number}</td><td>{p.passport_expiry}</td><td>{p.nationality}</td></tr>)}</tbody>
                </table></div>
            )}
        </Card>
    );
}

/** Riwayat invoice: invoice berlaku di atas, revisi sebelumnya berstatus "Direvisi" */
function InvoiceHistory({ invoices }) {
    return <InvoiceVersionList invoices={invoices} />;
}

/**
 * Form revisi invoice: seat terpakai, harga per seat, biaya/potongan, detail penerbangan, alasan.
 * Ringkasan di bawah menghitung total baru dan apakah ada dana dikembalikan atau sisa tagihan.
 */
function RevisionForm({ o, flightDetails, extras, seatsAvailable, ticketDescription, terms, defaultTerms, onClose }) {
    const form = useForm({
        seats: o.pax_count,
        unit_price: Number(o.unit_price),
        extras: extras.map((x) => ({ description: x.description, qty: x.qty, price: x.price })),
        flight: {
            airline: flightDetails.airline ?? '', flight_number: flightDetails.flight_number ?? '', route: flightDetails.route ?? '',
            depart: flightDetails.depart ?? '', return: flightDetails.return ?? '', pnr: flightDetails.pnr ?? o.pnr ?? '',
        },
        reason: '',
        ticket_description: ticketDescription ?? '',
        terms: terms ?? '',
        adjust_stock: true,
    });
    const d = form.data;
    const err = (k) => form.errors[k];
    const setFlight = (k, v) => form.setData('flight', { ...d.flight, [k]: v });
    const setExtra = (i, k, v) => form.setData('extras', d.extras.map((x, j) => (j === i ? { ...x, [k]: v } : x)));

    const seats = Number(d.seats) || 0;
    const ticket = seats * (Number(d.unit_price) || 0);
    const extraTotal = d.extras.reduce((s, x) => s + (Number(x.qty) || 0) * (Number(x.price) || 0), 0);
    const total = ticket + extraTotal;
    const paid = Number(o.paid_amount);
    const refund = Math.max(0, paid - total);
    const due = Math.max(0, total - paid);
    const seatDiff = seats - o.pax_count;

    const submit = (e) => {
        e.preventDefault();
        const msg = `Terbitkan invoice revisi?\n\nTotal baru ${rupiah(total)}${refund > 0 ? `\nKelebihan bayar ${rupiah(refund)} dicatat sebagai refund.` : ''}${due > 0 ? `\nSisa tagihan ${rupiah(due)}.` : ''}`;
        if (!confirm(msg)) return;
        form.post(route('admin.flight-orders.revise', o.code), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <form onSubmit={submit} className="mt-5 space-y-5 rounded-2xl border-2 border-brand-200 bg-brand-50/30 p-4 sm:p-5">
            <div className="flex items-center justify-between gap-3">
                <p className="font-semibold text-slate-900">Revisi invoice</p>
                <button type="button" onClick={onClose} className="btn-ghost btn-sm" aria-label="Tutup"><X className="h-4 w-4" /></button>
            </div>

            <fieldset>
                <legend className="mb-2 text-xs font-bold uppercase tracking-wide text-brand-800">Seat & harga</legend>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label className="label">Seat terpakai</label>
                        <div className="flex items-center gap-2">
                            <button type="button" onClick={() => form.setData('seats', Math.max(1, seats - 1))} className="btn-outline btn-sm" aria-label="Kurangi seat"><Minus className="h-4 w-4" /></button>
                            <input type="number" min={1} className="input text-center" value={d.seats} onChange={(e) => form.setData('seats', e.target.value)} />
                            <button type="button" onClick={() => form.setData('seats', seats + 1)} className="btn-outline btn-sm" aria-label="Tambah seat"><Plus className="h-4 w-4" /></button>
                        </div>
                        <p className="hint">Sebelumnya {o.pax_count} seat{seatDiff !== 0 && <b className={seatDiff < 0 ? 'text-red-600' : 'text-brand-700'}> ({seatDiff > 0 ? '+' : ''}{seatDiff})</b>}</p>
                        {err('seats') && <p className="error">{err('seats')}</p>}
                    </div>
                    <Input label="Harga per seat (Rp)" type="number" min={0} value={d.unit_price} onChange={(e) => form.setData('unit_price', e.target.value)} error={err('unit_price')} hint={rupiah(Number(d.unit_price) || 0)} />
                </div>
                {seatDiff !== 0 && seatsAvailable != null && (
                    <label className="mt-3 flex items-start gap-2 text-sm text-slate-700">
                        <input type="checkbox" className="mt-0.5" checked={d.adjust_stock} onChange={(e) => form.setData('adjust_stock', e.target.checked)} />
                        <span>{seatDiff < 0 ? `Kembalikan ${-seatDiff} seat ke stok penerbangan` : `Ambil ${seatDiff} seat dari stok penerbangan (sisa ${seatsAvailable})`}</span>
                    </label>
                )}
            </fieldset>

            <fieldset>
                <legend className="mb-2 text-xs font-bold uppercase tracking-wide text-brand-800">Keterangan tiket (kolom Keterangan di invoice)</legend>
                <textarea rows={6} className="input font-mono text-[13px] leading-relaxed" value={d.ticket_description} onChange={(e) => form.setData('ticket_description', e.target.value)}
                    placeholder={'OD323 04AUG KNOKUL 1025 1235\nOD705 04AUG KULJED 1820 2315\nPNR : YWQLLY / 17 PAX'} />
                <p className="hint">Satu baris per segmen penerbangan, lalu PNR. Dicetak apa adanya (termasuk baris baru) di invoice. Untuk grup kedua dengan jadwal/harga berbeda, tambahkan di <b>Biaya tambahan / baris lain</b> di bawah.</p>
                {err('ticket_description') && <p className="error">{err('ticket_description')}</p>}
            </fieldset>

            <fieldset>
                <legend className="mb-2 text-xs font-bold uppercase tracking-wide text-brand-800">Detail penerbangan (halaman pelanggan & PNR)</legend>
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <Input label="Maskapai" value={d.flight.airline} onChange={(e) => setFlight('airline', e.target.value)} error={err('flight.airline')} />
                    <Input label="No. flight" value={d.flight.flight_number} onChange={(e) => setFlight('flight_number', e.target.value)} error={err('flight.flight_number')} />
                    <Input label="Rute" value={d.flight.route} onChange={(e) => setFlight('route', e.target.value)} error={err('flight.route')} placeholder="KNO → KUL → JED" />
                    <Input label="Berangkat" value={d.flight.depart} onChange={(e) => setFlight('depart', e.target.value)} error={err('flight.depart')} placeholder="29 Nov 2026 08:10" />
                    <Input label="Kembali (opsional)" value={d.flight.return} onChange={(e) => setFlight('return', e.target.value)} error={err('flight.return')} placeholder="11 Des 2026 17:25" />
                    <Input label="PNR (opsional)" value={d.flight.pnr} onChange={(e) => setFlight('pnr', e.target.value.toUpperCase())} error={err('flight.pnr')} />
                </div>
            </fieldset>

            <fieldset>
                <legend className="mb-2 text-xs font-bold uppercase tracking-wide text-brand-800">Biaya tambahan / baris lain / potongan</legend>
                {d.extras.length === 0 && <p className="mb-2 text-sm text-slate-500">Tidak ada. Isi harga negatif untuk potongan (mis. -500000).</p>}
                <div className="space-y-2">
                    {d.extras.map((x, i) => (
                        <div key={i} className="grid grid-cols-[minmax(0,1fr)_70px_minmax(0,140px)_auto] items-start gap-2">
                            <div><textarea rows={Math.min(6, Math.max(1, String(x.description ?? '').split('\n').length))} className="input text-[13px]" placeholder="Keterangan, mis. Biaya reissue — atau jadwal grup lain (boleh beberapa baris)" value={x.description} onChange={(e) => setExtra(i, 'description', e.target.value)} />{err(`extras.${i}.description`) && <p className="error">{err(`extras.${i}.description`)}</p>}</div>
                            <input type="number" min={1} className="input" aria-label="Qty" value={x.qty} onChange={(e) => setExtra(i, 'qty', e.target.value)} />
                            <input type="number" className="input" aria-label="Harga" placeholder="Harga" value={x.price} onChange={(e) => setExtra(i, 'price', e.target.value)} />
                            <button type="button" onClick={() => form.setData('extras', d.extras.filter((_, j) => j !== i))} className="btn-ghost btn-sm mt-1" aria-label="Hapus baris"><Trash2 className="h-4 w-4 text-red-600" /></button>
                        </div>
                    ))}
                </div>
                {d.extras.length < 10 && (
                    <button type="button" onClick={() => form.setData('extras', [...d.extras, { description: '', qty: 1, price: '' }])} className="btn-ghost btn-sm mt-2"><Plus className="h-4 w-4" />Tambah baris</button>
                )}
                {err('extras') && <p className="error">{err('extras')}</p>}
            </fieldset>

            <fieldset className="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <legend className="text-xs font-bold uppercase tracking-wide text-brand-800">Syarat & ketentuan (dicetak di bawah invoice)</legend>
                    <div className="flex gap-2">
                        <button type="button" onClick={() => form.setData('terms', defaultTerms)} className="btn-ghost btn-sm">Pakai teks bawaan</button>
                        <button type="button" onClick={() => form.setData('terms', '')} className="btn-ghost btn-sm text-red-600">Kosongkan</button>
                    </div>
                </div>
                <textarea rows={14} className="input text-[13px] leading-relaxed" value={d.terms} onChange={(e) => form.setData('terms', e.target.value)} placeholder="Kosongkan bila invoice ini tidak memakai syarat & ketentuan." />
                <p className="hint">Baris berawalan huruf + titik (mis. <b>A. Ketentuan Booking</b>) atau huruf kapital semua dicetak tebal sebagai judul; baris berawalan <b>- </b> dicetak sebagai butir.</p>
                {err('terms') && <p className="error">{err('terms')}</p>}
            </fieldset>

            <Textarea label="Alasan revisi (tampil di invoice & dikirim ke pelanggan)" rows={2} value={d.reason} onChange={(e) => form.setData('reason', e.target.value)} error={err('reason')} required
                placeholder="Mis. 2 seat dibatalkan karena alasan mendesak — seat terpakai 28." />

            <dl className="grid grid-cols-2 gap-3 rounded-xl bg-white p-3 text-sm ring-1 ring-slate-200 sm:grid-cols-4">
                <div><dt className="text-xs text-slate-500">Total lama</dt><dd className="font-semibold">{rupiah(o.total_amount)}</dd></div>
                <div><dt className="text-xs text-slate-500">Total baru</dt><dd className="font-bold text-brand-800">{rupiah(total)}</dd></div>
                <div><dt className="text-xs text-slate-500">Sudah dibayar</dt><dd className="font-semibold">{rupiah(paid)}</dd></div>
                {refund > 0
                    ? <div><dt className="text-xs text-slate-500">Dikembalikan (refund)</dt><dd className="font-bold text-violet-700">{rupiah(refund)}</dd></div>
                    : <div><dt className="text-xs text-slate-500">Sisa tagihan</dt><dd className="font-bold text-amber-700">{rupiah(due)}</dd></div>}
            </dl>
            {refund > 0 && <p className="text-xs text-slate-500">Kelebihan bayar otomatis tercatat di menu <b>Refund</b> (status disetujui) — tinggal transfer & unggah bukti.</p>}

            <div className="flex flex-wrap justify-end gap-2">
                <button type="button" onClick={onClose} className="btn-outline">Batal</button>
                <button disabled={form.processing} className="btn-primary"><FilePenLine className="h-4 w-4" />Terbitkan invoice revisi</button>
            </div>
        </form>
    );
}
