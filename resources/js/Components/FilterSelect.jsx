import { Check, ChevronDown } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { cx } from './ui';

/**
 * Dropdown filter ringkas — pengganti <select> bawaan yang di HP tampil sangat besar.
 * options: [{ value, label }] · value '' = pilihan "Semua …".
 */
export default function FilterSelect({ value, onChange, options, label, id, disabled = false, className = '' }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);
    const listId = useId();
    const current = options.find((o) => String(o.value) === String(value ?? '')) ?? options[0];

    useEffect(() => {
        if (!open) return undefined;
        const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false);
        const esc = (e) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', close);
        document.addEventListener('touchstart', close);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('touchstart', close);
            document.removeEventListener('keydown', esc);
        };
    }, [open]);

    const pick = (v) => {
        setOpen(false);
        if (String(v) !== String(value ?? '')) onChange(v);
    };

    return (
        <div ref={ref} className={cx('relative', className)}>
            <button type="button" id={id} disabled={disabled} onClick={() => setOpen((o) => !o)}
                aria-haspopup="listbox" aria-expanded={open} aria-controls={listId} aria-label={label ? `${label}: ${current?.label}` : undefined}
                className={cx('input flex items-center justify-between gap-2 border px-3 py-2 text-left disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400', open && 'border-brand-600 ring-1 ring-brand-600')}>
                <span className="min-w-0 truncate">{current?.label}</span>
                <ChevronDown className={cx('h-4 w-4 shrink-0 text-slate-400 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <ul id={listId} role="listbox" className="absolute left-0 top-full z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-xl bg-white py-1 text-[13px] shadow-lg ring-1 ring-slate-200 animate-pop">
                    {options.map((o) => {
                        const active = String(o.value) === String(value ?? '');
                        return (
                            <li key={String(o.value)} role="option" aria-selected={active}>
                                <button type="button" onClick={() => pick(o.value)}
                                    className={cx('flex w-full items-center justify-between gap-2 px-3 py-2 text-left hover:bg-brand-50', active ? 'font-semibold text-brand-800' : 'text-slate-700')}>
                                    {o.label}
                                    {active && <Check className="h-3.5 w-3.5 shrink-0 text-brand-700" />}
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
