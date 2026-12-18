import { Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import FilterBar from '@/Components/FilterBar';
import { Badge, Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination } from '@/Components/ui';
import { date, rupiah } from '@/lib/format';

export default function Index({ packages, filters, categories }) {
    return (
        <AdminLayout title="Paket Umrah">
            <PageHeader title="Paket Umrah" subtitle="Kelola paket, harga, itinerary, hotel, jadwal & kuota." actions={<Link href={route('admin.packages.create')} className="btn-primary"><Plus className="h-4 w-4" />Paket Baru</Link>} />
            <FilterBar routeName="admin.packages.index" filters={filters} fields={[{ name: 'q', type: 'search', label: 'Cari nama paket' }, { name: 'kategori', type: 'select', label: 'Semua kategori', options: categories }]} />
            {packages.data.length === 0 ? <Card pad={false}><Empty title="Belum ada paket" /></Card> : (<>
                {/* HP & tablet: kartu per paket */}
                <div className="lg:hidden">
                    <CardList>{packages.data.map((p) => <PackageCard key={p.id} p={p} categories={categories} />)}</CardList>
                    <Pagination meta={packages} />
                </div>
                {/* Laptop/desktop: tabel */}
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app">
                        <thead><tr><th>Paket</th><th>Kategori</th><th>Jenis</th><th className="!text-right">Harga Quad</th><th className="!text-right">Deposit</th><th>Jadwal terdekat</th><th>Status</th><th></th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {packages.data.map((p) => {
                                const next = p.upcoming_departures[0];
                                return (
                                    <tr key={p.id}>
                                        <td><p className="font-semibold">{p.name}</p><p className="text-xs text-slate-500">{p.duration_days} hari · {p.airline} · {p.departures_count} jadwal</p></td>
                                        <td><CategoryBadge p={p} categories={categories} /></td>
                                        <td className="capitalize">{p.type}</td>
                                        <td className="text-right">{rupiah(p.price_quad)}</td>
                                        <td className="text-right">{rupiah(p.min_deposit)}</td>
                                        <td>{next ? <>{date(next.departure_date)}<span className="block text-xs text-slate-500">{next.unlimited ? 'tanpa batas kuota' : `sisa ${next.remaining}/${next.quota}`}</span></> : '-'}</td>
                                        <td className="space-x-1"><StatusBadges p={p} /></td>
                                        <td className="text-right">
                                            <Link href={route('admin.packages.edit', p.id)} className="btn-ghost btn-sm"><Pencil className="h-4 w-4" /></Link>
                                            <button onClick={() => removePackage(p)} className="btn-ghost btn-sm text-red-600"><Trash2 className="h-4 w-4" /></button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table></div>
                    <Pagination meta={packages} />
                </Card>
            </>)}
        </AdminLayout>
    );
}

const removePackage = (p) => confirm(`Hapus paket ${p.name}?`) && router.delete(route('admin.packages.destroy', p.id));

const CategoryBadge = ({ p, categories }) => (
    <Badge className={p.category === 'private' ? 'bg-sky-50 text-sky-700 ring-sky-600/20' : 'bg-primary-50 text-primary-800 ring-primary-600/20'}>{categories[p.category] ?? p.category}</Badge>
);

const StatusBadges = ({ p }) => <>
    {p.is_active ? <Badge className="bg-emerald-50 text-emerald-700 ring-emerald-600/20">Aktif</Badge> : <Badge className="bg-slate-100 text-slate-500 ring-slate-300">Nonaktif</Badge>}
    {p.is_featured && <Badge className="bg-gold-50 text-gold-800 ring-gold-300">Unggulan</Badge>}
</>;

function PackageCard({ p, categories }) {
    const next = p.upcoming_departures[0];
    return (
        <ListCard>
            {/* 1. paket */}
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-semibold leading-snug text-slate-900">{p.name}</p>
                    <p className="mt-1 text-xs text-slate-500">{p.duration_days} hari · {p.airline} · {p.departures_count} jadwal</p>
                </div>
                <div className="flex shrink-0 flex-col items-end gap-1"><StatusBadges p={p} /></div>
            </div>

            {/* 2. kategori & harga */}
            <CardSection className="grid grid-cols-2 gap-4 text-sm">
                <CardField label="Kategori"><CategoryBadge p={p} categories={categories} /></CardField>
                <CardField label="Jenis"><span className="capitalize">{p.type}</span></CardField>
                <CardField label="Harga Quad">{rupiah(p.price_quad)}</CardField>
                <CardField label="Deposit">{rupiah(p.min_deposit)}</CardField>
            </CardSection>

            {/* 3. jadwal terdekat */}
            <CardSection className="text-sm">
                <CardField label="Jadwal terdekat" sub={next && (next.unlimited ? 'Tanpa batas kuota' : `Sisa ${next.remaining} dari ${next.quota} kursi`)}>
                    {next ? date(next.departure_date) : <span className="font-normal text-slate-400">Belum ada jadwal</span>}
                </CardField>
            </CardSection>

            {/* aksi */}
            <CardSection className="grid grid-cols-2 gap-2">
                <Link href={route('admin.packages.edit', p.id)} className="btn-outline btn-sm"><Pencil className="h-4 w-4" />Edit</Link>
                <button type="button" onClick={() => removePackage(p)} className="btn-sm btn border border-red-200 bg-white text-red-600 hover:bg-red-50"><Trash2 className="h-4 w-4" />Hapus</button>
            </CardSection>
        </ListCard>
    );
}
