import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Star } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { cn } from './lib';
import type { SharedProps } from './types';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from './ui/dialog';

interface ReviewDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    packageOptions: string[];
}

const input = 'block w-full min-w-0 rounded-xl border border-primary-100 bg-white px-3 py-2 text-sm text-neutral-900 placeholder:text-neutral-600/60 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30';
const thisMonth = new Date().toISOString().slice(0, 7);

/** Form "Tulis Ulasan": dikirim ke server, tampil di landing setelah disetujui admin. */
export default function ReviewDialog({ open, onOpenChange, packageOptions }: ReviewDialogProps) {
    const { auth } = usePage<SharedProps>().props;
    const [sent, setSent] = useState(false);
    const form = useForm({ name: auth.user?.name ?? '', city: '', rating: 5, departure_month: '', package_name: '', content: '', website: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('testimonials.store'), {
            preserveScroll: true,
            onSuccess: () => { setSent(true); form.reset(); },
        });
    };
    const change = (next: boolean) => {
        onOpenChange(next);
        if (!next) window.setTimeout(() => setSent(false), 300);
    };

    return (
        <Dialog open={open} onOpenChange={change}>
            {/* Ukuran pas layar: tanpa geser ke samping maupun atas-bawah di HP, tablet, dan desktop.
                Layar pendek (HP miring) → kotak ulasan pindah ke kanan kolom lain. */}
            <DialogContent className="max-h-[calc(100dvh-1.5rem)] w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-3xl bg-white p-4 shadow-2xl sm:p-6 [@media(max-height:560px)]:max-w-3xl [@media(max-height:560px)]:p-4">
                {sent ? (
                    <div className="py-6 text-center">
                        <CheckCircle2 className="mx-auto h-14 w-14 text-primary-500" aria-hidden="true" />
                        <DialogTitle className="mt-4 font-jakarta text-xl font-extrabold text-neutral-900">Jazakallahu khairan!</DialogTitle>
                        <DialogDescription className="mt-2 text-sm text-neutral-600">Ulasan Anda sudah kami terima dan akan tampil setelah diperiksa admin.</DialogDescription>
                        <button type="button" onClick={() => change(false)} className="mt-6 rounded-full border-2 border-primary-700 px-6 py-2.5 text-sm font-bold text-primary-700 hover:bg-primary-50">Tutup</button>
                    </div>
                ) : (
                    <form onSubmit={submit} noValidate className="min-w-0">
                        <DialogTitle className="pr-10 font-jakarta text-lg font-extrabold tracking-tight text-neutral-900 sm:text-xl">Tulis Ulasan</DialogTitle>
                        <DialogDescription className="mt-0.5 pr-10 text-left text-xs text-neutral-600 sm:text-sm [@media(max-height:420px)]:sr-only">Bagikan pengalaman ibadah umrah Anda bersama kami.</DialogDescription>

                        <fieldset className="mt-3 flex items-center [@media(max-height:420px)]:mt-2 justify-between gap-2 rounded-2xl bg-primary-50 px-3 py-1.5 sm:mt-4">
                            <legend className="sr-only">Rating</legend>
                            <span className="text-xs font-semibold text-neutral-900 sm:text-sm" aria-hidden="true">Rating</span>
                            <div className="flex">
                                {[1, 2, 3, 4, 5].map((n) => (
                                    <button key={n} type="button" onClick={() => form.setData('rating', n)} aria-label={`${n} bintang`} aria-pressed={form.data.rating === n}
                                        className="rounded-lg p-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 sm:p-1">
                                        <Star className={cn('h-6 w-6 transition sm:h-7 sm:w-7', n <= form.data.rating ? 'fill-gold-500 text-gold-500' : 'fill-white text-primary-100')} aria-hidden="true" />
                                    </button>
                                ))}
                            </div>
                        </fieldset>

                        <div className="mt-3 grid gap-3 sm:mt-4 [@media(max-height:560px)]:grid-cols-2">
                            <div className="grid min-w-0 grid-cols-2 gap-x-2.5 gap-y-2.5 sm:gap-x-3">
                                <Field label="Nama" error={form.errors.name}>
                                    <input className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={100} required />
                                </Field>
                                <Field label="Kota asal" error={form.errors.city}>
                                    <input className={input} value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} maxLength={60} placeholder="mis. Medan" />
                                </Field>
                                <Field label="Bulan berangkat" error={form.errors.departure_month}>
                                    <input type="month" max={thisMonth} className={input} value={form.data.departure_month} onChange={(e) => form.setData('departure_month', e.target.value)} />
                                </Field>
                                <Field label="Paket" error={form.errors.package_name}>
                                    <select className={cn(input, 'truncate pr-8')} value={form.data.package_name} onChange={(e) => form.setData('package_name', e.target.value)}>
                                        <option value="">Pilih paket</option>
                                        {packageOptions.map((p) => <option key={p} value={p}>{p}</option>)}
                                    </select>
                                </Field>
                            </div>
                            <Field label="Ulasan" error={form.errors.content} className="flex min-w-0 flex-col">
                                <textarea className={cn(input, 'h-24 resize-none sm:h-28 [@media(max-height:560px)]:h-auto [@media(max-height:560px)]:flex-1')} value={form.data.content}
                                    onChange={(e) => form.setData('content', e.target.value)} maxLength={1500}
                                    placeholder="Ceritakan pelayanan, hotel, pembimbing, dan pengalaman ibadah Anda…" required />
                            </Field>
                        </div>
                        {/* jebakan bot, disembunyikan dari pengguna */}
                        <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />

                        <button type="submit" disabled={form.processing}
                            className="mt-4 w-full rounded-full [@media(max-height:420px)]:mt-3 bg-gradient-to-r from-primary-700 to-primary-900 py-2.5 text-sm font-bold text-white shadow-md shadow-primary-700/25 transition hover:shadow-lg disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 sm:mt-5 sm:py-3 sm:text-base">
                            {form.processing ? 'Mengirim…' : 'Kirim Ulasan'}
                        </button>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

function Field({ label, error, className, children }: { label: string; error?: string; className?: string; children: ReactNode }) {
    return (
        <label className={cn('block min-w-0', className)}>
            <span className="mb-1 block text-xs font-semibold text-neutral-900 sm:text-sm">{label}</span>
            {children}
            {error && <span className="mt-0.5 block text-[11px] font-medium leading-tight text-red-600">{error}</span>}
        </label>
    );
}
