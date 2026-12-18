import { Link } from '@inertiajs/react';
import { ExternalLink, FileDown, History } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Badge, Card, CardField, CardList, CardSection, DefList, ListCard, PageHeader, StatusBadge } from '@/Components/ui';
import { date, dateTime, rupiah } from '@/lib/format';

const STATUS = {
    belum_lunas: ['Belum lunas', 'bg-amber-50 text-amber-800 ring-amber-200'],
    lunas: ['Lunas', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
    batal: ['Batal', 'bg-slate-100 text-slate-500 ring-slate-200'],
};

/**
 * Riwayat invoice satu pesanan (dibuka dari Laporan Invoice → tombol "Riwayat"):
 * ringkasan pesanan, lalu semua versi invoice berurutan dari yang pertama terbit sampai yang terbaru.
 */
export default function InvoiceHistory({ order: o, invoices, backUrl }) {
    const outstanding = Math.max(0, o.total - o.paid);

    return (
        <AdminLayout title="Riwayat Invoice" icon={History}>
            <PageHeader back={backUrl ?? route('admin.invoices.index')} title={`Riwayat Invoice ${o.code}`} subtitle={`${o.service}${o.name ? ` · ${o.name}` : ''} · ${invoices.length} versi invoice`}
                actions={o.url && <Link href={o.url} className="btn-outline"><ExternalLink className="h-4 w-4" />Buka pesanan</Link>} />

            <Card title="Ringkasan pesanan" actions={<StatusBadge status={o.status} />}>
                <DefList items={[
                    ['Pembeli', o.customer], ['Email', o.email],
                    ['Keberangkatan', o.departure_date ? date(o.departure_date) : '-'],
                    ['Jumlah', `${o.qty} pax`],
                    ['Total tagihan', rupiah(o.total)], ['Sudah dibayar', rupiah(o.paid)],
                    ['Sisa tagihan', rupiah(outstanding)],
                    o.deadline && outstanding > 0 && ['Batas pelunasan', date(o.deadline)],
                ].filter(Boolean)} />
            </Card>

            <h2 className="mb-3 mt-8 flex items-center gap-2 font-sans text-base font-bold text-slate-900"><History className="h-5 w-5 text-brand-700" />Invoice dari awal sampai terbaru</h2>
            {/* HP & tablet: kartu per versi invoice */}
            <div className="lg:hidden"><CardList>
                {invoices.map((h, n) => {
                    const [label, tone] = STATUS[h.status] ?? [h.status, 'bg-slate-100 text-slate-600 ring-slate-200'];
                    return (
                        <ListCard key={h.id} tone={h.current ? 'border-2 border-brand-300' : undefined}>
                            <div className="flex items-center gap-3">
                                <span className={`grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm font-bold ${h.current ? 'bg-brand-700 text-white' : 'bg-slate-100 text-slate-600'}`}>{n + 1}</span>
                                <p className="min-w-0 flex-1 font-semibold text-slate-900 [overflow-wrap:anywhere]">{h.number}</p>
                                <span className="shrink-0"><Badge className={tone}>{label}</Badge></span>
                            </div>
                            <CardSection className="flex items-center justify-between gap-3 text-sm">
                                <CardField label="Tanggal invoice"><span className="font-normal">{h.issued_at ? dateTime(h.issued_at) : '-'}</span></CardField>
                                <a href={h.pdf_url} target="_blank" rel="noreferrer" className="btn-outline btn-sm shrink-0"><FileDown className="h-4 w-4 text-red-600" />PDF</a>
                            </CardSection>
                        </ListCard>
                    );
                })}
            </CardList></div>
            <Card pad={false} className="hidden lg:block">
                <div className="overflow-x-auto"><table className="table-app">
                    <thead><tr>
                        <th className="w-14 !text-center">No</th><th>No. Invoice</th><th className="w-40 !text-center">Status</th>
                        <th className="w-44 !text-center">Tanggal Invoice</th><th className="w-28 !text-center">Dokumen</th>
                    </tr></thead>
                    <tbody className="divide-y divide-slate-100">
                        {invoices.map((h, n) => {
                            const [label, tone] = STATUS[h.status] ?? [h.status, 'bg-slate-100 text-slate-600 ring-slate-200'];
                            return (
                                <tr key={h.id} className={h.current ? 'bg-brand-50/50' : ''}>
                                    <td className="text-center">
                                        <span className={`mx-auto grid h-8 w-8 place-items-center rounded-full text-sm font-bold ${h.current ? 'bg-brand-700 text-white' : 'bg-slate-100 text-slate-600'}`}>{n + 1}</span>
                                    </td>
                                    <td className="font-semibold text-slate-900">{h.number}</td>
                                    <td className="text-center"><Badge className={tone}>{label}</Badge></td>
                                    <td className="text-center">{h.issued_at ? dateTime(h.issued_at) : '-'}</td>
                                    <td className="text-center"><a href={h.pdf_url} target="_blank" rel="noreferrer" className="btn-outline btn-sm"><FileDown className="h-4 w-4 text-red-600" />PDF</a></td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table></div>
            </Card>
        </AdminLayout>
    );
}
