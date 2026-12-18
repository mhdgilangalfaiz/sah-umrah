import { Link, router, usePage } from '@inertiajs/react';
import { Check, CheckCircle2, Inbox, X, AlertTriangle, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import { statusClass, statusLabel } from '@/lib/status';

export const cx = (...c) => c.filter(Boolean).join(' ');

export function Badge({ className = '', children }) {
    return (
        <span className={cx('inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset', className)}>
            {children}
        </span>
    );
}

export function StatusBadge({ status, label }) {
    return <Badge className={statusClass(status)}>{label ?? statusLabel(status)}</Badge>;
}

export function Field({ label, error, hint, children, className = '', required }) {
    return (
        <div className={className}>
            {label && (
                <label className="label">
                    {label} {required && <span className="text-red-500">*</span>}
                </label>
            )}
            {children}
            {hint && !error && <p className="hint">{hint}</p>}
            {error && <p className="error">{error}</p>}
        </div>
    );
}

export function Input({ label, error, hint, className = '', required, ...props }) {
    return (
        <Field label={label} error={error} hint={hint} className={className} required={required}>
            <input className={cx('input', error && 'border-red-400')} required={required} {...props} />
        </Field>
    );
}

export function Select({ label, error, hint, className = '', options = {}, placeholder, required, ...props }) {
    const entries = Array.isArray(options) ? options.map((o) => (typeof o === 'object' ? [o.value, o.label] : [o, o])) : Object.entries(options);
    return (
        <Field label={label} error={error} hint={hint} className={className} required={required}>
            <select className={cx('input', error && 'border-red-400')} required={required} {...props}>
                {placeholder !== undefined && <option value="">{placeholder}</option>}
                {entries.map(([v, l]) => (
                    <option key={v} value={v}>{l}</option>
                ))}
            </select>
        </Field>
    );
}

export function Textarea({ label, error, hint, className = '', rows = 4, required, ...props }) {
    return (
        <Field label={label} error={error} hint={hint} className={className} required={required}>
            <textarea rows={rows} className={cx('input', error && 'border-red-400')} required={required} {...props} />
        </Field>
    );
}

export function PageHeader({ title, subtitle, actions, back }) {
    return (
        <div className={cx('mb-6 flex flex-col gap-3 sm:flex-row sm:justify-between', title ? 'sm:items-end' : 'sm:items-center')}>
            <div className="min-w-0">
                {back && (
                    <Link href={back} className={cx('inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-sm font-semibold text-brand-700 shadow-sm transition hover:border-brand-600 hover:bg-brand-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600', title && 'mb-2')}>
                        <ChevronLeft className="h-4 w-4" /> Kembali
                    </Link>
                )}
                {title && <h1 className="text-xl leading-tight sm:text-3xl">{title}</h1>}
                {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
            </div>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </div>
    );
}

export function Card({ title, actions, children, className = '', pad = true }) {
    return (
        <section className={cx('card', className)}>
            {(title || actions) && (
                <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <h2 className="min-w-0 font-sans text-base font-semibold text-slate-900">{title}</h2>
                    {actions}
                </div>
            )}
            <div className={cx('min-w-0', pad && 'card-pad')}>{children}</div>
        </section>
    );
}

export function Stat({ label, value, icon: Icon, tone = 'brand', sub }) {
    const tones = {
        brand: 'bg-brand-50 text-brand-700',
        gold: 'bg-gold-50 text-gold-700',
        red: 'bg-red-50 text-red-600',
        blue: 'bg-sky-50 text-sky-700',
        slate: 'bg-slate-100 text-slate-600',
    };
    return (
        <div className="card flex items-start gap-4 p-5">
            {Icon && (
                <div className={cx('grid h-11 w-11 shrink-0 place-items-center rounded-xl', tones[tone])}>
                    <Icon className="h-5 w-5" />
                </div>
            )}
            <div className="min-w-0">
                <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</p>
                <p className="mt-1 truncate text-xl font-bold text-slate-900">{value}</p>
                {sub && <p className="mt-0.5 text-xs text-slate-500">{sub}</p>}
            </div>
        </div>
    );
}

export function Empty({ title = 'Belum ada data', text, action, icon: Icon = Inbox }) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-12 text-center">
            <div className="grid h-14 w-14 place-items-center rounded-2xl bg-sand-100 text-gold-600">
                <Icon className="h-7 w-7" />
            </div>
            <p className="mt-4 font-semibold text-slate-800">{title}</p>
            {text && <p className="mt-1 max-w-sm text-sm text-slate-500">{text}</p>}
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}

/** Stepper horizontal (checkout & status visa) */
export function Stepper({ steps, current, failed = false }) {
    return (
        <ol className="flex w-full items-start overflow-x-auto pb-2 scrollbar-none">
            {steps.map((s, i) => {
                const done = i < current;
                const active = i === current;
                return (
                    <li key={s} className="flex min-w-0 flex-1 flex-col items-center text-center sm:min-w-[84px]">
                        <div className="flex w-full items-center">
                            <div className={cx('h-0.5 flex-1', i === 0 ? 'opacity-0' : done || active ? 'bg-brand-600' : 'bg-slate-200')} />
                            <div
                                className={cx(
                                    'grid h-7 w-7 shrink-0 place-items-center rounded-full border-2 text-xs font-bold transition sm:h-9 sm:w-9 sm:text-sm',
                                    done && 'border-brand-700 bg-brand-700 text-white',
                                    active && !failed && 'border-gold-400 bg-gold-50 text-brand-800 ring-4 ring-gold-100',
                                    active && failed && 'border-red-500 bg-red-50 text-red-600',
                                    !done && !active && 'border-slate-200 bg-white text-slate-400',
                                )}
                            >
                                {done ? <Check className="h-4 w-4" /> : active && failed ? <X className="h-4 w-4" /> : i + 1}
                            </div>
                            <div className={cx('h-0.5 flex-1', i === steps.length - 1 ? 'opacity-0' : done ? 'bg-brand-600' : 'bg-slate-200')} />
                        </div>
                        <span className={cx('mt-1.5 break-words px-0.5 text-[11px] font-medium leading-tight sm:mt-2 sm:block sm:px-1 sm:text-xs', steps.length > 4 && !active && 'hidden', active ? (failed ? 'text-red-600' : 'text-brand-800') : done ? 'text-slate-700' : 'text-slate-400')}>
                            {s}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

/**
 * Navigasi halaman: [‹ sebelumnya]  Halaman [ 3 ] dari 12  [berikutnya ›]
 * Ketik nomor lalu Enter untuk langsung ke halaman itu. Dipakai semua tabel (termasuk Log aktivitas & Audit log).
 */
export function PageJump({ current, last, onGo }) {
    const [value, setValue] = useState(String(current));
    useEffect(() => setValue(String(current)), [current]);
    if (!last || last <= 1) return null;

    const open = (n) => {
        const page = Math.min(last, Math.max(1, n));
        setValue(String(page));
        if (page !== current) onGo(page);
    };
    const submit = (e) => {
        e.preventDefault();
        open(parseInt(value, 10) || current);
    };
    const btn = 'grid h-9 w-9 place-items-center rounded-lg transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600';

    return (
        <form onSubmit={submit} className="flex items-center gap-2 text-sm text-slate-600">
            <button type="button" onClick={() => open(current - 1)} disabled={current <= 1} aria-label="Halaman sebelumnya"
                className={cx(btn, current <= 1 ? 'cursor-not-allowed bg-slate-100 text-slate-300' : 'bg-brand-700 text-white hover:bg-brand-800')}>
                <ChevronLeft className="h-4 w-4" />
            </button>
            <label htmlFor="page-jump" className="whitespace-nowrap">Halaman</label>
            <input id="page-jump" type="number" inputMode="numeric" min={1} max={last} value={value}
                onChange={(e) => setValue(e.target.value)} onBlur={() => { if (!value) setValue(String(current)); }}
                className="w-16 rounded-lg border-slate-200 px-2 py-1.5 text-center text-sm font-semibold focus:border-brand-600 focus:ring-brand-600 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" aria-label={`Nomor halaman, 1 sampai ${last}`} />
            <span className="whitespace-nowrap">dari {last}</span>
            <button type="button" onClick={() => open(current + 1)} disabled={current >= last} aria-label="Halaman berikutnya"
                className={cx(btn, current >= last ? 'cursor-not-allowed bg-slate-100 text-slate-300' : 'bg-brand-700 text-white hover:bg-brand-800')}>
                <ChevronRight className="h-4 w-4" />
            </button>
        </form>
    );
}

/** Alamat halaman ke-n dari meta paginator Laravel (nama parameter halaman dideteksi otomatis, mis. ?page / ?inv / ?pay). */
function pageUrl(meta, n) {
    const first = new URL(meta.first_page_url, window.location.origin);
    const lastUrl = new URL(meta.last_page_url, window.location.origin);
    const key = [...first.searchParams.keys()].find((k) => first.searchParams.get(k) !== lastUrl.searchParams.get(k)) ?? 'page';
    first.searchParams.set(key, String(n));
    return first.toString();
}

export function Pagination({ meta }) {
    if (!meta?.links || meta.last_page <= 1) return null;
    return (
        <nav className="grid grid-cols-1 items-center gap-3 border-t border-slate-100 px-4 py-3 text-sm sm:grid-cols-[1fr_auto_1fr]">
            <p className="text-slate-500">
                {meta.from}–{meta.to} dari {meta.total}
            </p>
            <PageJump current={meta.current_page} last={meta.last_page} onGo={(n) => router.get(pageUrl(meta, n), {}, { preserveScroll: true, preserveState: true })} />
            <span className="hidden sm:block" />
        </nav>
    );
}

/** Toast flash message dari server */
export function Flash() {
    const { flash, errors } = usePage().props;
    const [msg, setMsg] = useState(null);

    useEffect(() => {
        const firstError = errors && Object.keys(errors).length && !document.querySelector('form') ? Object.values(errors)[0] : null;
        const m = flash?.success ? { type: 'ok', text: flash.success } : flash?.error ? { type: 'err', text: flash.error } : firstError ? { type: 'err', text: firstError } : null;
        if (m) {
            setMsg(m);
            const t = setTimeout(() => setMsg(null), 5000);
            return () => clearTimeout(t);
        }
    }, [flash, errors]);

    if (!msg) return null;
    return (
        <div className="fixed inset-x-0 top-3 z-[60] flex justify-center px-4">
            <div className={cx('flex max-w-lg animate-pop items-start gap-3 rounded-xl px-4 py-3 text-sm font-medium shadow-lg', msg.type === 'ok' ? 'bg-brand-800 text-white' : 'bg-red-600 text-white')}>
                {msg.type === 'ok' ? <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" /> : <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />}
                <span>{msg.text}</span>
                <button onClick={() => setMsg(null)} className="opacity-70 hover:opacity-100" aria-label="Tutup">
                    <X className="h-4 w-4" />
                </button>
            </div>
        </div>
    );
}

/** Tombol aksi dengan konfirmasi (POST/DELETE via Inertia) */
export function ConfirmButton({ href, method = 'post', data = {}, confirm = 'Yakin?', className = 'btn-outline btn-sm', children }) {
    return (
        <button
            type="button"
            className={className}
            onClick={() => {
                if (window.confirm(confirm)) router.visit(href, { method, data, preserveScroll: true });
            }}
        >
            {children}
        </button>
    );
}

/*
 * Daftar kartu untuk HP & tablet (pengganti tabel admin yang harus digeser kiri-kanan).
 * Pakai bersama tabel: <CardList>…</CardList> tampil di bawah lg, tabelnya dibungkus `hidden lg:block`.
 */
export function CardList({ children }) {
    return <ul className="grid gap-4 md:grid-cols-2 lg:hidden">{children}</ul>;
}

/** tone: warna garis tepi kartu (mis. urgensi atau ada perubahan belum disimpan). */
export function ListCard({ tone = 'border-slate-200', className = '', children }) {
    return <li className={cx('rounded-2xl border bg-white p-4 shadow-sm', tone, className)}>{children}</li>;
}

/** Bagian di dalam kartu, dipisah garis putus-putus agar detail 1 dan detail 2 tidak menempel. */
export function CardSection({ className = '', children }) {
    return <div className={cx('mt-4 border-t border-dashed border-slate-200 pt-4', className)}>{children}</div>;
}

/** Label kecil + nilai di dalam kartu. */
export function CardField({ label, children, sub, className = '' }) {
    return (
        <div className={cx('min-w-0', className)}>
            <p className="text-xs font-medium text-slate-400">{label}</p>
            <div className="mt-1 font-semibold text-slate-800">{children}</div>
            {sub && <p className="text-xs text-slate-500">{sub}</p>}
        </div>
    );
}

export function DefList({ items }) {
    return (
        // HP: 2 kolom berjarak lega agar tidak perlu menggulir jauh; nilai panjang (email, nama hotel panjang) memakai satu baris penuh.
        // Tablet/laptop: auto-fit — card sempit (kolom samping) → 1 kolom; card lebar → 2+ kolom. Teks panjang tidak keluar card.
        <dl className="grid grid-cols-2 gap-x-4 gap-y-4 text-sm sm:grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] sm:gap-x-6 sm:gap-y-3">
            {items.filter(Boolean).map(([k, v]) => (
                <div key={k} className={cx('min-w-0', ((typeof v === 'string' && v.length > 22) || (v && typeof v === 'object')) && 'col-span-2 sm:col-span-1')}>
                    <dt className="text-xs font-medium uppercase tracking-wide text-slate-400">{k}</dt>
                    <dd className="mt-0.5 font-medium text-slate-800 [overflow-wrap:anywhere]">{v ?? '-'}</dd>
                </div>
            ))}
        </dl>
    );
}

export function Progress({ value, className = '' }) {
    return (
        <div className={cx('h-2 w-full overflow-hidden rounded-full bg-slate-100', className)}>
            <div className="h-full rounded-full bg-gradient-to-r from-brand-600 to-gold-400 transition-all" style={{ width: `${Math.min(100, Math.max(0, value))}%` }} />
        </div>
    );
}

export function Stars({ n = 5 }) {
    return <span className="text-gold-400">{'★'.repeat(n)}<span className="text-slate-200">{'★'.repeat(5 - n)}</span></span>;
}

/** Placeholder sampul paket bila belum ada foto */
export function CoverImage({ src, alt, className = '' }) {
    if (src) return <img src={src} alt={alt} loading="lazy" className={cx('h-full w-full object-cover', className)} />;
    return (
        <div className={cx('relative grid h-full w-full place-items-center overflow-hidden bg-gradient-to-br from-brand-800 via-brand-700 to-brand-900', className)}>
            <div className="absolute inset-0 bg-pattern opacity-60" />
            <img src="/images/logo-sah-footer.webp" alt="" className="relative h-20 w-auto opacity-90" />
        </div>
    );
}
