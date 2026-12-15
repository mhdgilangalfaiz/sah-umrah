import { Link, router } from '@inertiajs/react';
import { ArrowRight, Info, SlidersHorizontal, User, Users } from 'lucide-react';
import PublicLayout from '@/Layouts/PublicLayout';
import { PackageCard } from '@/Components/Cards';
import { Empty, Pagination } from '@/Components/ui';
import FilterSelect from '@/Components/FilterSelect';

const LOOK = {
    grup: { icon: Users, image: '/images/landing/hero-kaabah.webp' },
    private: { icon: User, image: '/images/landing/nabawi.webp' },
};

/** /paket-umrah → pilih Umrah Grup / Umrah Private; /paket-umrah?kategori=… → daftar paket kategori itu. */
export default function Packages({ packages, filters, types, category, categories, ticketCounts = {} }) {
    const current = categories.find((c) => c.key === category);

    return (
        <PublicLayout title={current ? current.label : 'Paket Umrah'}>
            <section className="relative overflow-hidden bg-brand-900 py-12 text-white">
                <div className="absolute inset-0 bg-pattern opacity-40" />
                <div className="container-app relative">
                    <h1 className="text-3xl text-white sm:text-4xl">{current ? current.label : 'Paket Umrah'}</h1>
                    <p className="mt-2 max-w-2xl text-brand-100">
                        {current ? current.description : 'Pilih cara berangkat yang paling sesuai: bersama rombongan, atau hanya bersama keluarga / tim Anda sendiri.'}
                    </p>
                    {current && (
                        <div className="mt-5 inline-flex rounded-full bg-white/10 p-1 ring-1 ring-white/20">
                            {categories.map((c) => (
                                <Link key={c.key} href={route('packages.index', { kategori: c.key })} preserveScroll
                                    className={`rounded-full px-4 py-1.5 text-sm font-semibold transition ${c.key === category ? 'bg-white text-brand-900' : 'text-white hover:bg-white/10'}`}>
                                    {c.label}
                                </Link>
                            ))}
                        </div>
                    )}
                </div>
            </section>
            {current ? <PackageList packages={packages} filters={filters} types={types} ticketCounts={ticketCounts} /> : <CategoryChooser categories={categories} />}
        </PublicLayout>
    );
}

function CategoryChooser({ categories }) {
    return (
        <div className="container-app py-10">
            <div className="grid gap-6 md:grid-cols-2">
                {categories.map((c) => {
                    const { icon: Icon, image } = LOOK[c.key] ?? LOOK.grup;
                    return (
                        <Link key={c.key} href={route('packages.index', { kategori: c.key })} className="card group overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lift">
                            <div className="relative aspect-[16/8] overflow-hidden">
                                <img src={image} alt="" className="h-full w-full object-cover transition duration-500 group-hover:scale-105" />
                                <div className="absolute inset-0 bg-gradient-to-t from-brand-900/80 via-brand-900/20 to-transparent" />
                                <span className="absolute bottom-4 left-4 inline-flex items-center gap-2 rounded-full bg-white/95 px-3 py-1.5 text-sm font-bold text-brand-800">
                                    <Icon className="h-4 w-4" />{c.label}
                                </span>
                            </div>
                            <div className="flex items-end justify-between gap-4 p-5">
                                <div>
                                    <p className="text-sm text-slate-600">{c.description}</p>
                                    <p className="mt-2 text-xs font-semibold text-slate-500">{c.count > 0 ? `${c.count} paket tersedia` : 'Paket segera hadir'}</p>
                                </div>
                                <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-700 text-white transition group-hover:translate-x-1"><ArrowRight className="h-5 w-5" /></span>
                            </div>
                        </Link>
                    );
                })}
            </div>
        </div>
    );
}

function PackageList({ packages, filters, types, ticketCounts }) {
    const set = (k, v) => router.get(route('packages.index'), { ...filters, [k]: v || undefined }, { preserveState: true, preserveScroll: true, replace: true });
    // filter tiket pesawat hanya tampil bila kategori ini punya paket dengan & tanpa tiket
    const ticketFilter = !!(ticketCounts.termasuk && ticketCounts.tanpa);

    return (
        <div className="container-app py-8">
            <div className="card mb-8 p-4">
                <div className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-700"><SlidersHorizontal className="h-4 w-4 text-gold-500" />Filter paket</div>
                <div className={`grid grid-cols-2 gap-3 ${ticketFilter ? 'md:grid-cols-4' : 'md:grid-cols-3'}`}>
                    <FilterSelect label="Durasi" value={filters.durasi} onChange={(v) => set('durasi', v)}
                        options={[{ value: '', label: 'Semua durasi' }, ...[9, 12, 13, 15].map((d) => ({ value: d, label: `${d} hari` }))]} />
                    <FilterSelect label="Jenis paket" value={filters.jenis} onChange={(v) => set('jenis', v)}
                        options={[{ value: '', label: 'Semua jenis' }, ...Object.entries(types).map(([k, v]) => ({ value: k, label: v }))]} />
                    <FilterSelect label="Harga maksimal" className={ticketFilter ? '' : 'col-span-2 md:col-span-1'} value={filters.harga_maks} onChange={(v) => set('harga_maks', v)}
                        options={[{ value: '', label: 'Semua harga' }, ...[15, 25, 30, 35, 45, 60].map((h) => ({ value: h * 1e6, label: `≤ Rp${h} juta` }))]} />
                    {ticketFilter && (
                        <FilterSelect label="Tiket pesawat" value={filters.tiket} onChange={(v) => set('tiket', v)}
                            options={[{ value: '', label: 'Semua tiket' }, { value: 'termasuk', label: 'Termasuk tiket pesawat' }, { value: 'tanpa', label: 'Tanpa tiket pesawat' }]} />
                    )}
                </div>
                {ticketFilter && (
                    <p className="note mt-3 text-slate-600">
                        <Info className="-mt-0.5 mr-1 inline h-3.5 w-3.5 text-gold-500 sm:h-4 sm:w-4" aria-hidden="true" />
                        Paket <b>tanpa tiket</b> lebih murah (hanya hotel & transportasi). Tiket pesawat bisa dipesan di menu{' '}
                        <Link href={route('flights.index')} className="font-semibold text-brand-700 underline underline-offset-2">Tiket Pesawat</Link>.
                    </p>
                )}
            </div>
            {packages.data.length === 0 ? (
                <div className="card"><Empty title="Paket tidak ditemukan" text="Belum ada paket di kategori ini, atau coba ubah filter pencarian Anda." /></div>
            ) : (
                <div className="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                    {packages.data.map((p) => <PackageCard key={p.id} p={p} />)}
                </div>
            )}
            <div className="mt-6"><Pagination meta={packages} /></div>
        </div>
    );
}
