import { Eye } from 'lucide-react';
import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { NewDot, useUnread } from '@/lib/unread';
import FilterBar from '@/Components/FilterBar';
import Modal from '@/Components/Modal';
import { Card, CardField, CardList, CardSection, DefList, Empty, ListCard, PageHeader, Pagination, StatusBadge, Textarea } from '@/Components/ui';
import { rupiah } from '@/lib/format';
import { FileOrPhotoInput } from '@/Components/CropFileInput';

export default function Refunds({ refunds, filters }) {
    const isNew = useUnread();
    const [sel, setSel] = useState(null);
    const form = useForm({ action: '', admin_note: '', cancel_order: false, transfer_proof: null });
    const open = (r) => { setSel(r); form.setData({ action: '', admin_note: r.admin_note ?? '', cancel_order: false, transfer_proof: null }); form.clearErrors(); };
    const submit = (action) => { form.transform((d) => ({ ...d, action, _method: 'put' })); form.post(route('admin.refunds.update', sel.id), { forceFormData: true, preserveScroll: true, onSuccess: () => setSel(null) }); };

    return (
        <AdminLayout title="Refund">
            <PageHeader title="Refund & Pembatalan" subtitle="Setiap keputusan memerlukan persetujuan admin Finance dan tercatat di audit log." />
            <FilterBar routeName="admin.refunds.index" filters={filters} fields={[{ name: 'q', type: 'search', label: 'Kode refund / nama pelanggan' }, { name: 'status', type: 'select', label: 'Semua status', options: { diajukan: 'Diajukan', disetujui: 'Disetujui', ditolak: 'Ditolak', selesai: 'Selesai' } }]} />
            {refunds.data.length === 0 ? <Card pad={false}><Empty title="Tidak ada pengajuan" /></Card> : (<>
                {/* HP & tablet: kartu — tanpa geser kiri-kanan */}
                <div className="lg:hidden">
                    <CardList>{refunds.data.map((r) => <RefundCard key={r.id} r={r} isNew={isNew} onOpen={open} />)}</CardList>
                    <Pagination meta={refunds} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app">
                        <thead><tr><th>Kode</th><th>Tinjau</th><th>Pelanggan</th><th>Pesanan</th><th className="!text-right">Diajukan</th><th className="!text-right">Disetujui</th><th>Status</th><th>Tanggal</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {refunds.data.map((r) => (
                                <tr key={r.id}>
                                    <td className="whitespace-nowrap">{r.order_url
                                        ? <Link href={r.order_url} className="font-semibold text-brand-700 hover:underline" title={`Buka pesanan ${r.order}`}>{r.code}</Link>
                                        : <span className="font-semibold text-brand-700">{r.code}</span>}
                                        <NewDot show={(r.order_url && isNew(r.order_url)) || isNew(route('admin.refunds.index'), r.code)} /><p className="text-[11px] font-semibold text-violet-700">{r.type_label}</p></td>
                                    <td><button onClick={() => open(r)} className="btn-outline btn-sm"><Eye className="h-3.5 w-3.5" />Tinjau</button></td>
                                    <td>{r.user}<p className="text-xs text-slate-500">{r.customer_code}</p></td>
                                    <td>{r.order}<p className="text-xs text-slate-500">dibayar {rupiah(r.paid)}</p></td>
                                    <td className="text-right">{rupiah(r.requested_amount)}</td><td className="text-right">{r.approved_amount != null ? rupiah(r.approved_amount) : '-'}</td>
                                    <td><StatusBadge status={r.status} /></td><td>{r.created_at}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <Pagination meta={refunds} />
                </Card>
            </>)}

            <Modal show={!!sel} onClose={() => setSel(null)} maxWidth="2xl">
                {sel && (
                    <div className="max-h-[85vh] overflow-y-auto p-6">
                        <div className="flex items-center justify-between"><h2 className="text-xl">Refund {sel.code}</h2><StatusBadge status={sel.status} /></div>
                        <div className="mt-4"><DefList items={[['Pelanggan', `${sel.user} (${sel.customer_code})`], ['Pesanan', `${sel.order} · ${sel.order_status}`], ['Total dibayar', rupiah(sel.paid)], ['Diajukan', rupiah(sel.requested_amount)], ['Jenis', sel.type_label], ['Rekening', sel.bank_name ? `${sel.bank_name} ${sel.account_number ?? ''}` : 'Belum ada — minta pelanggan mengirim nomor rekening'], ['Atas nama', sel.account_holder ?? '-']]} /></div>
                        {sel.order_url && <Link href={sel.order_url} className="btn-outline btn-sm mt-3">Buka pesanan {sel.order}</Link>}
                        {sel.passengers?.length > 0 && (
                            <div className="mt-4 rounded-xl bg-violet-50 p-3 text-sm ring-1 ring-violet-200">
                                <p className="font-semibold text-violet-900">Jamaah yang dikurangi:</p>
                                <ul className="mt-1 list-inside list-disc text-violet-900">{sel.passengers.map((n) => <li key={n}>{n}</li>)}</ul>
                            </div>
                        )}
                        <p className="mt-4 rounded-xl bg-sand-100 p-3 text-sm"><b>Alasan:</b> {sel.reason}</p>
                        {sel.has_proof && <a href={route('admin.refunds.proof', sel.id)} target="_blank" className="btn-outline btn-sm mt-3"><Eye className="h-3.5 w-3.5" />Lihat foto bukti</a>}

                        {sel.status === 'diajukan' && (
                            <div className="mt-6 space-y-3 border-t border-slate-100 pt-5">
                                {sel.order_closed ? (
                                    <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800"><b>Pesanan {sel.order} sudah dibatalkan / dananya sudah dikembalikan.</b> Tidak ada dana yang bisa dikembalikan lagi — tolak pengajuan ini.</p>
                                ) : (
                                    <div className="rounded-xl bg-emerald-50 p-3 ring-1 ring-emerald-200">
                                        <p className="text-xs text-emerald-800">Dana yang dikembalikan (ditetapkan sistem)</p>
                                        <p className="text-2xl font-bold text-emerald-900">{rupiah(sel.payout)}</p>
                                        <p className="mt-1 text-xs text-emerald-800">{sel.type === 'pembatalan' ? 'Pembatalan: seluruh dana yang sudah dibayar dikembalikan.' : 'Sesuai nominal pengajuan, maksimal dana yang sudah dibayar.'} Nominal tidak dapat diubah agar tidak terjadi salah ketik.</p>
                                    </div>
                                )}
                                <Textarea rows={2} label="Catatan untuk pelanggan" value={form.data.admin_note} onChange={(e) => form.setData('admin_note', e.target.value)} />
                                {sel.type === 'pembatalan' && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">Disetujui → pesanan <b>dibatalkan</b>, kursi dilepas, status pesanan menjadi <b>Refund</b> (atau Dibatalkan bila nominal 0).</p>}
                                {sel.type === 'pengurangan' && <p className="rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-900">Disetujui → jamaah di atas <b>dikeluarkan dari pesanan</b>, total & jadwal cicilan dihitung ulang, total dibayar dikurangi nominal disetujui.</p>}
                                {!sel.order_closed && sel.payout > 0 && (
                                    <div className="rounded-xl border border-dashed border-slate-300 p-3">
                                        <label className="label">Bukti transfer (opsional)</label>
                                        <FileOrPhotoInput accept=".jpg,.jpeg,.png,.pdf" onChange={(file) => form.setData('transfer_proof', file)} className="text-sm" />
                                        <p className="mt-1 text-xs text-slate-500">Bila dana sudah ditransfer ke {sel.bank_name ? `${sel.bank_name} ${sel.account_number ?? ''} a.n. ${sel.account_holder ?? '-'}` : 'rekening pelanggan'}, unggah fotonya di sini → refund langsung berstatus <b>Selesai</b>. Boleh dikosongkan dan diunggah nanti.</p>
                                        {form.errors.transfer_proof && <p className="error">{form.errors.transfer_proof}</p>}
                                    </div>
                                )}
                                {sel.is_booking && sel.type === 'refund' && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.cancel_order} onChange={(e) => form.setData('cancel_order', e.target.checked)} />Batalkan pesanan umrah & lepas kursi</label>}
                                <div className="flex gap-2"><button onClick={() => submit('setujui')} disabled={form.processing || sel.order_closed} className="btn-primary">Setujui</button><button onClick={() => submit('tolak')} disabled={form.processing} className="btn-danger">Tolak</button></div>
                            </div>
                        )}
                        {sel.status === 'disetujui' && (
                            <div className="mt-6 space-y-3 border-t border-slate-100 pt-5">
                                <p className="text-sm">Transfer <b>{rupiah(sel.approved_amount)}</b> ke {sel.bank_name ? `${sel.bank_name} ${sel.account_number ?? ''} a.n. ${sel.account_holder ?? '-'}` : 'rekening pelanggan (minta datanya terlebih dulu)'}, lalu unggah bukti transfer.</p>
                                <FileOrPhotoInput accept=".jpg,.jpeg,.png,.pdf" onChange={(file) => form.setData('transfer_proof', file)} className="text-sm" />
                                {form.errors.transfer_proof && <p className="error">{form.errors.transfer_proof}</p>}
                                <button onClick={() => submit('selesai')} disabled={form.processing} className="btn-primary">Tandai Selesai Ditransfer</button>
                            </div>
                        )}
                    </div>
                )}
            </Modal>
        </AdminLayout>
    );
}

function RefundCard({ r, isNew, onOpen }) {
    return (
        <ListCard tone={r.status === 'diajukan' ? 'border-amber-300' : undefined}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    {r.order_url
                        ? <Link href={r.order_url} className="font-semibold text-brand-700 hover:underline">{r.code}</Link>
                        : <span className="font-semibold text-brand-700">{r.code}</span>}
                    <NewDot show={(r.order_url && isNew(r.order_url)) || isNew(route('admin.refunds.index'), r.code)} />
                    <p className="text-xs font-semibold text-violet-700">{r.type_label}</p>
                </div>
                <span className="shrink-0"><StatusBadge status={r.status} /></span>
            </div>
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Pelanggan" sub={r.customer_code}>{r.user}</CardField>
                <CardField label="Pesanan" sub={`dibayar ${rupiah(r.paid)}`}>{r.order}</CardField>
                <CardField label="Diajukan">{rupiah(r.requested_amount)}</CardField>
                <CardField label="Disetujui">{r.approved_amount != null ? rupiah(r.approved_amount) : '-'}</CardField>
                <CardField label="Tanggal" className="col-span-2">{r.created_at}</CardField>
            </CardSection>
            <CardSection>
                <button type="button" onClick={() => onOpen(r)} className="btn-outline btn-sm w-full"><Eye className="h-3.5 w-3.5" />Tinjau</button>
            </CardSection>
        </ListCard>
    );
}
