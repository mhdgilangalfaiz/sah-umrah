import { Link } from '@inertiajs/react';
import { Ban, CheckCircle2, Clock, Hourglass } from 'lucide-react';
import { rupiah } from '@/lib/format';

const TONES = {
    dana_kembali: ['bg-emerald-50 text-emerald-900 ring-emerald-200', CheckCircle2, 'text-emerald-600'],
    refund_diproses: ['bg-violet-50 text-violet-900 ring-violet-200', Hourglass, 'text-violet-600'],
    dibatalkan: ['bg-red-50 text-red-900 ring-red-200', Ban, 'text-red-600'],
    kedaluwarsa: ['bg-slate-100 text-slate-800 ring-slate-200', Clock, 'text-slate-500'],
};

/**
 * Keterangan akhir pesanan yang sudah dibatalkan / di-refund / kedaluwarsa.
 * Ditampilkan menggantikan langkah-langkah pesanan: pesanan berhenti di sini dan tidak bisa diproses lagi.
 */
export default function ClosureNotice({ closure }) {
    if (!closure) return null;
    const [tone, Icon, iconTone] = TONES[closure.state] ?? TONES.dibatalkan;
    const r = closure.refund;

    return (
        <div className={`mb-6 rounded-2xl p-5 ring-1 ${tone}`}>
            <div className="flex gap-3">
                <Icon className={`mt-0.5 h-6 w-6 shrink-0 ${iconTone}`} />
                <div className="min-w-0 flex-1">
                    <p className="text-lg font-semibold">{closure.title}</p>
                    <p className="mt-1 text-sm [overflow-wrap:anywhere]">{closure.message}</p>
                    {r && (
                        <dl className="mt-3 grid gap-2 rounded-xl bg-white/70 p-3 text-sm sm:grid-cols-3">
                            <div><dt className="text-xs opacity-70">Dana dikembalikan</dt><dd className="font-bold">{rupiah(r.amount)}</dd></div>
                            <div><dt className="text-xs opacity-70">Status</dt><dd className="font-semibold">{r.status === 'selesai' ? `Sudah ditransfer (${r.transferred_at})` : 'Menunggu transfer'}</dd></div>
                            <div><dt className="text-xs opacity-70">No. pengajuan</dt><dd className="font-mono">{r.code}</dd></div>
                            {r.admin_note && <div className="sm:col-span-3"><dt className="text-xs opacity-70">Catatan admin</dt><dd>{r.admin_note}</dd></div>}
                        </dl>
                    )}
                    <Link href={route('customer.refunds.index')} className="mt-3 inline-flex text-sm font-semibold underline">Lihat riwayat pengajuan refund</Link>
                </div>
            </div>
        </div>
    );
}
