import { AlertTriangle, UserCheck, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { date } from '@/lib/format';
import { cx } from './ui';

/** Sapaan penumpang (harus sama dengan validasi di CheckoutController) */
export const PASSENGER_TITLES = ['Bapak', 'Ibu', 'Abang', 'Kakak'];

export const emptyPassenger = () => ({ jamaah_id: '', title: '', full_name: '', gender: '', birth_date: '', nik: '', passport_number: '', passport_issued_at: '', passport_expiry: '', mahram_name: '', mahram_relation: '', relation: 'lainnya' });

const todayIso = () => new Date().toLocaleDateString('en-CA');

/** Tanggal ISO + n bulan (meluap seperti Carbon::addMonths: 31 Mar + 8 bulan → 1 Des) */
export const addMonthsIso = (iso, n) => {
    const [y, m, d] = iso.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1 + n, d)).toISOString().slice(0, 10);
};

/**
 * Periksa data satu jamaah di browser, sama dengan aturan server, supaya kesalahan langsung terlihat
 * saat jamaah pindah kolom (tidak menunggu tombol Pesan). Hasil: { namaKolom: pesan }.
 * Kolom paspor tersimpan yang kurang masa berlakunya dilaporkan sebagai `saved_passport`.
 */
export function passengerProblems(v, picked, { departureDate = null, minMonths = 8 } = {}) {
    const e = {};
    const today = todayIso();

    if (!picked) {
        const name = (v.full_name || '').trim();
        if (!name) e.full_name = 'Nama lengkap wajib diisi.';
        else if (name.length < 3) e.full_name = 'Nama lengkap terlalu pendek.';
        if (!v.gender) e.gender = 'Pilih jenis kelamin.';
        if (!v.birth_date) e.birth_date = 'Tanggal lahir wajib diisi.';
        else if (v.birth_date >= today) e.birth_date = 'Tanggal lahir harus sebelum hari ini.';
        else if (v.birth_date < '1900-01-01') e.birth_date = 'Tanggal lahir tidak valid.';
        if (v.nik && v.nik.length !== 16) e.nik = `NIK harus 16 digit (baru ${v.nik.length} digit).`;
    }

    const number = (v.passport_number || '').trim();
    if (number && !/^[A-Z0-9]{6,9}$/.test(number)) e.passport_number = 'Nomor paspor terdiri dari 6–9 huruf/angka tanpa spasi (contoh: C1234567).';
    if (v.passport_issued_at && v.passport_issued_at > today) e.passport_issued_at = 'Tanggal pembuatan paspor tidak boleh di masa depan.';
    if (number && !v.passport_expiry) e.passport_expiry = 'Isi juga masa berlaku paspor.';
    if (v.passport_expiry && !number) e.passport_number = picked?.has_passport ? 'Isi nomor paspor baru (paspor yang diperpanjang mendapat nomor baru).' : 'Isi juga nomor paspor.';

    if (v.passport_expiry && v.passport_issued_at && v.passport_expiry <= v.passport_issued_at) {
        e.passport_expiry = 'Masa berlaku harus setelah tanggal pembuatan paspor.';
    } else if (v.passport_expiry && v.passport_expiry <= today) {
        e.passport_expiry = 'Paspor ini sudah habis masa berlakunya.';
    }

    // Aturan utama: paspor masih berlaku minimal `minMonths` bulan dari tanggal keberangkatan
    const typed = !!v.passport_expiry;
    const expiry = typed ? v.passport_expiry : (picked?.passport_expiry || '');
    if (expiry && departureDate && !e.passport_expiry) {
        const limit = addMonthsIso(departureDate, minMonths);
        if (expiry < limit) {
            e[typed ? 'passport_expiry' : 'saved_passport'] = `Paspor berlaku s.d. ${date(expiry)}. Paspor harus masih berlaku minimal ${minMonths} bulan dari keberangkatan (${date(departureDate)}), yaitu sampai ${date(limit)} atau lebih. Perpanjang paspor dulu, lalu isi data paspor baru.`;
        }
    }

    return e;
}

