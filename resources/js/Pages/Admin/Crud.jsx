import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import Modal from '@/Components/Modal';
import CropFileInput from '@/Components/CropFileInput';
import { Badge, Card, CardField, CardList, CardSection, Empty, ListCard, PageHeader, Pagination, cx } from '@/Components/ui';
import { dateTime, rupiah } from '@/lib/format';

/** Halaman CRUD generik — field didefinisikan di Admin\CrudController */
export default function Crud({ resource, title, description, columns, fields, items }) {
    const [edit, setEdit] = useState(null);
    const blank = Object.fromEntries(fields.map((f) => [f.name, f.type === 'checkbox' ? true : f.type === 'list' ? '' : f.type === 'image' ? null : f.type === 'select' ? Object.keys(f.options)[0] : '']));
    const form = useForm(blank);

    const open = (item) => {
        form.clearErrors();
        setEdit(item ?? {});
        form.setData(item ? Object.fromEntries(fields.map((f) => [f.name,
            f.type === 'list' ? (item[f.name] ?? []).join('\n') : f.type === 'image' ? null : f.type === 'checkbox' ? !!item[f.name]
                : f.type === 'datetime' ? (item[f.name] ? String(item[f.name]).slice(0, 16) : '')
                : f.type === 'month' ? (item[f.name] ? String(item[f.name]).slice(0, 7) : '') : item[f.name] ?? ''])) : blank);
    };
    const submit = (e) => {
        e.preventDefault();
        form.transform((d) => {
            const out = { ...d };
            fields.forEach((f) => {
                if (f.type === 'list') out[f.name] = String(d[f.name] ?? '').split('\n').map((x) => x.trim()).filter(Boolean);
                if (f.type === 'checkbox') out[f.name] = d[f.name] ? 1 : 0;
            });
            return out;
        });
        const url = edit.id ? route('admin.crud.update', [resource, edit.id]) : route('admin.crud.store', resource);
        form.post(url, { forceFormData: true, preserveScroll: true, onSuccess: () => setEdit(null) });
    };

    const cell = (item, key) => {
        const v = item[key];
        if (key === 'logo') return item.logo_url ? <img src={item.logo_url} alt="" className="h-10 w-28 rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200" /> : <span className="text-xs font-semibold text-amber-700">Belum ada logo</span>;
        if (key === 'image' || key === 'cover_image' || key === 'photo') { const url = item[`${key === 'cover_image' ? 'cover' : key}_url`]; return url ? <img src={url} alt="" className="h-12 w-16 rounded-lg object-cover" /> : '-'; }
        if (key === 'is_active') return v ? <Badge className="bg-emerald-50 text-emerald-700 ring-emerald-600/20">Ya</Badge> : <Badge className="bg-slate-100 text-slate-500 ring-slate-300">Tidak</Badge>;
        if (['price', 'price_oneway', 'price_pp'].includes(key)) return v == null ? <span className="text-slate-400">dikonfirmasi admin</span> : rupiah(v);
        if (key === 'published_at') return v ? dateTime(v) : <span className="text-amber-700">Draft</span>;
        return <span className="line-clamp-2 max-w-xs whitespace-normal">{String(v ?? '-')}</span>;
    };

    const remove = (it) => confirm('Hapus data ini?') && router.delete(route('admin.crud.destroy', [resource, it.id]), { preserveScroll: true });

    // kartu HP: kolom gambar → thumbnail, kolom teks pertama → judul, "Aktif" → lencana kanan atas, sisanya → label & nilai
    const keys = Object.keys(columns);
    const mediaKey = keys.find((k) => ['logo', 'image', 'cover_image', 'photo'].includes(k));
    const titleKey = keys.find((k) => k !== mediaKey && k !== 'is_active');
    const restKeys = keys.filter((k) => k !== mediaKey && k !== titleKey && k !== 'is_active');
    const isLong = (it, k) => typeof it[k] === 'string' && it[k].length > 28;

    return (
        <AdminLayout title={title}>
            <PageHeader title={title} subtitle={description} actions={<button onClick={() => open(null)} className="btn-primary"><Plus className="h-4 w-4" />Tambah</button>} />
            {items.data.length === 0 ? <Card pad={false}><Empty title="Belum ada data" /></Card> : (<>
                <div className="lg:hidden">
                    <CardList>
                        {items.data.map((it) => (
                            <ListCard key={it.id}>
                                <div className="flex items-start gap-3">
                                    {mediaKey && <div className="shrink-0">{cell(it, mediaKey)}</div>}
                                    <p className="min-w-0 flex-1 font-semibold leading-snug text-slate-900">{String(it[titleKey] ?? '-')}</p>
                                    {keys.includes('is_active') && <span className="shrink-0">{it.is_active
                                        ? <Badge className="bg-emerald-50 text-emerald-700 ring-emerald-600/20">Aktif</Badge>
                                        : <Badge className="bg-slate-100 text-slate-500 ring-slate-300">Nonaktif</Badge>}</span>}
                                </div>
                                {restKeys.length > 0 && (
                                    <CardSection className="grid grid-cols-2 gap-4 text-sm">
                                        {restKeys.map((k) => <CardField key={k} label={columns[k]} className={cx(isLong(it, k) && 'col-span-2')}>{cell(it, k)}</CardField>)}
                                    </CardSection>
                                )}
                                <CardSection className="grid grid-cols-2 gap-2">
                                    <button type="button" onClick={() => open(it)} className="btn-outline btn-sm"><Pencil className="h-4 w-4" />Edit</button>
                                    <button type="button" onClick={() => remove(it)} className="btn-sm btn border border-red-200 bg-white text-red-600 hover:bg-red-50"><Trash2 className="h-4 w-4" />Hapus</button>
                                </CardSection>
                            </ListCard>
                        ))}
                    </CardList>
                    <Pagination meta={items} />
                </div>
                <Card pad={false} className="hidden lg:block">
                    <div className="overflow-x-auto"><table className="table-app">
                        <thead><tr>{Object.values(columns).map((c) => <th key={c}>{c}</th>)}<th></th></tr></thead>
                        <tbody className="divide-y divide-slate-100">
                            {items.data.map((it) => (
                                <tr key={it.id}>
                                    {Object.keys(columns).map((k) => <td key={k}>{cell(it, k)}</td>)}
                                    <td className="whitespace-nowrap text-right">
                                        <button onClick={() => open(it)} className="btn-ghost btn-sm"><Pencil className="h-4 w-4" /></button>
                                        <button onClick={() => remove(it)} className="btn-ghost btn-sm text-red-600"><Trash2 className="h-4 w-4" /></button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <Pagination meta={items} />
                </Card>
            </>)}

            <Modal show={!!edit} onClose={() => setEdit(null)} maxWidth="2xl">
                <form onSubmit={submit} className="max-h-[85vh] space-y-4 overflow-y-auto p-6">
                    <h2 className="text-xl">{edit?.id ? 'Ubah' : 'Tambah'} {title}</h2>
                    {fields.map((f) => (
                        <div key={f.name}>
                            {f.type !== 'checkbox' && <label className="label">{f.label}</label>}
                            {f.type === 'text' && <input className="input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)} />}
                            {/* nominal Rupiah: tampil dengan titik ribuan (15.000.000), dikirim angka saja */}
                            {f.type === 'money' && (
                                <div className="relative">
                                    <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500">Rp</span>
                                    <input type="text" inputMode="numeric" className="input pl-10" placeholder="0"
                                        value={String(form.data[f.name] ?? '').replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')}
                                        onChange={(e) => form.setData(f.name, e.target.value.replace(/\D/g, ''))} />
                                </div>
                            )}
                            {f.type === 'number' && <input type="number" className="input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)} />}
                            {f.type === 'month' && <input type="month" className="input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)} />}
                            {f.type === 'datetime' &&<input type="datetime-local" className="input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)} />}
                            {(f.type === 'textarea' || f.type === 'list') && <textarea rows={f.type === 'list' ? 5 : 4} className="input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)} />}
                            {f.type === 'richtext' && <textarea rows={12} className="input font-mono text-xs" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)} placeholder="<p>Paragraf…</p><h3>Subjudul</h3>" />}
                            {f.type === 'select' && <select className="input" value={form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.value)}>{Object.entries(f.options).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>}
                            {f.type === 'checkbox' && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={!!form.data[f.name]} onChange={(e) => form.setData(f.name, e.target.checked)} />{f.label}</label>}
                            {f.type === 'image' && <CropFileInput key={edit?.id ?? 'baru'} heading={f.label} onChange={(file) => form.setData(f.name, file)} />}
                            {form.errors[f.name] && <p className="error">{form.errors[f.name]}</p>}
                        </div>
                    ))}
                    <div className="flex justify-end gap-2 pt-2"><button type="button" onClick={() => setEdit(null)} className="btn-outline">Batal</button><button disabled={form.processing} className="btn-primary">Simpan</button></div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
