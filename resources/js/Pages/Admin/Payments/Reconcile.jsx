import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import FilterBar from '@/Components/FilterBar';
import { Card, PageHeader, Stat } from '@/Components/ui';
import { date, dateTime, rupiah, shortRupiah } from '@/lib/format';

export default function Reconcile({ period, totals, missingWebhook, problems, daily, stalePending }) {
    const ok = missingWebhook.length === 0 && problems.length === 0;
    return (
        <AdminLayout title="Rekonsiliasi">
            <PageHeader back={route('admin.payments.index')} title="Rekonsiliasi Pembayaran" subtitle="Membandingkan pembayaran yang tercatat di sistem dengan webhook dari payment gateway." />
            <FilterBar routeName="admin.payments.reconcile" filters={period} fields={[{ name: 'dari', type: 'date', label: 'Dari' }, { name: 'sampai', type: 'date', label: 'Sampai' }]} />
            <div className="mb-6 grid gap-4 sm:grid-cols-3">
                <Stat label="Total dibayar (sistem)" value={shortRupiah(totals.system)} sub={`${totals.system_count} transaksi`} />
                <Stat label="Webhook 'dibayar' diterima" value={totals.webhook_count} tone="blue" />
                <div className={`card flex items-center gap-3 p-5 ${ok ? 'text-emerald-700' : 'text-red-700'}`}>{ok ? <CheckCircle2 className="h-8 w-8" /> : <AlertTriangle className="h-8 w-8" />}<p className="font-semibold">{ok ? 'Data sesuai' : 'Ada selisih yang perlu dicek'}</p></div>
            </div>
            <div className="grid gap-6 xl:grid-cols-2">
                <Card title="Dibayar tanpa webhook tercatat" pad={false}>
                    <ul className="divide-y divide-slate-100 lg:hidden">{missingWebhook.length === 0 && <li className="p-4 text-center text-sm text-slate-400">Tidak ada</li>}{missingWebhook.map((p) => <li key={p.code} className="flex items-start justify-between gap-3 px-4 py-3 text-sm"><span className="min-w-0"><span className="block break-all font-semibold">{p.code}</span><span className="block text-xs text-slate-500">{p.paid_at} · {p.gateway}</span></span><b className="shrink-0">{rupiah(p.amount)}</b></li>)}</ul>
                    <div className="hidden overflow-x-auto lg:block"><table className="table-app"><thead><tr><th>Kode</th><th>Nominal</th><th>Dibayar</th><th>Gateway</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">{missingWebhook.length === 0 ? <tr><td colSpan={4} className="text-center text-slate-400">Tidak ada</td></tr> : missingWebhook.map((p) => <tr key={p.code}><td>{p.code}</td><td>{rupiah(p.amount)}</td><td>{p.paid_at}</td><td>{p.gateway}</td></tr>)}</tbody></table></div>
                    <p className="px-4 py-2 text-xs text-slate-500">Biasanya hasil sinkron manual "Cek ke gateway". Cocokkan dengan laporan settlement di dashboard gateway.</p>
                </Card>
                <Card title="Webhook bermasalah" pad={false}>
                    <ul className="divide-y divide-slate-100 lg:hidden">{problems.length === 0 && <li className="p-4 text-center text-sm text-slate-400">Tidak ada</li>}{problems.map((e) => <li key={e.id} className="px-4 py-3 text-sm"><span className="block font-semibold">{e.event_type}</span><span className="block text-xs text-slate-500">{e.created_at} · {e.gateway}</span><span className={`block text-xs ${e.signature_valid ? 'text-amber-700' : 'font-semibold text-red-600'}`}>{e.signature_valid ? e.result : 'SIGNATURE TIDAK VALID'}</span></li>)}</ul>
                    <div className="hidden overflow-x-auto lg:block"><table className="table-app"><thead><tr><th>Waktu</th><th>Gateway</th><th>Event</th><th>Hasil</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">{problems.length === 0 ? <tr><td colSpan={4} className="text-center text-slate-400">Tidak ada</td></tr> : problems.map((e) => <tr key={e.id}><td>{e.created_at}</td><td>{e.gateway}</td><td>{e.event_type}</td><td className={e.signature_valid ? 'text-amber-700' : 'font-semibold text-red-600'}>{e.signature_valid ? e.result : 'SIGNATURE TIDAK VALID'}</td></tr>)}</tbody></table></div>
                </Card>
                <Card title="Rekap harian" pad={false}>
                    <ul className="divide-y divide-slate-100 lg:hidden">{daily.length === 0 && <li className="p-4 text-center text-sm text-slate-400">Tidak ada</li>}{daily.map((d) => <li key={d.tanggal} className="flex items-center justify-between gap-3 px-4 py-3 text-sm"><span><span className="block font-semibold">{date(d.tanggal)}</span><span className="block text-xs text-slate-500">{d.jumlah} transaksi</span></span><b>{rupiah(d.total)}</b></li>)}</ul>
                    <div className="hidden overflow-x-auto lg:block"><table className="table-app"><thead><tr><th>Tanggal</th><th>Transaksi</th><th className="!text-right">Total</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">{daily.map((d) => <tr key={d.tanggal}><td>{date(d.tanggal)}</td><td>{d.jumlah}</td><td className="text-right">{rupiah(d.total)}</td></tr>)}</tbody></table></div>
                </Card>
                <Card title="Pending > 2 jam (perlu dipantau)" pad={false}>
                    <ul className="divide-y divide-slate-100 lg:hidden">{stalePending.length === 0 && <li className="p-4 text-center text-sm text-slate-400">Tidak ada</li>}{stalePending.map((p) => <li key={p.code} className="flex items-start justify-between gap-3 px-4 py-3 text-sm"><span className="min-w-0"><span className="block break-all font-semibold">{p.code}</span><span className="block text-xs text-slate-500">{p.method} · {dateTime(p.created_at)}</span></span><b className="shrink-0">{rupiah(p.amount)}</b></li>)}</ul>
                    <div className="hidden overflow-x-auto lg:block"><table className="table-app"><thead><tr><th>Kode</th><th>Metode</th><th>Nominal</th><th>Dibuat</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">{stalePending.length === 0 ? <tr><td colSpan={4} className="text-center text-slate-400">Tidak ada</td></tr> : stalePending.map((p) => <tr key={p.code}><td>{p.code}</td><td>{p.method}</td><td>{rupiah(p.amount)}</td><td>{dateTime(p.created_at)}</td></tr>)}</tbody></table></div>
                </Card>
            </div>
        </AdminLayout>
    );
}
