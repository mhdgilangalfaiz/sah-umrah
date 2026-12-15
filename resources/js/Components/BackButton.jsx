import { router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { cx } from './ui';

/*
 * Menghitung kedalaman riwayat di dalam situs: kunjungan baru +1, tombol back/forward browser -1,
 * kunjungan "replace" (mis. ganti filter) tidak dihitung. Bila ada halaman sebelumnya di situs ini →
 * history.back() (posisi & filter halaman sebelumnya tetap); bila tidak (dibuka langsung dari Google/WA) →
 * ke halaman induk yang masuk akal (fallback).
 */
let depth = -1;
let popping = false;
let replacing = false;
if (typeof window !== 'undefined') {
    window.addEventListener('popstate', () => { popping = true; });
    router.on('start', (e) => { replacing = !!e.detail.visit.replace; });
    router.on('navigate', () => {
        if (popping) depth = Math.max(0, depth - 1);
        else if (!(replacing && depth >= 0)) depth += 1;
        popping = false;
        replacing = false;
    });
}

export default function BackButton({ fallback = '/', label = 'Kembali', className = '' }) {
    const back = () => (depth > 0 ? window.history.back() : router.visit(fallback));
    return (
        <button type="button" onClick={back}
            className={cx('inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-sm font-semibold text-brand-700 shadow-sm transition hover:border-brand-600 hover:bg-brand-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600', className)}>
            <ArrowLeft className="h-4 w-4" />{label}
        </button>
    );
}
