import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import CustomerLayout from '@/Layouts/CustomerLayout';
import Modal from '@/Components/Modal';
import { Card, Empty, Input, PageHeader, Select } from '@/Components/ui';
import { date } from '@/lib/format';

const todayIso = () => new Date().toLocaleDateString('en-CA');

/** Periksa isian di browser (sama dengan aturan server) agar kesalahan langsung tampil saat pindah kolom */
const problemsOf = (d) => {
    const e = {};
    if (!d.full_name.trim()) e.full_name = 'Nama lengkap wajib diisi.';
    if (!d.gender) e.gender = 'Pilih jenis kelamin.';
    if (!d.birth_date) e.birth_date = 'Tanggal lahir wajib diisi.';
    else if (d.birth_date >= todayIso()) e.birth_date = 'Tanggal lahir harus sebelum hari ini.';
    if (d.nik && d.nik.length !== 16) e.nik = `NIK harus 16 digit (baru ${d.nik.length} digit).`;
    if (d.passport_number && !/^[A-Z0-9]{6,9}$/.test(d.passport_number)) e.passport_number = 'Nomor paspor terdiri dari 6–9 huruf/angka tanpa spasi (contoh: C1234567).';
    if (d.passport_issued_at && d.passport_issued_at > todayIso()) e.passport_issued_at = 'Tanggal pembuatan paspor tidak boleh di masa depan.';
    if (d.passport_expiry && d.passport_issued_at && d.passport_expiry <= d.passport_issued_at) e.passport_expiry = 'Masa berlaku harus setelah tanggal pembuatan paspor.';
    else if (d.passport_expiry && d.passport_expiry <= todayIso()) e.passport_expiry = 'Paspor ini sudah habis masa berlakunya.';
    return e;
};

const blank = { full_name: '', relation: 'lainnya', gender: '', birth_place: '', birth_date: '', nik: '', phone: '', passport_number: '', passport_place: '', passport_issued_at: '', passport_expiry: '', mahram_id: '', mahram_relation: '' };

