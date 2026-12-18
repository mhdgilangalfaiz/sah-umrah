import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ChevronRight } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { NewDot, useUnread } from '@/lib/unread';
import FilterBar from '@/Components/FilterBar';
import { Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination, StatusBadge } from '@/Components/ui';
import { rupiah } from '@/lib/format';

/**
 * Daftar pesanan tiket, berurutan No. Invoice. Seluruh baris bisa diklik untuk membuka detail pesanan & invoice.
 */
export default function Index({ orders, filters, requestCount = 0 }) {
    const isNew = useUnread();
    const open = (o) => router.visit(route('admin.flight-orders.show', o.code));

    return (
        <AdminLayout title="Pesanan Tiket">
            <PageHeader title="Pesanan Tiket Pesawat" subtitle="Pengajuan baru: cek harga maskapai lalu tetapkan harga. Terbitkan e-ticket setelah pembayaran lunas." />
            {requestCount > 0 && filters.status !== 'menunggu_harga' && (
                <button type="button" onClick={() => router.get(route('admin.flight-orders.index'), { status: 'menunggu_harga' })}
                    className="mb-4 flex w-full items-center gap-2 rounded-2xl bg-amber-50 p-3 text-left text-sm text-amber-900 ring-1 ring-amber-200 hover:bg-amber-100">
                    <AlertTriangle className="h-4 w-4 shrink-0" /><span><b>{requestCount} pengajuan tiket</b> menunggu Anda menetapkan harga. Klik untuk melihat.</span>
                </button>
            )}
            <FilterBar routeName="admin.flight-orders.index" filters={filters} fields={[
                { name: 'q', type: 'search', label: 'No. invoice / pemesan / kode pesanan' },
                { name: 'status', type: 'select', label: 'Semua status', options: { menunggu_harga: 'Menunggu Harga (pengajuan baru)', menunggu_pembayaran: 'Menunggu Pembayaran', cicilan_berjalan: 'Cicilan Berjalan', dibayar: 'Dibayar (perlu e-ticket)', tiket_terbit: 'E-Ticket Terbit', kedaluwarsa: 'Kedaluwarsa', dibatalkan: 'Dibatalkan' } },
                { name: 'terlambat', type: 'checkbox', label: 'Terlambat bayar' },
            ]} />
            {orders.data.length === 0 ? <Card pad={false}><Empty title="Belum ada pesanan" /></Card> : (<>
                {/* HP & tablet: kartu — tanpa geser kiri-kanan */}
                <div className="lg:hidden">
                    <CardList>{orders.data.map((o) => <OrderCard key={o.id} o={o} isNew={isNew} />)}</CardList>
                    <Pagination meta={orders} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app [&_td]:text-center [&_th]:!text-center">
                        <thead><tr><th>No. Invoice</th><th>Status</th><th>Pembayaran</th><th>Pax</th><th>Jadwal</th><th>Pemesan</th><th className="sticky right-0 z-10">Detail</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {orders.data.map((o) => (
                                <tr key={o.id} onClick={() => open(o)} title="Buka detail pesanan"
                                    className={`cursor-pointer transition hover:bg-brand-50/60 ${o.overdue ? 'bg-red-50/40' : o.status === 'menunggu_harga' ? 'bg-amber-50/60' : o.status === 'dibayar' ? 'bg-sky-50/50' : ''}`}>
                                    <td>
                                        <span className="font-semibold text-brand-700">{o.invoice_number ?? '-'}</span>
                                        <NewDot show={isNew(route('admin.flight-orders.show', o.code))} />
                                        <p className="text-xs text-slate-500">{o.code}</p>
                                    </td>
                                    <td><StatusBadge status={o.status} />{o.overdue && <p className="mt-1 flex items-center justify-center gap-1 text-xs font-semibold text-red-600"><AlertTriangle className="h-3 w-3" />Terlambat</p>}</td>
                                    <td>
                                        {o.status === 'menunggu_harga' ? <span className="text-xs font-semibold text-amber-700">Tetapkan harga</span> : <span className="font-semibold text-slate-900">{rupiah(o.total_amount)}</span>}
                                        {o.outstanding > 0 && !['dibatalkan', 'kedaluwarsa'].includes(o.status) && <p className="text-xs text-amber-700">sisa {rupiah(o.outstanding)}</p>}
                                    </td>
                                    <td>{o.pax_count} seat</td>
                                    <td><span className="font-mono font-semibold tracking-wide text-slate-900">{o.schedule || '-'}</span><p className="text-xs text-slate-500">{o.airline}{o.route && ` · ${o.route}`}</p></td>
                                    <td><span className="font-medium text-slate-900">{o.buyer}</span><p className="text-xs text-slate-500">{o.buyer_sub}</p></td>
                                    <td className="sticky right-0 z-10 bg-white shadow-[-10px_0_12px_-12px_rgba(15,23,42,0.35)]">
                                        <Link href={route('admin.flight-orders.show', o.code)} onClick={(e) => e.stopPropagation()} className="btn-outline btn-sm">Detail<ChevronRight className="h-3.5 w-3.5" /></Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <Pagination meta={orders} />
                </Card>
            </>)}
        </AdminLayout>
    );
}

function OrderCard({ o, isNew }) {
    return (
        <ListCard tone={o.overdue ? 'border-red-300' : o.status === 'menunggu_harga' ? 'border-amber-300' : o.status === 'dibayar' ? 'border-sky-300' : undefined}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-semibold text-brand-700">{o.invoice_number ?? '-'}<NewDot show={isNew(route('admin.flight-orders.show', o.code))} /></p>
                    <p className="text-xs text-slate-500">{o.code}</p>
                </div>
                <span className="flex shrink-0 flex-col items-end gap-1"><StatusBadge status={o.status} />
                    {o.overdue && <span className="flex items-center gap-1 text-xs font-semibold text-red-600"><AlertTriangle className="h-3 w-3" />Terlambat</span>}</span>
            </div>
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Jadwal" sub={[o.airline, o.route].filter(Boolean).join(' · ')}><span className="font-mono tracking-wide">{o.schedule || '-'}</span></CardField>
                <CardField label="Seat">{o.pax_count} seat</CardField>
                <CardField label="Pemesan" sub={o.buyer_sub}>{o.buyer}</CardField>
                <CardField label="Total" sub={o.outstanding > 0 && !['dibatalkan', 'kedaluwarsa'].includes(o.status) && <span className="text-amber-700">sisa {rupiah(o.outstanding)}</span>}>{o.status === 'menunggu_harga' ? <span className="text-amber-700">Tetapkan harga</span> : rupiah(o.total_amount)}</CardField>
            </CardSection>
            <CardSection>
                <Link href={route('admin.flight-orders.show', o.code)} className="btn-outline btn-sm w-full">Detail<ChevronRight className="h-3.5 w-3.5" /></Link>
            </CardSection>
        </ListCard>
    );
}
