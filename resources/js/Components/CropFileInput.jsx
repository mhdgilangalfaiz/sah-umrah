import { ImagePlus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ImageCropper from '@/Components/ImageCropper';
import Modal from '@/Components/Modal';
import { blobToFile } from '@/lib/image';

const CROPPABLE = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Input foto dengan langkah crop (bentuk bebas) sebelum diunggah — dipakai di semua form tambah/ganti foto.
 * Setiap foto yang dipilih dibuka di jendela crop: "Terapkan Crop", "Pakai tanpa crop", atau "Batal" (foto tidak dipakai).
 * multiple → onChange(File[]) setelah semua foto diproses; tunggal → onChange(File|null).
 */
export default function CropFileInput({ onChange, multiple = false, accept = 'image/jpeg,image/png,image/webp', label = 'Pilih foto', heading, className = '' }) {
    const input = useRef(null);
    const [queue, setQueue] = useState([]);   // file menunggu crop
    const [done, setDone] = useState([]);     // hasil yang sudah diproses dalam pilihan ini
    const [picked, setPicked] = useState([]); // hasil akhir yang sedang terpilih (untuk pratinjau)
    const current = queue[0] ?? null;
    const [src, setSrc] = useState(null);

    useEffect(() => {
        if (!current) { setSrc(null); return undefined; }
        const url = URL.createObjectURL(current);
        setSrc(url);
        return () => URL.revokeObjectURL(url);
    }, [current]);

    const previews = usePreviews(picked);

    const start = (files) => {
        const list = [...files];
        if (!list.length) return;
        // SVG/format lain tidak bisa di-crop di browser → langsung dipakai
        const direct = list.filter((f) => !CROPPABLE.includes(f.type));
        setDone(direct);
        setQueue(list.filter((f) => CROPPABLE.includes(f.type)));
        if (direct.length === list.length) finish(direct);
    };
    const finish = (files) => {
        setPicked(files);
        onChange(multiple ? files : (files[0] ?? null));
    };
    const next = (file) => {
        const results = file ? [...done, file] : done;
        const rest = queue.slice(1);
        setDone(results);
        setQueue(rest);
        if (!rest.length) finish(results);
    };

    return (
        <div className={className}>
            <div className="flex flex-wrap items-center gap-3">
                <button type="button" onClick={() => input.current?.click()} className="btn-outline btn-sm"><ImagePlus className="h-4 w-4" />{label}</button>
                <span className="text-xs text-slate-500">{picked.length ? `${picked.length} foto siap diunggah` : 'Foto bisa di-crop setelah dipilih'}</span>
            </div>
            {previews.length > 0 && (
                <div className="mt-2 flex flex-wrap gap-2">
                    {previews.map((p, i) => <img key={i} src={p} alt="" className="h-16 w-16 rounded-lg object-cover ring-1 ring-slate-200" />)}
                </div>
            )}
            <input ref={input} type="file" accept={accept} multiple={multiple} className="hidden"
                onChange={(e) => { start(e.target.files ?? []); e.target.value = ''; }} />

            <Modal show={!!current} maxWidth="4xl" onClose={() => next(null)}>
                {current && src && (
                    <div className="p-4 sm:p-6">
                        <ImageCropper src={src} mime={current.type}
                            heading={[heading, queue.length > 1 ? `${done.length + 1} dari ${done.length + queue.length}` : null].filter(Boolean).join(' · ') || current.name}
                            onApply={(blob) => next(blobToFile(blob, current.name))}
                            onSkip={() => next(current)} skipLabel="Pakai tanpa crop"
                            onCancel={() => next(null)} cancelLabel="Batal" />
                    </div>
                )}
            </Modal>
        </div>
    );
}

/**
 * Jendela crop untuk satu file yang sudah dipilih lewat input sendiri (mis. tombol unggah kustom).
 * onDone(File) bila diterapkan/dipakai apa adanya, onDone(null) bila dibatalkan. Format non-raster (SVG) langsung diteruskan.
 */
export function CropModal({ file, heading, onDone }) {
    const croppable = !!file && CROPPABLE.includes(file.type);
    const [src, setSrc] = useState(null);

    useEffect(() => {
        if (file && !croppable) { onDone(file); return undefined; }
        if (!croppable) { setSrc(null); return undefined; }
        const url = URL.createObjectURL(file);
        setSrc(url);
        return () => URL.revokeObjectURL(url);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [file]);

    return (
        <Modal show={croppable} maxWidth="4xl" onClose={() => onDone(null)}>
            {croppable && src && (
                <div className="p-4 sm:p-6">
                    <ImageCropper src={src} mime={file.type} heading={heading || file.name}
                        onApply={(blob) => onDone(blobToFile(blob, file.name))}
                        onSkip={() => onDone(file)} skipLabel="Pakai tanpa crop"
                        onCancel={() => onDone(null)} cancelLabel="Batal" />
                </div>
            )}
        </Modal>
    );
}

/**
 * Pengganti <input type="file"> untuk unggahan yang boleh foto ATAU dokumen (PDF/ZIP):
 * foto JPG/PNG/WebP dibuka di jendela crop dulu, dokumen langsung diteruskan ke onChange(File|null).
 */
export function FileOrPhotoInput({ onChange, accept, className = 'text-sm', heading }) {
    const [raw, setRaw] = useState(null);
    const [chosen, setChosen] = useState(null);
    const emit = (f) => { setChosen(f); onChange(f); };
    return (
        <>
            <input type="file" accept={accept} className={className}
                onChange={(e) => { const f = e.target.files?.[0] ?? null; e.target.value = ''; if (f && CROPPABLE.includes(f.type)) setRaw(f); else emit(f); }} />
            {chosen && <p className="mt-1 text-xs text-brand-700">Dipilih: {chosen.name}</p>}
            <CropModal file={raw} heading={heading} onDone={(f) => { setRaw(null); if (f) emit(f); }} />
        </>
    );
}

function usePreviews(files) {
    const [urls, setUrls] = useState([]);
    useEffect(() => {
        const made = files.filter((f) => f.type?.startsWith('image/')).map((f) => URL.createObjectURL(f));
        setUrls(made);
        return () => made.forEach((u) => URL.revokeObjectURL(u));
    }, [files]);
    return urls;
}
