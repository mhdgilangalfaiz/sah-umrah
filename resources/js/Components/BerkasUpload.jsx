import { router } from '@inertiajs/react';
import axios from 'axios';
import { FileArchive, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { fileSize, uuid } from '@/lib/format';

/** Cek tanda tangan file: ZIP diawali "PK", RAR diawali "Rar!" (bukan file lain yang hanya diganti namanya) */
async function isRealArchive(file) {
    const b = new Uint8Array(await file.slice(0, 7).arrayBuffer());
    const zip = b[0] === 0x50 && b[1] === 0x4b && ((b[2] === 3 && b[3] === 4) || (b[2] === 5 && b[3] === 6));
    const rar = b[0] === 0x52 && b[1] === 0x61 && b[2] === 0x72 && b[3] === 0x21 && b[4] === 0x1a && b[5] === 0x07;
    return zip || rar;
}

const errorText = (e) => e?.response?.data?.errors
    ? Object.values(e.response.data.errors).flat()[0]
    : e?.response?.status === 429 ? 'Terlalu banyak percobaan. Tunggu 1 menit lalu coba lagi.'
        : e?.response?.data?.message && e.response.status < 500 ? e.response.data.message
            : 'Koneksi terputus saat mengunggah. Periksa internet Anda lalu coba lagi.';

/**
 * Unggah berkas visa: SATU file .zip / .rar (maks. 50 MB).
 * File dikirim per potongan kecil (chunkSize, ±1 MB) agar tidak terhalang batas upload server (error 413 / "failed to upload");
 * tiap potongan dicoba ulang otomatis bila koneksi sempat putus. Server menyatukan & memeriksa berkas (ZIP/RAR asli, tidak rusak).
 */
export default function BerkasUpload({ chunkUrl, maxUpload, chunkSize, resubmit = false }) {
    const inputRef = useRef(null);
    const [file, setFile] = useState(null);
    const [busy, setBusy] = useState(false);
    const [progress, setProgress] = useState(0);
    const [error, setError] = useState('');

    const reset = () => {
        setFile(null); setError(''); setProgress(0);
        if (inputRef.current) inputRef.current.value = '';
    };

    const pick = async (f) => {
        setError(''); setFile(null);
        if (!f) return;
        if (!/\.(zip|rar)$/i.test(f.name)) { setError('Berkas harus berformat .zip atau .rar.'); return; }
        if (f.size === 0) { setError('File kosong. Pilih file .zip/.rar yang berisi dokumen.'); return; }
        if (f.size > maxUpload) { setError(`Ukuran berkas ${fileSize(f.size)} melebihi batas ${fileSize(maxUpload)}. Perkecil ukuran foto/scan lalu kompres ulang.`); return; }
        if (!(await isRealArchive(f))) { setError('File ini bukan .zip/.rar yang asli (mungkin hanya diganti namanya). Kompres ulang dokumen Anda menjadi .zip.'); return; }
        setFile(f);
    };

    const sendChunk = async (body, attempt = 1) => {
        try {
            return await axios.post(chunkUrl, body, { headers: { Accept: 'application/json' } });
        } catch (e) {
            const status = e?.response?.status;
            // putus koneksi / server sibuk → coba lagi (maks. 3x); kesalahan validasi langsung ditampilkan
            if (attempt < 3 && (!status || status >= 500)) {
                await new Promise((r) => setTimeout(r, 1000 * attempt));
                return sendChunk(body, attempt + 1);
            }
            throw e;
        }
    };

    const submit = async (e) => {
        e.preventDefault();
        if (!file || busy) return;
        setBusy(true); setError(''); setProgress(0);
        const id = uuid();
        const total = Math.max(1, Math.ceil(file.size / chunkSize));
        try {
            for (let i = 0; i < total; i++) {
                const body = new FormData();
                body.append('upload_id', id);
                body.append('index', String(i));
                body.append('total', String(total));
                body.append('name', file.name);
                body.append('size', String(file.size));
                body.append('chunk', file.slice(i * chunkSize, (i + 1) * chunkSize), file.name);
                await sendChunk(body);
                setProgress(Math.round(((i + 1) / total) * 100));
            }
            reset();
            router.reload({ preserveScroll: true }); // tampilkan berkas baru + pesan sukses
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="mb-4 rounded-xl border-2 border-dashed border-brand-200 bg-brand-50/50 p-5 text-center">
            <FileArchive className="mx-auto h-8 w-8 text-brand-600" />
            <p className="mt-2 text-sm">Kompres seluruh dokumen pemohon (paspor, foto, KTP, KK, dll.) menjadi <b>satu file .zip atau .rar</b> (maks. {fileSize(maxUpload)}).</p>

            <input ref={inputRef} type="file" accept=".zip,.rar" disabled={busy} onChange={(e) => pick(e.target.files?.[0])} className="mx-auto mt-3 block max-w-full text-sm" />

            {file && !busy && (
                <p className="mx-auto mt-3 flex max-w-md items-center justify-center gap-2 rounded-lg bg-white px-3 py-2 text-sm text-slate-700 ring-1 ring-slate-200">
                    <FileArchive className="h-4 w-4 shrink-0 text-brand-600" /><span className="min-w-0 [overflow-wrap:anywhere]">{file.name} ({fileSize(file.size)})</span>
                    <button type="button" onClick={reset} aria-label="Batal pilih" className="shrink-0 rounded p-0.5 text-slate-400 hover:text-red-600"><X className="h-4 w-4" /></button>
                </p>
            )}
            {error && <p className="error mx-auto max-w-md">{error}</p>}
            {busy && (
                <div className="mx-auto mt-3 max-w-xs">
                    <div className="h-2 overflow-hidden rounded-full bg-slate-200"><div className="h-full bg-brand-600 transition-all" style={{ width: `${progress}%` }} /></div>
                    <p className="mt-1 text-xs text-slate-500">Mengunggah {progress}% · jangan tutup halaman ini</p>
                </div>
            )}

            <button disabled={!file || busy} className="btn-primary mt-3"><Upload className="h-4 w-4" />{busy ? 'Mengunggah…' : resubmit ? 'Ajukan Ulang' : 'Unggah Berkas'}</button>
        </form>
    );
}