export default function Jamaah({ jamaah, relations }) {
    const [edit, setEdit] = useState(null);
    const form = useForm(blank);
    const [touched, setTouched] = useState({});
    const problems = problemsOf(form.data);

    const open = (j) => {
        setEdit(j ?? {});
        form.clearErrors();
        setTouched({});
        form.setData(j ? { ...blank, ...Object.fromEntries(Object.entries(j).map(([k, v]) => [k, v ?? ''])), nik: '', passport_number: '' } : blank);
    };
    const submit = (e) => {
        e.preventDefault();
        if (Object.keys(problems).length) { setTouched(Object.fromEntries(Object.keys(blank).map((k) => [k, true]))); return; }
        const opts = { preserveScroll: true, onSuccess: () => setEdit(null) };
        edit.id ? form.put(route('customer.jamaah.update', edit.id), opts) : form.post(route('customer.jamaah.store'), opts);
    };
    const clean = { nik: (v) => v.replace(/\D/g, ''), passport_number: (v) => v.toUpperCase().replace(/[^A-Z0-9]/g, '') };
    const f = (k) => ({
        value: form.data[k],
        onChange: (e) => form.setData(k, clean[k] ? clean[k](e.target.value) : e.target.value),
        onBlur: () => setTouched((t) => (t[k] ? t : { ...t, [k]: true })),
        error: (touched[k] && problems[k]) || form.errors[k],
    });

    return (
        <CustomerLayout title="Data Jamaah">
            <PageHeader title="Data Jamaah" subtitle="Simpan data keluarga & mahram untuk mempercepat pemesanan berikutnya." actions={<button onClick={() => open(null)} className="btn-primary btn-sm"><Plus className="h-4 w-4" />Tambah Jamaah</button>} />
            {jamaah.length === 0 ? <Card><Empty icon={Users} title="Belum ada data jamaah" /></Card> : (
                <div className="grid gap-4 md:grid-cols-2">
                    {jamaah.map((j) => (
                        <div key={j.id} className="card p-5">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="font-semibold">{j.full_name}</p>
                                    <p className="text-xs text-slate-500">{relations[j.relation]} · {j.gender === 'P' ? 'Perempuan' : 'Laki-laki'} · lahir {date(j.birth_date)}</p>
                                </div>
                                <div className="flex gap-1">
                                    <button onClick={() => open(j)} className="btn-ghost btn-sm"><Pencil className="h-4 w-4" /></button>
                                    <button onClick={() => confirm(`Hapus ${j.full_name}?`) && router.delete(route('customer.jamaah.destroy', j.id), { preserveScroll: true })} className="btn-ghost btn-sm text-red-600"><Trash2 className="h-4 w-4" /></button>
                                </div>
                            </div>
                            <div className="mt-3 grid grid-cols-2 gap-2 text-xs">
                                <div className="rounded-lg bg-sand-100 p-2"><p className="text-slate-500">Paspor</p><p className="font-mono font-semibold">{j.masked_passport ?? '—'}</p></div>
                                <div className="rounded-lg bg-sand-100 p-2"><p className="text-slate-500">Berlaku s/d</p><p className="font-semibold">{date(j.passport_expiry)}</p></div>
                                {j.mahram_name && <div className="col-span-2 rounded-lg bg-brand-50 p-2"><p className="text-slate-500">Mahram</p><p className="font-semibold">{j.mahram_name} ({j.mahram_relation})</p></div>}
                            </div>
                        </div>
                    ))}
                </div>
            )}

            <Modal show={!!edit} onClose={() => setEdit(null)} maxWidth="2xl">
                <form onSubmit={submit} className="max-h-[85vh] overflow-y-auto p-6">
                    <h2 className="text-xl">{edit?.id ? 'Ubah' : 'Tambah'} Data Jamaah</h2>
                    <div className="mt-5 grid gap-4 sm:grid-cols-2">
                        <Input className="sm:col-span-2" label="Nama lengkap (sesuai paspor)" {...f('full_name')} required />
                        <Select label="Hubungan" options={relations} {...f('relation')} />
                        <Select label="Jenis kelamin" options={{ L: 'Laki-laki', P: 'Perempuan' }} placeholder="Pilih" {...f('gender')} required />
                        <Input label="Tempat lahir" {...f('birth_place')} />
                        <Input label="Tanggal lahir" type="date" max={new Date().toLocaleDateString('en-CA')} {...f('birth_date')} required />
                        <Input label="NIK" inputMode="numeric" maxLength={16} placeholder={edit?.has_nik ? '•••• tersimpan (kosongkan bila tidak diubah)' : ''} {...f('nik')} />
                        <Input label="No. HP" {...f('phone')} />
                        <Input label="Nomor paspor" maxLength={9} placeholder={edit?.masked_passport ? `${edit.masked_passport} (kosongkan bila tidak diubah)` : ''} {...f('passport_number')} />
                        <Input label="Tempat terbit paspor" {...f('passport_place')} />
                        <Input label="Tanggal pembuatan paspor" type="date" max={new Date().toLocaleDateString('en-CA')} {...f('passport_issued_at')} />
                        <Input label="Masa berlaku paspor (s.d.)" type="date" min={new Date().toLocaleDateString('en-CA')} {...f('passport_expiry')} />
                        <Select label="Mahram" options={Object.fromEntries(jamaah.filter((x) => x.id !== edit?.id).map((x) => [x.id, x.full_name]))} placeholder="(Tidak ada)" {...f('mahram_id')} />
                        <Input label="Hubungan mahram" placeholder="suami / ayah / kakak" {...f('mahram_relation')} />
                    </div>
                    <div className="mt-6 flex justify-end gap-2">
                        <button type="button" onClick={() => setEdit(null)} className="btn-outline">Batal</button>
                        <button disabled={form.processing} className="btn-primary">Simpan</button>
                    </div>
                </form>
            </Modal>
        </CustomerLayout>
    );
}
