import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { NewDot, useUnread } from '@/lib/unread';
import FilterBar from '@/Components/FilterBar';
import { Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination, StatusBadge } from '@/Components/ui';
import { rupiah } from '@/lib/format';

export default function Index({ applications, filters, statuses }) {
    const isNew = useUnread();
    return (
        <AdminLayout title="Pengajuan Visa">
            <PageHeader title="Pengajuan Visa" subtitle="Terbitkan invoice → pembayaran → verifikasi berkas → proses → terbit." />
            <FilterBar routeName="admin.visa.index" filters={filters} fields={[{ name: 'q', type: 'search', label: 'No. invoice / nama pemohon' }, { name: 'status', type: 'select', label: 'Semua status', options: statuses }]} />
            {applications.data.length === 0 ? <Card pad={false}><Empty title="Belum ada pengajuan" /></Card> : (<>
                {/* HP & tablet: kartu — tanpa geser kiri-kanan */}
                <div className="lg:hidden">
                    <CardList>{applications.data.map((v) => <VisaCard key={v.id} v={v} statuses={statuses} isNew={isNew} />)}</CardList>
                    <Pagination meta={applications} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app [&_td]:text-center [&_th]:!text-center">
                        <thead><tr><th>No. Invoice</th><th>Status</th><th>Pembayaran</th><th>Jumlah</th><th>Layanan</th><th>Pemohon</th><th className="sticky right-0 z-10">Detail</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {applications.data.map((v) => (
                                <tr key={v.id} className={['menunggu_invoice', 'menunggu_dokumen'].includes(v.status) ? 'bg-amber-50/40' : ''}>
                                    <td>{v.invoice_number ? <span className="font-semibold text-slate-900">{v.invoice_number}</span> : <span className="text-xs text-slate-500">Belum ada invoice</span>}<NewDot show={isNew(route('admin.visa.show', v.code))} /></td>
                                    <td><StatusBadge status={v.status} label={statuses[v.status]} /></td>
                                    <td>{v.total_amount ? rupiah(v.total_amount) : '-'}</td>
                                    <td>{v.pax_count} org</td>
                                    <td>{v.service.name}</td>
                                    <td className="font-medium text-slate-900">{v.user.name}</td>
                                    <td className="sticky right-0 z-10 bg-white shadow-[-10px_0_12px_-12px_rgba(15,23,42,0.35)]"><Link href={route('admin.visa.show', v.code)} className="btn-outline btn-sm">Detail<ChevronRight className="h-3.5 w-3.5" /></Link></td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <Pagination meta={applications} />
                </Card>
            </>)}
        </AdminLayout>
    );
}

function VisaCard({ v, statuses, isNew }) {
    const waiting = ['menunggu_invoice', 'menunggu_dokumen'].includes(v.status);
    return (
        <ListCard tone={waiting ? 'border-amber-300' : undefined}>
            <div className="flex items-start justify-between gap-3">
                <p className="min-w-0 font-semibold text-slate-900">{v.invoice_number ?? <span className="text-sm font-normal text-slate-500">Belum ada invoice</span>}<NewDot show={isNew(route('admin.visa.show', v.code))} /></p>
                <span className="shrink-0"><StatusBadge status={v.status} label={statuses[v.status]} /></span>
            </div>
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Pemohon">{v.user.name}</CardField>
                <CardField label="Jumlah">{v.pax_count} orang</CardField>
                <CardField label="Layanan">{v.service.name}</CardField>
                <CardField label="Pembayaran">{v.total_amount ? rupiah(v.total_amount) : '-'}</CardField>
            </CardSection>
            <CardSection>
                <Link href={route('admin.visa.show', v.code)} className="btn-outline btn-sm w-full">Detail<ChevronRight className="h-3.5 w-3.5" /></Link>
            </CardSection>
        </ListCard>
    );
}
