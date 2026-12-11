import { AlertTriangle, Wallet } from 'lucide-react';
import { date, rupiah } from '@/lib/format';

/**
 * Peringatan di halaman pesanan jamaah: batas pelunasan sudah lewat tetapi tagihan belum lunas.
 * Pesanan tidak dibatalkan otomatis — jamaah diminta segera melunasi (tombol menggulir ke form pembayaran #bayar).
 */
export default function OverdueNotice({ deadline, outstanding, service = 'paket' }) {
    const scrollToPay = (e) => {
        const el = document.getElementById('bayar');
        if (!el) return;
        e.preventDefault();
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    return (
        <div role="alert" className="mb-6 rounded-2xl bg-red-50 p-4 text-sm text-red-900 ring-1 ring-red-200 sm:p-5">
            <div className="flex gap-3">
                <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-red-100 text-red-600"><AlertTriangle className="h-5 w-5" /></span>
                <div className="min-w-0 flex-1">
                    <p className="font-bold text-red-800">Terlambat — segera lakukan pelunasan</p>
                    <p className="mt-1 leading-relaxed">
                        Batas pelunasan {service} ini {deadline && <b>{date(deadline)}</b>} sudah terlewati, dan masih ada sisa tagihan <b>{rupiah(outstanding)}</b>.
                        Mohon segera lunasi agar pesanan Anda tetap aman. Pengingat dikirim setiap hari melalui notifikasi, email & WhatsApp hingga tagihan lunas.
                    </p>
                    <a href="#bayar" onClick={scrollToPay} className="mt-3 inline-flex items-center gap-2 rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700">
                        <Wallet className="h-4 w-4" />Lunasi Sekarang
                    </a>
                </div>
            </div>
        </div>
    );
}
