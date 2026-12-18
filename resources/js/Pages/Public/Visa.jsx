import { Link } from '@inertiajs/react';
import { Clock, FileArchive, FileText, Receipt, ShieldCheck, Stamp, Upload, CreditCard, Search } from 'lucide-react';
import PublicLayout from '@/Layouts/PublicLayout';
import { rupiah, usd } from '@/lib/format';

const FLOW = [
    [FileText, 'Ajukan visa', 'Isi jumlah pemohon & data singkat.'],
    [Receipt, 'Invoice terbit', 'Admin menerbitkan invoice (dapat disesuaikan).'],
    [CreditCard, 'Bayar via sistem', 'VA Mandiri / BSI / Muamalat atau QRIS.'],
    [Upload, 'Unggah berkas', 'Seluruh dokumen dalam 1 file ZIP/RAR.'],
    [Search, 'Verifikasi & proses', 'Admin memverifikasi lalu mengajukan.'],
    [Stamp, 'Visa terbit', 'Unduh visa langsung dari dashboard.'],
];

/** Nomor langkah: lingkaran hijau sesuai warna utama web */
const StepNo = ({ n, className = '' }) => (
    <span className={`grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand-700 text-xs font-bold text-white ring-4 ring-brand-50 ${className}`}>{n}</span>
);

export default function Visa({ services }) {
    return (
        <PublicLayout title="Layanan Visa Umrah">
            <section className="relative overflow-hidden bg-brand-900 py-7 text-white sm:py-12">
                <div className="absolute inset-0 bg-pattern opacity-40" />
                <div className="container-app relative">
                    <h1 className="text-2xl text-white sm:text-4xl">Layanan Visa Umrah</h1>
                    <p className="mt-1.5 max-w-2xl text-sm text-brand-100 sm:mt-2 sm:text-base">Pengurusan visa resmi dengan status yang dapat dipantau real-time: Menunggu Dokumen → Diverifikasi → Diproses → Terbit.</p>
                </div>
            </section>
            <div className="container-app space-y-6 py-6 sm:space-y-10 sm:py-10">
                <div>
                    <h2 className="mb-3 text-xl sm:mb-5 sm:text-2xl">Alur pengajuan</h2>

                    {/* HP: daftar langkah ringkas bergaris (satu baris per langkah) */}
                    <ol className="card relative space-y-3 p-4 sm:hidden">
                        <span className="absolute bottom-7 left-[1.85rem] top-7 w-px bg-brand-100" aria-hidden="true" />
                        {FLOW.map(([Icon, t, d], i) => (
                            <li key={t} className="relative flex items-start gap-3">
                                <StepNo n={i + 1} />
                                <div className="min-w-0 flex-1">
                                    <p className="flex items-center gap-1.5 text-sm font-semibold text-slate-900"><Icon className="h-4 w-4 shrink-0 text-brand-700" />{t}</p>
                                    <p className="note mt-0.5 text-left text-slate-500 [overflow-wrap:anywhere]">{d}</p>
                                </div>
                            </li>
                        ))}
                    </ol>

                    {/* Tablet & desktop: kartu per langkah */}
                    <ol className="hidden gap-4 sm:grid sm:grid-cols-3 lg:grid-cols-6">
                        {FLOW.map(([Icon, t, d], i) => (
                            <li key={t} className="card relative p-5">
                                <StepNo n={i + 1} className="absolute right-4 top-4" />
                                <Icon className="h-6 w-6 text-brand-700" />
                                <p className="mt-3 font-semibold">{t}</p>
                                <p className="mt-1 text-left text-xs text-slate-500">{d}</p>
                            </li>
                        ))}
                    </ol>
                </div>
                {services.map((s) => (
                    <div key={s.id} className="card grid gap-5 p-4 sm:gap-8 sm:p-6 lg:grid-cols-[1fr_320px] lg:p-8">
                        <div>
                            <h2 className="text-xl sm:text-2xl">{s.name}</h2>
                            <p className="mt-1.5 text-sm text-slate-600 sm:mt-2 sm:text-base">{s.description}</p>
                            <p className="mt-4 flex items-center gap-2 text-sm font-semibold sm:mt-6 sm:text-base"><FileArchive className="h-5 w-5 text-brand-700" />Persyaratan dokumen</p>
                            <ul className="mt-2 space-y-1.5 sm:mt-3 sm:space-y-2">
                                {(s.requirements ?? []).map((r) => <li key={r} className="flex gap-2 text-[13px] text-slate-700 sm:text-sm"><ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-brand-600" />{r}</li>)}
                            </ul>
                        </div>
                        <div className="rounded-2xl bg-sand-100 p-4 sm:p-6">
                            <div className="flex flex-wrap items-end justify-between gap-x-3 gap-y-1">
                                <div>
                                    <p className="text-xs text-slate-500 sm:text-sm">Biaya</p>
                                    <p className="text-2xl font-bold text-brand-700 sm:text-3xl">{s.price_usd ? usd(s.price_usd) : rupiah(s.price)}<span className="text-sm font-normal text-slate-500">/orang</span></p>
                                </div>
                                <p className="flex items-center gap-1.5 pb-1 text-xs text-slate-600 sm:text-sm"><Clock className="h-4 w-4 text-brand-700" />Estimasi ±{s.processing_days} hari kerja</p>
                            </div>
                            {!!s.price_usd && <p className="note mt-2 rounded-lg bg-amber-50 px-3 py-1.5 font-medium text-amber-900 ring-1 ring-amber-200 sm:mt-3">* Kurs mengikuti kurs per hari pengajuan.</p>}
                            <p className="note mt-2 text-left text-slate-500">Biaya final tercantum pada invoice yang diterbitkan admin setelah pengajuan.</p>
                            <Link href={route('checkout.visa', { layanan: s.id })} className="btn-primary mt-4 w-full py-3 sm:mt-6">Ajukan Visa</Link>
                        </div>
                    </div>
                ))}
            </div>
        </PublicLayout>
    );
}
