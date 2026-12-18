import { Link, router, usePage } from '@inertiajs/react';
import { CreditCard, RefreshCw, Scale } from 'lucide-react';
import { ProofLink } from '@/Components/PaymentProof';
import AdminLayout from '@/Layouts/AdminLayout';
import { NewDot, useUnread } from '@/lib/unread';
import FilterBar from '@/Components/FilterBar';
import IllustratedStat from '@/Components/admin/IllustratedStat';
import { Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination, StatusBadge } from '@/Components/ui';
import { rupiah } from '@/lib/format';

export default function Index({ payments, filters, methods, summary }) {
    const isNew = useUnread();
    const canCheck = usePage().props.auth.user.role === 'admin'; // Super Admin hanya melihat
    return (
        <AdminLayout title="Pembayaran" icon={CreditCard}>
            <PageHeader title="Monitoring Pembayaran" subtitle="Status diperbarui otomatis oleh webhook payment gateway." actions={<Link href={route('admin.payments.reconcile')} className="btn-outline"><Scale className="h-4 w-4" />Rekonsiliasi</Link>} />
            <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 [&>*:last-child:nth-child(odd)]:col-span-2 md:[&>*:last-child:nth-child(odd)]:col-span-1">
                <IllustratedStat label="Diterima Hari Ini" value={rupiah(summary.paid_today)} sub="Pembayaran berhasil hari ini" image="/images/admin/kartu/bayar-diterima.webp" tone="green"
                    href={route('admin.payments.index', { status: 'dibayar' })} />
                <IllustratedStat label="Transaksi Pending" value={summary.pending} sub="Menunggu dibayar jamaah" image="/images/admin/kartu/bayar-pending.webp" tone="gold"
                    href={route('admin.payments.index', { status: 'menunggu_pembayaran' })} />
                <IllustratedStat label="Nilai Pending" value={rupiah(summary.pending_amount)} sub="Total tagihan yang belum masuk" image="/images/admin/kartu/bayar-nilai.webp" tone="blue"
                    href={route('admin.payments.index', { status: 'menunggu_pembayaran' })} />
            </div>
            <FilterBar routeName="admin.payments.index" filters={filters} fields={[
                { name: 'q', type: 'search', label: 'Kode / nomor VA' },
                { name: 'status', type: 'select', label: 'Semua status', options: { menunggu_pembayaran: 'Menunggu', menunggu_verifikasi: 'Menunggu verifikasi (tunai)', dibayar: 'Dibayar', ditolak: 'Ditolak', kedaluwarsa: 'Kedaluwarsa', gagal: 'Gagal', refund: 'Refund' } },
                { name: 'layanan', type: 'select', label: 'Semua layanan', options: { umrah: 'Paket Umrah', tiket: 'Tiket Pesawat', visa: 'Visa' } },
                { name: 'method', type: 'select', label: 'Semua metode', options: methods },
                { name: 'dari', type: 'date', label: 'Dari' }, { name: 'sampai', type: 'date', label: 'Sampai' },
            ]} />
            {payments.data.length === 0 ? <Card pad={false}><Empty title="Tidak ada transaksi" /></Card> : (<>
                {/* HP & tablet: kartu — tanpa geser kiri-kanan */}
                <div className="lg:hidden">
                    <CardList>{payments.data.map((p) => <PaymentCard key={p.code} p={p} isNew={isNew} canCheck={canCheck} />)}</CardList>
                    <Pagination meta={payments} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app">
                        <thead><tr><th>Kode</th><th>Pelanggan</th><th>Pesanan</th><th>Metode</th><th className="!text-right">Nominal</th><th>Status</th><th>Dibuat</th><th>Dibayar</th><th>Bukti bayar</th><th></th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {payments.data.map((p) => (
                                <tr key={p.code}>
                                    <td className="font-medium"><Link href={route('admin.payments.index', { q: p.code })} className="hover:underline">{p.code}</Link><NewDot show={isNew(route('admin.payments.index'), p.code)} /><p className="text-[11px] uppercase text-slate-400">{p.gateway}</p></td>
                                    <td>{p.user}<p className="text-xs text-slate-500">{p.customer_code}</p></td>
                                    <td>{p.order}</td>
                                    <td>{p.method_label}{p.va_number && <p className="font-mono text-xs text-slate-500">{p.va_number}</p>}</td>
                                    <td className="text-right font-semibold">{rupiah(p.amount)}</td>
                                    <td><StatusBadge status={p.status} /></td>
                                    <td>{p.created_at}</td><td>{p.paid_at ?? '-'}</td><td><ProofLink p={p} /></td>
                                    <td>{canCheck && p.status === 'menunggu_pembayaran' && p.gateway === 'xendit' && <button onClick={() => router.post(route('admin.payments.check', p.code), {}, { preserveScroll: true })} className="btn-ghost btn-sm" title="Cek status ke gateway"><RefreshCw className="h-4 w-4" /></button>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <Pagination meta={payments} />
                </Card>
            </>)}
        </AdminLayout>
    );
}

function PaymentCard({ p, isNew, canCheck }) {
    const checkable = canCheck && p.status === 'menunggu_pembayaran' && p.gateway === 'xendit';
    return (
        <ListCard>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <Link href={route('admin.payments.index', { q: p.code })} className="break-all font-semibold text-slate-900 hover:underline">{p.code}</Link><NewDot show={isNew(route('admin.payments.index'), p.code)} />
                    <p className="text-[11px] uppercase text-slate-400">{p.gateway}</p>
                </div>
                <span className="shrink-0"><StatusBadge status={p.status} /></span>
            </div>
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Nominal">{rupiah(p.amount)}</CardField>
                <CardField label="Metode" sub={p.va_number && <span className="font-mono">{p.va_number}</span>}>{p.method_label}</CardField>
                <CardField label="Pelanggan" sub={p.customer_code}>{p.user}</CardField>
                <CardField label="Pesanan">{p.order}</CardField>
                <CardField label="Dibuat">{p.created_at}</CardField>
                <CardField label="Dibayar">{p.paid_at ?? '-'}</CardField>
            </CardSection>
            <CardSection className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span className="flex items-center gap-2"><span className="text-xs font-medium text-slate-400">Bukti bayar</span><ProofLink p={p} /></span>
                {checkable && <button type="button" onClick={() => router.post(route('admin.payments.check', p.code), {}, { preserveScroll: true })} className="btn-outline btn-sm"><RefreshCw className="h-4 w-4" />Cek gateway</button>}
            </CardSection>
        </ListCard>
    );
}
