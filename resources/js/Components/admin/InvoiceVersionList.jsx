import { Download } from 'lucide-react';
import { StatusBadge } from '@/Components/ui';
import { rupiah } from '@/lib/format';

/**
 * Daftar invoice sebuah pesanan (terbaru di atas), rapi di HP:
 *  baris 1: No. invoice ............ nominal
 *  baris 2: status · versi · [Terbaru]
 *  rincian: tanggal & pembuat, perubahan seat, dana dikembalikan, alasan revisi
 *  bawah  : tombol PDF
 */
export default function InvoiceVersionList({ invoices }) {
    if (!invoices?.length) return <p className="mt-4 text-sm text-slate-500">Belum ada invoice.</p>;
    const list = [...invoices].sort((a, b) => (b.revision ?? 0) - (a.revision ?? 0));

    return (
        <ul className="mt-5 space-y-3">
            {list.map((i, n) => {
                const latest = n === 0;
                const rows = [
                    ['Dibuat', `${i.issued_at}${i.by ? ` · ${i.by}` : ''}`],
                    i.seats_before != null && i.seats_before !== i.seats_after && ['Seat', `${i.seats_before} → ${i.seats_after}`],
                    i.refund > 0 && ['Dikembalikan', rupiah(i.refund)],
                    i.notes && ['Alasan', i.notes],
                ].filter(Boolean);
                return (
                    <li key={i.id} className={`rounded-xl border p-3 text-sm sm:p-4 ${latest ? 'border-brand-300 bg-brand-50/40' : 'border-slate-200 bg-white'}`}>
                        <div className="flex flex-col gap-0.5 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
                            <p className="min-w-0 truncate font-semibold text-slate-900">{i.number}</p>
                            <p className="shrink-0 text-base font-bold text-brand-800 sm:text-sm sm:text-slate-900">{rupiah(i.amount)}</p>
                        </div>
                        <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                            <StatusBadge status={i.status} />
                            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{i.revision > 0 ? `Revisi ke-${i.revision}` : 'Invoice awal'}</span>
                            {latest && <span className="rounded-full bg-brand-100 px-2 py-0.5 text-[11px] font-semibold text-brand-700">Terbaru</span>}
                        </div>
                        <dl className="mt-2.5 space-y-1 border-t border-slate-100 pt-2.5 text-xs">
                            {rows.map(([k, v]) => (
                                <div key={k} className="grid grid-cols-[84px_minmax(0,1fr)] gap-2">
                                    <dt className="text-slate-400">{k}</dt>
                                    <dd className="text-slate-700 [overflow-wrap:anywhere]">{v}</dd>
                                </div>
                            ))}
                        </dl>
                        <div className="mt-2.5 flex justify-end">
                            <a href={route('invoices.pdf', i.id)} target="_blank" rel="noopener" className="btn-outline btn-sm"><Download className="h-4 w-4 text-red-600" />Unduh PDF</a>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
