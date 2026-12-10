import { Download, Hourglass, Stamp } from 'lucide-react';
import CustomerLayout from '@/Layouts/CustomerLayout';
import PayBox from '@/Components/PayBox';
import ClosureNotice from '@/Components/ClosureNotice';
import { Card, DefList, PageHeader, StatusBadge, Stepper } from '@/Components/ui';
import { dateTime, rupiah, usd } from '@/lib/format';
import BerkasResult from '@/Components/BerkasResult';
import BerkasUpload from '@/Components/BerkasUpload';
import { VISA_STEPS, visaStep } from '@/lib/visa';


export default function VisaShow({ application: v, statuses, payments, documents, payBox, canUpload, maxUpload = 50 * 1024 * 1024, chunkSize = 1024 * 1024, closure = null }) {
    // Pengajuan dibatalkan: berhenti di sini dengan keterangan akhir (tanpa langkah & tindakan)
    if (closure) {
        return (
            <CustomerLayout title={v.code}>
                <PageHeader back={route('customer.visa.index')} title={v.service.name} subtitle={`${v.code} · ${v.pax_count} pemohon`} actions={<StatusBadge status={v.status} label={closure.label} />} />
                <ClosureNotice closure={closure} />
                <Card title="Ringkasan pengajuan">
                    <DefList items={[['Layanan', v.service.name], ['Jumlah pemohon', `${v.pax_count} orang`], ['Total tagihan', rupiah(v.total_amount)], ['Dibayar', rupiah(v.paid_amount)]]} />
                </Card>
            </CustomerLayout>
        );
    }
    const visaDocs = documents.filter((d) => d.type === 'visa_terbit');
    const berkas = documents.filter((d) => d.type === 'berkas_visa');

    return (
        <CustomerLayout title={v.code}>
            <PageHeader back={route('customer.visa.index')} title={v.service.name} subtitle={`${v.code} · ${v.pax_count} pemohon`} actions={<StatusBadge status={v.status} label={statuses[v.status]} />} />
            <div className="card mb-6 p-4"><Stepper steps={VISA_STEPS} current={visaStep(v.status)} failed={v.status === 'ditolak'} /></div>

            <div className="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="min-w-0 space-y-6">
                    {v.status === 'menunggu_invoice' && <div className="flex gap-3 rounded-2xl bg-sand-100 p-4 text-sm"><Hourglass className="h-5 w-5 text-gold-600" />Pengajuan diterima. Admin sedang menyiapkan invoice — Anda akan mendapat notifikasi saat invoice terbit.</div>}
                    {v.status === 'ditolak' && (
                        <div className="rounded-2xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">
                            <b>Pengajuan ditolak.</b> {v.rejection_reason && <>Alasan: {v.rejection_reason}</>}
                            {canUpload && <p className="mt-1 text-red-700">Anda dapat <b>mengajukan ulang</b>: perbaiki dokumen sesuai alasan di atas, lalu unggah berkas baru di bagian <b>Ajukan ulang</b> di bawah.</p>}
                        </div>
                    )}

                    {visaDocs.length > 0 && (
                        <Card title="Visa terbit">
                            <p className="mb-3 text-sm text-slate-600">Alhamdulillah, visa Anda telah terbit pada {dateTime(v.issued_at)}.</p>
                            {visaDocs.map((d) => <a key={d.id} href={d.url} className="btn-primary"><Stamp className="h-4 w-4" />Unduh {d.file_name}</a>)}
                        </Card>
                    )}

                    {(canUpload || berkas.length > 0) && (
                        <Card title={v.status === 'ditolak' ? 'Ajukan ulang — unggah berkas baru' : 'Berkas pemohon'}>
                            {canUpload && (
                                <BerkasUpload chunkUrl={route('customer.visa.upload.chunk', v.code)} maxUpload={maxUpload} chunkSize={chunkSize} resubmit={v.status === 'ditolak'} />
                            )}
                            {berkas[0]?.status === 'ditolak' && canUpload && (
                                <p className="mb-3 rounded-xl bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200">Beberapa dokumen perlu diperbaiki (tanda ✗ di bawah). Perbaiki dokumen tersebut, lalu unggah ulang <b>berkas lengkap</b>.</p>
                            )}
                            <div className="space-y-2">
                                {berkas.map((d) => <BerkasResult key={d.id} doc={d} />)}
                            </div>
                        </Card>
                    )}

                    <Card title="Riwayat status">
                        <ol className="relative space-y-5 border-l-2 border-slate-200 pl-6">
                            {v.status_logs.map((l) => (
                                <li key={l.id} className="relative">
                                    <span className="absolute -left-[31px] top-1 h-3.5 w-3.5 rounded-full border-2 border-white bg-brand-600 ring-2 ring-brand-100" />
                                    <div className="flex flex-wrap items-center gap-2"><StatusBadge status={l.to_status} label={statuses[l.to_status]} /><span className="text-xs text-slate-400">{dateTime(l.created_at)}</span></div>
                                    {l.note && <p className="mt-1 text-sm text-slate-600">{l.note}</p>}
                                </li>
                            ))}
                        </ol>
                    </Card>

                    <Card title="Detail pengajuan">
                        <DefList items={[['Jumlah pemohon', v.pax_count], ['Rencana berangkat', v.planned_departure ?? '-'], ['Biaya/orang', v.unit_price ? (v.unit_price_usd ? `${usd(v.unit_price_usd)} × kurs Rp${Number(v.exchange_rate).toLocaleString('id-ID')} = ${rupiah(v.unit_price)}` : rupiah(v.unit_price)) : '-'], ['Total', v.total_amount ? rupiah(v.total_amount) : 'Menunggu invoice'], ['Catatan', v.notes]]} />
                        {v.passengers.length > 0 && <ul className="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-100 text-sm">{v.passengers.map((p) => <li key={p.id} className="p-2.5">{p.full_name}</li>)}</ul>}
                    </Card>
                </div>
                <div className="space-y-6">
                    {v.status !== 'menunggu_invoice' && <PayBox box={payBox} />}
                    {v.invoices.length > 0 && (
                        <Card title="Invoice">
                            {v.invoices.map((i) => (
                                <div key={i.id} className="flex items-center justify-between py-1.5 text-sm">
                                    <span>{i.number}<br /><span className="text-xs text-slate-500">{i.type} · {rupiah(i.amount)} · <StatusBadge status={i.display_status ?? i.status} /></span></span>
                                    <a target="_blank" rel="noopener" href={route('invoices.pdf', i.id)} className="btn-outline btn-sm"><Download className="h-3.5 w-3.5" />PDF</a>
                                </div>
                            ))}
                        </Card>
                    )}
                </div>
            </div>
        </CustomerLayout>
    );
}
