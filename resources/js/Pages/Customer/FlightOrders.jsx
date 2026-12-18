import { Link } from '@inertiajs/react';
import { Plane } from 'lucide-react';
import CustomerLayout from '@/Layouts/CustomerLayout';
import { Card, Empty, PageHeader, Pagination, StatusBadge } from '@/Components/ui';
import { date, dateTime, rupiah } from '@/lib/format';

export default function FlightOrders({ orders }) {
    return (
        <CustomerLayout title="Tiket Pesawat">
            <PageHeader title="Tiket Pesawat" subtitle="Pesanan tiket dan e-ticket Anda." actions={<Link href={route('flights.index')} className="btn-primary btn-sm">Cari Tiket</Link>} />
            <Card pad={false}>
                {orders.data.length === 0 ? <Empty icon={Plane} title="Belum ada pesanan tiket" /> : (
                    <div className="divide-y divide-slate-100">
                        {orders.data.map((o) => (
                            <Link key={o.id} href={route('customer.flight-orders.show', o.code)} className="flex flex-wrap items-center justify-between gap-3 p-5 hover:bg-sand-50">
                                <div>
                                    <p className="font-semibold">{o.trip.airline} · {o.trip.route}</p>
                                    <p className="text-xs text-slate-500">{o.code} · {o.trip.legacy ? dateTime(o.flight.depart_at) : date(o.trip.depart)} · {o.pax_count} seat{o.bill_company && ` · ${o.bill_company}`}{o.pnr && ` · PNR ${o.pnr}`}</p>
                                    {o.closure?.refund && <p className="mt-1 text-xs font-medium text-violet-700">{o.closure.refund.status === 'selesai' ? `Dana ${rupiah(o.closure.refund.amount)} sudah dikembalikan ke rekening Anda (${o.closure.refund.transferred_at})` : `Pengembalian dana ${rupiah(o.closure.refund.amount)} sedang diproses`}</p>}
                                </div>
                                <div className="text-right"><p className="font-semibold">{o.status === 'menunggu_harga' ? <span className="text-sm text-slate-500">Menunggu harga</span> : rupiah(o.total_amount)}</p><StatusBadge status={o.status} label={o.closure?.label} />{o.overdue && <span className="mt-1 block text-xs font-bold text-red-600">⚠ Terlambat bayar</span>}</div>
                            </Link>
                        ))}
                    </div>
                )}
                <Pagination meta={orders} />
            </Card>
        </CustomerLayout>
    );
}
