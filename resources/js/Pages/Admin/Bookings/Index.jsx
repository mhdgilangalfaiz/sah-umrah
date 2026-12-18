import { Link } from '@inertiajs/react';
import { AlertTriangle, ChevronRight, FileSpreadsheet } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { NewDot, useUnread } from '@/lib/unread';
import FilterBar from '@/Components/FilterBar';
import { Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination, Progress, StatusBadge } from '@/Components/ui';
import { date, rupiah } from '@/lib/format';

const STATUSES = { menunggu_pembayaran: 'Menunggu Pembayaran', cicilan_berjalan: 'Cicilan Berjalan', lunas: 'Lunas', dibatalkan: 'Dibatalkan', kedaluwarsa: 'Kedaluwarsa', selesai: 'Selesai' };

export default function Index({ bookings, filters }) {
    const isNew = useUnread();
    return (
        <AdminLayout title="Pesanan Umrah">
            <PageHeader title="Pesanan Umrah" actions={<a href={route('admin.bookings.export', filters)} className="btn-outline"><FileSpreadsheet className="h-4 w-4" />Ekspor Excel</a>} />
            <FilterBar routeName="admin.bookings.index" filters={filters} fields={[
                { name: 'q', type: 'search', label: 'No. invoice / nama pemesan' },
                { name: 'status', type: 'select', label: 'Semua status', options: STATUSES },
                { name: 'dari', type: 'date', label: 'Dari' }, { name: 'sampai', type: 'date', label: 'Sampai' },
                { name: 'terlambat', type: 'checkbox', label: 'Terlambat bayar' },
            ]} />
            {bookings.data.length === 0 ? <Card pad={false}><Empty title="Tidak ada pesanan" /></Card> : (<>
                {/* HP & tablet: kartu — tanpa geser kiri-kanan */}
                <div className="lg:hidden">
                    <CardList>{bookings.data.map((b) => <BookingCard key={b.code} b={b} isNew={isNew} />)}</CardList>
                    <Pagination meta={bookings} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app [&_td]:text-center [&_th]:!text-center">
                        <thead><tr><th>No. Invoice</th><th>Status</th><th>Pembayaran</th><th>Pax</th><th>Paket</th><th>Pemesan</th><th className="sticky right-0 z-10">Detail</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {bookings.data.map((b) => (
                                <tr key={b.code} className={b.overdue ? 'bg-red-50/40' : ''}>
                                    <td><span className="font-semibold text-slate-900">{b.invoice_number ?? '-'}</span><NewDot show={isNew(route('admin.bookings.show', b.code))} /></td>
                                    <td><StatusBadge status={b.status} />{b.overdue && <p className="mt-1 flex items-center justify-center gap-1 text-xs font-semibold text-red-600"><AlertTriangle className="h-3 w-3" />Terlambat</p>}</td>
                                    <td className="min-w-[200px]"><Progress value={(b.paid / b.total) * 100} /><p className="mt-1 text-xs text-slate-500">{rupiah(b.paid)} / {rupiah(b.total)} · {b.scheme}</p></td>
                                    <td>{b.pax}</td>
                                    <td className="min-w-[200px] !whitespace-normal">{b.package}<p className="text-xs text-slate-500">berangkat {date(b.departure_date)}</p></td>
                                    <td className="font-medium text-slate-900">{b.user}</td>
                                    <td className="sticky right-0 z-10 bg-white shadow-[-10px_0_12px_-12px_rgba(15,23,42,0.35)]"><Link href={route('admin.bookings.show', b.code)} className="btn-outline btn-sm">Detail<ChevronRight className="h-3.5 w-3.5" /></Link></td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <Pagination meta={bookings} />
                </Card>
            </>)}
        </AdminLayout>
    );
}

function BookingCard({ b, isNew }) {
    return (
        <ListCard tone={b.overdue ? 'border-red-300' : undefined}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-semibold text-slate-900">{b.invoice_number ?? '-'}<NewDot show={isNew(route('admin.bookings.show', b.code))} /></p>
                    <p className="mt-0.5 text-sm leading-snug text-slate-700">{b.package}</p>
                </div>
                <span className="shrink-0"><StatusBadge status={b.status} /></span>
            </div>
            <CardSection>
                <p className="mb-1.5 text-xs font-medium text-slate-400">Pembayaran</p>
                <Progress value={(b.paid / b.total) * 100} />
                <p className="mt-1.5 text-xs text-slate-500">{rupiah(b.paid)} / {rupiah(b.total)} · {b.scheme}</p>
                {b.overdue && <p className="mt-1 flex items-center gap-1 text-xs font-semibold text-red-600"><AlertTriangle className="h-3 w-3" />Terlambat bayar</p>}
            </CardSection>
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Pemesan">{b.user}</CardField>
                <CardField label="Pax">{b.pax} jamaah</CardField>
                <CardField label="Berangkat" className="col-span-2">{date(b.departure_date)}</CardField>
            </CardSection>
            <CardSection>
                <Link href={route('admin.bookings.show', b.code)} className="btn-outline btn-sm w-full">Detail<ChevronRight className="h-3.5 w-3.5" /></Link>
            </CardSection>
        </ListCard>
    );
}
