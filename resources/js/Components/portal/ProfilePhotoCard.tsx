import { router, usePage } from '@inertiajs/react';
import { Camera, Loader2, Minus, Plus, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ChangeEvent } from 'react';
import Cropper, { type Area } from 'react-easy-crop';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '../landing/ui/dialog';
import UserAvatar from './UserAvatar';

interface Props {
    auth: { user: { name: string; avatar: string | null } };
    errors: Record<string, string>;
    [key: string]: unknown;
}

const MAX = 5 * 1024 * 1024;
const OUT = 800; // sisi hasil potong (px); server memperkecil lagi ke 400×400

/** Potong bagian foto yang dipilih jamaah menjadi persegi OUT×OUT (JPEG). */
async function cropToBlob(src: string, area: Area): Promise<Blob> {
    const img = new Image();
    img.src = src;
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = OUT;
    canvas.height = OUT;
    const ctx = canvas.getContext('2d')!;
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, OUT, OUT);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(img, area.x, area.y, area.width, area.height, 0, 0, OUT, OUT);
    return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('crop'))), 'image/jpeg', 0.9));
}

/** Ganti / hapus foto profil. Foto yang dipilih dipotong dulu oleh jamaah (crop lingkaran) sebelum diunggah. */
export default function ProfilePhotoCard() {
    const { auth, errors } = usePage<Props>().props;
    const input = useRef<HTMLInputElement>(null);
    const [source, setSource] = useState<string | null>(null); // foto asli yang sedang dipotong
    const [preview, setPreview] = useState<string | null>(null); // hasil potong saat mengunggah
    const [crop, setCrop] = useState({ x: 0, y: 0 });
    const [zoom, setZoom] = useState(1);
    const [area, setArea] = useState<Area | null>(null);
    const [busy, setBusy] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);

    useEffect(() => () => { if (source) URL.revokeObjectURL(source); }, [source]);
    useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

    const pick = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { setLocalError('Format foto harus JPG, PNG, atau WebP.'); return; }
        if (file.size > MAX) { setLocalError('Ukuran foto maksimal 5 MB.'); return; }
        setLocalError(null);
        setCrop({ x: 0, y: 0 });
        setZoom(1);
        setArea(null);
        setSource(URL.createObjectURL(file));
    };

    const onCropComplete = useCallback((_: Area, pixels: Area) => setArea(pixels), []);

    const save = async () => {
        if (!source || !area) return;
        let blob: Blob;
        try {
            blob = await cropToBlob(source, area);
        } catch {
            setLocalError('Foto tidak dapat diproses. Coba file lain.');
            setSource(null);
            return;
        }
        setPreview(URL.createObjectURL(blob));
        setSource(null);
        router.post(route('profile.photo.update'), { photo: new File([blob], 'foto-profil.jpg', { type: 'image/jpeg' }) }, {
            forceFormData: true, preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => { setBusy(false); setPreview(null); },
        });
    };

    const remove = () => {
        if (!window.confirm('Hapus foto profil?')) return;
        router.delete(route('profile.photo.destroy'), { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    const error = localError ?? errors.photo;

    return (
        <section className="rounded-3xl border border-white bg-gradient-to-br from-white/90 via-white/75 to-white/60 p-5 shadow-[0_10px_30px_-16px_rgba(11,77,42,0.3),inset_0_1px_0_#fff] sm:p-6">
            <h2 className="font-jakarta text-lg font-extrabold tracking-tight text-neutral-900">Foto Profil</h2>
            <div className="mt-4 flex flex-col items-center gap-5 sm:flex-row">
                <div className="relative">
                    <UserAvatar name={auth.user.name} src={preview ?? auth.user.avatar} className="h-24 w-24 text-2xl ring-4 ring-white shadow-lg" />
                    {busy && <span className="absolute inset-0 grid place-items-center rounded-full bg-neutral-900/40"><Loader2 className="h-6 w-6 animate-spin text-white" aria-label="Mengunggah" /></span>}
                </div>
                <div className="text-center sm:text-left">
                    <div className="flex flex-wrap justify-center gap-2 sm:justify-start">
                        <button type="button" onClick={() => input.current?.click()} disabled={busy}
                            className="inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-primary-700 to-primary-900 px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-primary-700/25 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2">
                            <Camera className="h-4 w-4" aria-hidden="true" /> {auth.user.avatar ? 'Ganti Foto' : 'Unggah Foto'}
                        </button>
                        {auth.user.avatar && (
                            <button type="button" onClick={remove} disabled={busy}
                                className="inline-flex items-center gap-2 rounded-full border-2 border-red-200 bg-white px-5 py-2 text-sm font-bold text-red-600 hover:bg-red-50 disabled:opacity-60">
                                <Trash2 className="h-4 w-4" aria-hidden="true" /> Hapus
                            </button>
                        )}
                    </div>
                    <p className="note mt-2 text-neutral-600">JPG, PNG, atau WebP, maksimal 5 MB. Setelah memilih foto, Anda bisa menggeser dan memperbesar bagian yang ingin dijadikan foto profil.</p>
                    {error && <p className="mt-1 text-xs font-medium text-red-600" role="alert">{error}</p>}
                </div>
            </div>
            <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" onChange={pick} className="hidden" aria-label="Pilih foto profil" />

            <Dialog open={!!source} onOpenChange={(open) => { if (!open) setSource(null); }}>
                <DialogContent className="max-w-md rounded-3xl bg-white p-5 shadow-2xl sm:p-6">
                    <DialogTitle className="pr-10 font-jakarta text-lg font-extrabold tracking-tight text-neutral-900">Atur Foto Profil</DialogTitle>
                    <DialogDescription className="note mt-1 text-neutral-600">Geser foto untuk memilih bagian yang ditampilkan, lalu perbesar atau perkecil.</DialogDescription>

                    <div className="relative mt-4 aspect-square w-full overflow-hidden rounded-2xl bg-neutral-900">
                        {source && (
                            <Cropper image={source} crop={crop} zoom={zoom} minZoom={1} maxZoom={4} aspect={1} cropShape="round" showGrid={false}
                                onCropChange={setCrop} onZoomChange={setZoom} onCropComplete={onCropComplete} />
                        )}
                    </div>

                    <div className="mt-4 flex items-center gap-3">
                        <button type="button" onClick={() => setZoom((z) => Math.max(1, +(z - 0.2).toFixed(2)))} aria-label="Perkecil"
                            className="grid h-9 w-9 shrink-0 place-items-center rounded-full border border-primary-100 text-primary-700 hover:bg-primary-50"><Minus className="h-4 w-4" /></button>
                        <input type="range" min={1} max={4} step={0.01} value={zoom} onChange={(e) => setZoom(Number(e.target.value))} aria-label="Perbesar foto"
                            className="h-2 w-full cursor-pointer accent-primary-700" />
                        <button type="button" onClick={() => setZoom((z) => Math.min(4, +(z + 0.2).toFixed(2)))} aria-label="Perbesar"
                            className="grid h-9 w-9 shrink-0 place-items-center rounded-full border border-primary-100 text-primary-700 hover:bg-primary-50"><Plus className="h-4 w-4" /></button>
                    </div>

                    <div className="mt-5 flex justify-end gap-2">
                        <button type="button" onClick={() => setSource(null)}
                            className="rounded-full border-2 border-neutral-200 px-5 py-2 text-sm font-bold text-neutral-700 hover:bg-neutral-50">Batal</button>
                        <button type="button" onClick={save} disabled={!area}
                            className="rounded-full bg-gradient-to-r from-primary-700 to-primary-900 px-6 py-2.5 text-sm font-bold text-white shadow-md shadow-primary-700/25 disabled:opacity-60">Simpan Foto</button>
                    </div>
                </DialogContent>
            </Dialog>
        </section>
    );
}