/** Form data jamaah/penumpang: pilih dari data tersimpan atau isi manual (otomatis tersimpan ke Data Jamaah) */
export default function PassengerFields({ index, value, onChange, saved, errors, passportRequired, showMahram = true, showTitle = false, departureDate = null, minMonths = 8, showAll = false }) {
    // Kolom yang sudah disentuh (ditinggalkan) — peringatan baru muncul setelah jamaah pindah kolom
    const [touched, setTouched] = useState({});
    const set = (k, v) => onChange({ ...value, [k]: v });
    const touch = (k) => () => setTouched((t) => (t[k] ? t : { ...t, [k]: true }));
    const picked = saved.find((s) => String(s.id) === String(value.jamaah_id));
    const problems = passengerProblems(value, picked, { departureDate, minMonths });
    // Peringatan browser didahulukan; pesan server ditampilkan bila kolom itu tidak bermasalah di browser
    const err = (k) => ((touched[k] || showAll) && problems[k]) || errors?.[`passengers.${index}.${k}`];
    const bad = (k) => (err(k) ? 'border-red-400 focus:border-red-500 focus:ring-red-500/30' : '');
    const savedProblem = problems.saved_passport;
    const today = todayIso();

    const passportInputs = (
        <>
            <F label={`Nomor paspor${passportRequired ? '' : ' (bila sudah ada)'}`} err={err('passport_number')}>
                <input className={cx('input uppercase', bad('passport_number'))} maxLength={9} value={value.passport_number} onBlur={touch('passport_number')}
                    onChange={(e) => set('passport_number', e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))} placeholder="C1234567" />
            </F>
            <F label="Tanggal pembuatan paspor" err={err('passport_issued_at')}>
                <input type="date" className={cx('input', bad('passport_issued_at'))} max={today} value={value.passport_issued_at} onBlur={touch('passport_issued_at')}
                    onChange={(e) => set('passport_issued_at', e.target.value)} />
            </F>
            <F label="Masa berlaku paspor (s.d.)" err={err('passport_expiry')} className="sm:col-span-2">
                <input type="date" className={cx('input', bad('passport_expiry'))} min={today} value={value.passport_expiry} onBlur={touch('passport_expiry')}
                    onChange={(e) => { set('passport_expiry', e.target.value); setTouched((t) => ({ ...t, passport_expiry: true })); }} />
                {departureDate && !err('passport_expiry') && (
                    <p className="note mt-1 text-slate-500">Minimal berlaku sampai {date(addMonthsIso(departureDate, minMonths))} ({minMonths} bulan dari keberangkatan).</p>
                )}
            </F>
        </>
    );

    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5" data-passenger={index}>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <p className="font-semibold text-slate-900">{passportRequired ? 'Penumpang' : 'Jamaah'} {index + 1}</p>
                {saved.length > 0 && (
                    <select className="input w-auto py-1.5 text-xs" value={value.jamaah_id} onChange={(e) => { setTouched({}); onChange({ ...value, jamaah_id: e.target.value, passport_number: '', passport_issued_at: '', passport_expiry: '' }); }}>
                        <option value="">+ Isi data baru</option>
                        {saved.map((s) => <option key={s.id} value={s.id}>{s.full_name}</option>)}
                    </select>
                )}
            </div>

            {picked ? (
                <div className="rounded-xl bg-brand-50 p-3 text-sm">
                    <div className="flex items-start gap-3">
                        <UserCheck className="mt-0.5 h-5 w-5 shrink-0 text-brand-700" />
                        <div className="min-w-0">
                            <p className="font-semibold">{picked.full_name}</p>
                            <p className="text-xs text-slate-600">{picked.gender === 'P' ? 'Perempuan' : 'Laki-laki'} · lahir {picked.birth_date ? date(picked.birth_date) : '-'} · paspor {picked.masked_passport ?? <span className="text-amber-700">belum ada</span>}{picked.passport_expiry && ` (berlaku s.d. ${date(picked.passport_expiry)})`}{picked.mahram_name && ` · mahram ${picked.mahram_name}`}</p>
                        </div>
                    </div>
                    {savedProblem && (
                        <p className="note mt-3 flex gap-2 rounded-lg bg-red-50 p-2.5 text-red-700" data-error><AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />{savedProblem}</p>
                    )}
                    {(savedProblem || (passportRequired && !picked.has_passport) || value.passport_number || value.passport_expiry) && (
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">{passportInputs}</div>
                    )}
                </div>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2">
                    {showTitle && (
                        <F label="Sapaan" err={err('title')}>
                            <select className="input" value={value.title} onChange={(e) => set('title', e.target.value)}><option value="">Pilih</option>{PASSENGER_TITLES.map((t) => <option key={t}>{t}</option>)}</select>
                        </F>
                    )}
                    <F label={passportRequired ? 'Nama lengkap (sesuai paspor)' : 'Nama lengkap'} err={err('full_name')} className={showTitle ? '' : 'sm:col-span-2'}>
                        <input className={cx('input', bad('full_name'))} value={value.full_name} onBlur={touch('full_name')} onChange={(e) => set('full_name', e.target.value)} />
                    </F>
                    <F label="Jenis kelamin" err={err('gender')}>
                        <select className={cx('input', bad('gender'))} value={value.gender} onBlur={touch('gender')} onChange={(e) => set('gender', e.target.value)}><option value="">Pilih</option><option value="L">Laki-laki</option><option value="P">Perempuan</option></select>
                    </F>
                    <F label="Tanggal lahir" err={err('birth_date')}>
                        <input type="date" className={cx('input', bad('birth_date'))} max={today} value={value.birth_date} onBlur={touch('birth_date')} onChange={(e) => set('birth_date', e.target.value)} />
                    </F>
                    {!passportRequired && (
                        <F label="NIK (opsional, 16 digit)" err={err('nik')}>
                            <input className={cx('input', bad('nik'))} inputMode="numeric" maxLength={16} value={value.nik} onBlur={touch('nik')} onChange={(e) => set('nik', e.target.value.replace(/\D/g, ''))} />
                            {value.nik && !err('nik') && <p className={cx('note mt-1', value.nik.length === 16 ? 'text-emerald-700' : 'text-slate-500')}>{value.nik.length}/16 digit</p>}
                        </F>
                    )}
                    {passportInputs}
                    {showMahram && (
                        <>
                            <F label="Nama mahram (opsional)"><input className="input" value={value.mahram_name} onChange={(e) => set('mahram_name', e.target.value)} /></F>
                            <F label="Hubungan mahram"><input className="input" placeholder="suami / ayah / saudara" value={value.mahram_relation} onChange={(e) => set('mahram_relation', e.target.value)} /></F>
                        </>
                    )}
                    <p className={cx('flex items-center gap-2 text-xs text-slate-500 sm:col-span-2')}>
                        <UserPlus className="h-3.5 w-3.5 shrink-0" />Data ini otomatis tersimpan di menu Data Jamaah Anda, jadi pemesanan berikutnya tinggal pilih.
                    </p>
                </div>
            )}
        </div>
    );
}

const F = ({ label, err, children, className = '' }) => (
    <div className={className}>
        <label className="label">{label}</label>
        {children}
        {err && <p className="error" data-error>{err}</p>}
    </div>
);
