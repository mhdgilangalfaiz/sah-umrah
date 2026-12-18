import { router } from '@inertiajs/react';
import { FileDown, FileSpreadsheet, Timer, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import FilterSelect from '@/Components/FilterSelect';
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

/** Hitung mundur "6h 20j 30m" (hari, jam, menit) sampai histori dibersihkan otomatis */
function useNow(ms = 30000) {
    const [now, setNow] = useState(Date.now());
    useEffect(() => { const id = setInterval(() => setNow(Date.now()), ms); return () => clearInterval(id); }, [ms]);
    return now;
}
function Countdown({ at }) {
    const now = useNow();
    if (!at) return null;
    const left = Math.max(0, new Date(at).getTime() - now);
    const m = Math.floor(left / 60000);
    const text = left <= 0 ? 'segera dihapus' : `${Math.floor(m / 1440)}h ${Math.floor((m % 1440) / 60)}j ${m % 60}m`;
    return <span className="inline-flex items-center gap-1 whitespace-nowrap rounded-lg bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-red-200" title="Histori ini dihapus otomatis"><Timer className="h-3.5 w-3.5" />{text}</span>;
}
const forget = (d) => confirm(`Hapus histori ${d.package} (${date(d.departure_date)}) dari daftar? ${d.active_bookings > 0 || d.booked > 0 ? 'Data pesanan jamaah tetap tersimpan.' : ''}`)
    && router.post(route('admin.departures.forget', d.id), {}, { preserveScroll: true });

export default function Departures({ departures, range, retention = 0, retentionOptions = {} }) {
    const past = range === 'lalu';
    return (
        <AdminLayout title="Keberangkatan">
            <PageHeader title="Monitor Keberangkatan" subtitle="Warna menandai kedekatan: merah H-1, oranye ≤ H-7, kuning ≤ H-30. Pengingat otomatis H-30/H-7/H-1 dikirim ke jamaah." />
            <div className="mb-4 inline-flex rounded-xl bg-white p-1 shadow-soft">
                {[['mendatang', 'Mendatang'], ['lalu', 'Sudah lewat']].map(([k, l]) => (
                    <button key={k} onClick={() => router.get(route('admin.departures.index'), { rentang: k })} className={cx('rounded-lg px-4 py-2 text-sm font-medium', range === k ? 'bg-brand-700 text-white' : 'text-slate-600')}>{l}</button>
                ))}
            </div>
            {past && (
                <div className="mb-4 flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-soft sm:flex-row sm:items-center sm:justify-between">
                    <div className="text-sm">
                        <p className="font-semibold">Hapus histori otomatis</p>
                        <p className="text-slate-500">Keberangkatan masuk ke "Sudah lewat" sehari setelah berangkat. Jadwal tanpa pesanan dihapus permanen; yang punya pesanan hanya disembunyikan (pesanan & pembayaran jamaah tetap aman).</p>
                    </div>
                    <div className="w-full shrink-0 sm:w-64">
                        <FilterSelect label="Hapus otomatis" value={retention} onChange={(v) => router.post(route('admin.departures.retention'), { days: Number(v) }, { preserveScroll: true })}
                            options={Object.entries(retentionOptions).map(([k, l]) => ({ value: Number(k), label: l }))} />
                    </div>
                </div>
            )}
            {departures.data.length === 0 ? <Card pad={false}><Empty title="Tidak ada jadwal" /></Card> : (<>
                {/* HP & tablet: kartu per jadwal */}
                <div className="lg:hidden">
                    <CardList>{departures.data.map((d) => <DepartureCard key={d.id} d={d} past={past} />)}</CardList>
                    <Pagination meta={departures} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app">
                        <thead><tr><th>Urgensi</th><th>Paket</th><th>Berangkat</th><th>Kuota</th><th>Terisi</th><th>Ditahan</th><th>Sisa</th><th>Belum lunas</th><th>Status</th><th>Manifest</th>{past && <th>Histori</th>}</tr></thead>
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
                                        {past && <td className="whitespace-nowrap"><div className="flex items-center gap-2"><Countdown at={d.purge_at} /><button type="button" onClick={() => forget(d)} className="btn-ghost btn-sm text-red-600" title="Hapus histori sekarang"><Trash2 className="h-4 w-4" /></button></div></td>}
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

function DepartureCard({ d, past }) {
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
            {past && (
                <CardSection className="flex items-center justify-between gap-2">
                    {d.purge_at ? <Countdown at={d.purge_at} /> : <span className="text-xs text-slate-500">Tidak dihapus otomatis</span>}
                    <button type="button" onClick={() => forget(d)} className="btn-outline btn-sm text-red-600"><Trash2 className="h-4 w-4" />Hapus histori</button>
                </CardSection>
            )}
        </ListCard>
    );
}
