import { router } from '@inertiajs/react';
import { FileDown, FileSpreadsheet } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination, StatusBadge, cx } from '@/Components/ui';
import { date } from '@/lib/format';

// garis tepi kartu HP sesuai urgensi
const CARD_TONE = { h1: 'border-2 border-red-400', h7: 'border-2 border-orange-300', h30: 'border-amber-300' };

const URG = {
    h1: ['H-1', 'bg-red-600 text-white', 'bg-red-50/60'],
    h7: ['≤ H-7', 'bg-orange-500 text-white', 'bg-orange-50/50'],
    h30: ['≤ H-30', 'bg-amber-300 text-amber-950', 'bg-amber-50/40'],
    normal: ['> H-30', 'bg-slate-100 text-slate-600', ''],
    past: ['Selesai', 'bg-slate-200 text-slate-500', ''],
};

export default function Departures({ departures, range }) {
    return (
        <AdminLayout title="Keberangkatan">
            <PageHeader title="Monitor Keberangkatan" subtitle="Warna menandai kedekatan: merah H-1, oranye ≤ H-7, kuning ≤ H-30. Pengingat otomatis H-30/H-7/H-1 dikirim ke jamaah." />
            <div className="mb-4 inline-flex rounded-xl bg-white p-1 shadow-soft">
                {[['mendatang', 'Mendatang'], ['lalu', 'Sudah lewat']].map(([k, l]) => (
                    <button key={k} onClick={() => router.get(route('admin.departures.index'), { rentang: k })} className={cx('rounded-lg px-4 py-2 text-sm font-medium', range === k ? 'bg-brand-700 text-white' : 'text-slate-600')}>{l}</button>
                ))}
            </div>
            {departures.data.length === 0 ? <Card pad={false}><Empty title="Tidak ada jadwal" /></Card> : (<>
                {/* HP & tablet: kartu per jadwal */}
                <div className="lg:hidden">
                    <CardList>{departures.data.map((d) => <DepartureCard key={d.id} d={d} />)}</CardList>
                    <Pagination meta={departures} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app">
                        <thead><tr><th>Urgensi</th><th>Paket</th><th>Berangkat</th><th>Kuota</th><th>Terisi</th><th>Ditahan</th><th>Sisa</th><th>Belum lunas</th><th>Status</th><th>Manifest</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {departures.data.map((d) => {
                                const [label, badge, row] = URG[d.urgency];
                                return (
                                    <tr key={d.id} className={row}>
                                        <td><span className={cx('rounded-lg px-2 py-1 text-xs font-bold', badge)}>{d.days_left >= 0 ? `H-${d.days_left}` : label}</span></td>
                                        <td><p className="font-medium">{d.package}</p><p className="text-xs text-slate-500">{d.airline}</p></td>
                                        <td>{date(d.departure_date)}<p className="text-xs text-slate-500">pulang {date(d.return_date)}</p></td>
                                        <td>{d.unlimited ? 'Tanpa batas' : d.quota}</td><td className="font-semibold">{d.booked}</td><td>{d.held}</td><td>{d.unlimited ? '∞' : d.remaining}</td>
                                        <td>{d.unpaid > 0 ? <span className="font-semibold text-red-600">{d.unpaid} pesanan</span> : '—'}</td>
                                        <td><StatusBadge status={d.status} /></td>
                                        <td className="whitespace-nowrap">
                                            <a href={route('admin.departures.manifest', { departure: d.id, format: 'xlsx' })} className="btn-ghost btn-sm" title="Excel"><FileSpreadsheet className="h-4 w-4 text-emerald-700" /></a>
                                            <a href={route('admin.departures.manifest', { departure: d.id, format: 'pdf' })} className="btn-ghost btn-sm" title="PDF"><FileDown className="h-4 w-4 text-red-600" /></a>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table></div>
                    <Pagination meta={departures} />
                </Card>
            </>)}
        </AdminLayout>
    );
}

function DepartureCard({ d }) {
    const [label, badge] = URG[d.urgency];
    const stats = [['Kuota', d.unlimited ? '∞' : d.quota], ['Terisi', d.booked], ['Ditahan', d.held], ['Sisa', d.unlimited ? '∞' : d.remaining]];
    return (
        <ListCard tone={CARD_TONE[d.urgency]}>
            {/* 1. paket & urgensi */}
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-semibold leading-snug text-slate-900">{d.package}</p>
                    <p className="mt-1 text-xs text-slate-500">{d.airline}</p>
                </div>
                <span className={cx('shrink-0 rounded-lg px-2.5 py-1 text-xs font-bold', badge)}>{d.days_left >= 0 ? `H-${d.days_left}` : label}</span>
            </div>

            {/* 2. jadwal */}
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Berangkat">{date(d.departure_date)}</CardField>
                <CardField label="Pulang">{date(d.return_date)}</CardField>
            </CardSection>

            {/* 3. kuota kursi */}
            <CardSection>
                <div className="grid grid-cols-4 gap-2 text-center">
                    {stats.map(([k, v]) => (
                        <div key={k} className="rounded-xl bg-slate-50 px-1 py-2.5">
                            <p className="text-base font-bold text-slate-900">{v}</p>
                            <p className="text-xs text-slate-500">{k}</p>
                        </div>
                    ))}
                </div>
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <StatusBadge status={d.status} />
                    {d.unpaid > 0 ? <span className="font-semibold text-red-600">{d.unpaid} pesanan belum lunas</span> : <span className="text-slate-500">{d.booked > 0 ? 'Semua pesanan lunas' : 'Belum ada pesanan'}</span>}
                </div>
            </CardSection>

            {/* aksi: unduh manifest */}
            <CardSection className="grid grid-cols-2 gap-2">
                <a href={route('admin.departures.manifest', { departure: d.id, format: 'xlsx' })} className="btn-outline btn-sm"><FileSpreadsheet className="h-4 w-4 text-emerald-700" />Manifest Excel</a>
                <a href={route('admin.departures.manifest', { departure: d.id, format: 'pdf' })} className="btn-outline btn-sm"><FileDown className="h-4 w-4 text-red-600" />Manifest PDF</a>
            </CardSection>
        </ListCard>
    );
}
