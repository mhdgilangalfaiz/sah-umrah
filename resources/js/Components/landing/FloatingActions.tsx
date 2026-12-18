import { Bot, X } from 'lucide-react';
import { router } from '@inertiajs/react';
import { animate, motion, useMotionValue, useReducedMotion } from 'motion/react';
import { useEffect, useRef, useState, type PointerEvent } from 'react';
import ChatWidget from '@/Components/ChatWidget';

/*
 * Bertahan selama website terbuka (pindah halaman lewat Inertia tidak memuat ulang modul ini):
 *  - entered: tombol Chat Bot sudah pernah tampil → animasi "muncul dari bawah" hanya sekali di awal,
 *  - chatOpen: jendela chat tetap terbuka saat berpindah halaman.
 */
let entered = false;
let chatOpen = false;

/**
 * Kanan bawah: pill "Chat Bot" yang membuka chatbot internal.
 * Bisa digeser (mouse/sentuh) ke mana saja di layar agar tidak menutupi isi halaman; selama digeser layar dikunci.
 * Setiap pindah halaman kembali ke posisi awal di kanan bawah.
 */
export default function FloatingActions({ chat }: { chat: boolean }) {
    const reduce = useReducedMotion();
    const firstEntrance = useRef(!entered).current; // true hanya pada tampilan pertama
    const [open, setOpenState] = useState(chatOpen);
    const setOpen = (next: boolean | ((o: boolean) => boolean)) => setOpenState((o) => {
        const v = typeof next === 'function' ? next(o) : next;
        chatOpen = v;
        return v;
    });

    useEffect(() => { entered = true; }, []);

    const box = useRef<HTMLDivElement>(null);
    const x = useMotionValue(0);
    const y = useMotionValue(0);

    // pindah halaman (URL berubah) → kembali ke kanan bawah; muat ulang data di halaman yang sama tidak mereset posisi
    useEffect(() => {
        let path = window.location.pathname;
        return router.on('navigate', () => {
            if (window.location.pathname === path) return;
            path = window.location.pathname;
            if (reduce) { x.set(0); y.set(0); return; }
            animate(x, 0, { duration: 0.3 });
            animate(y, 0, { duration: 0.3 });
        });
    }, [x, y, reduce]);
    const moved = useRef(false); // klik setelah menggeser tidak dianggap membuka chat

    // batas bawah: tepat di atas menu bawah HP (diukur langsung), atau dasar layar
    const bottomLimit = () => {
        const m = 12;
        let top = window.innerHeight;
        if (window.innerWidth < 1024) {
            for (const el of document.querySelectorAll<HTMLElement>('[data-bottom-nav]')) {
                const r = el.getBoundingClientRect();
                if (r.height > 0 && r.top > window.innerHeight * 0.6 && r.top < top) top = r.top;
            }
        }
        return top - m;
    };

    /*
     * Geser manual: sejak tombol ditekan, gerakan jari/mouse didengarkan di seluruh layar (bukan hanya di atas tombol),
     * jadi tombol selalu menempel ke arah mana pun digeser — termasuk gerakan cepat — dan langsung dibatasi di dalam
     * layar, tepat di atas menu bawah. Selama ditekan layar dikunci (touchmove dicegah) agar halaman tidak ikut bergulir.
     */
    const stop = useRef<(() => void) | null>(null);
    useEffect(() => () => stop.current?.(), []);

    const onPointerDown = (e: PointerEvent<HTMLDivElement>) => {
        if (e.button !== 0 || !box.current || stop.current) return;
        x.stop(); y.stop();
        const r = box.current.getBoundingClientRect();
        const m = 12, id = e.pointerId, sx = e.clientX, sy = e.clientY, ox = x.get(), oy = y.get();
        const minX = ox + (m - r.left), maxX = ox + (window.innerWidth - m - r.right);
        const minY = oy + (m - r.top), maxY = oy + (bottomLimit() - r.bottom);
        moved.current = false;

        const move = (ev: globalThis.PointerEvent) => {
            if (ev.pointerId !== id) return;
            const dx = ev.clientX - sx, dy = ev.clientY - sy;
            if (!moved.current && Math.hypot(dx, dy) < 5) return; // ketukan biasa tetap membuka chat
            moved.current = true;
            x.set(Math.min(maxX, Math.max(minX, ox + dx)));
            y.set(Math.min(maxY, Math.max(minY, oy + dy)));
        };
        const block = (ev: TouchEvent) => { if (ev.cancelable) ev.preventDefault(); };
        const end = (ev?: globalThis.PointerEvent) => {
            if (ev && ev.pointerId !== id) return;
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', end);
            window.removeEventListener('touchmove', block);
            stop.current = null;
            if (moved.current) setTimeout(() => { moved.current = false; }, 80);
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
        if (e.pointerType !== 'mouse') window.addEventListener('touchmove', block, { passive: false });
        stop.current = () => end();
    };
    const guard = (fn: () => void) => () => { if (moved.current) return; fn(); };

    return (
        <>
            <motion.div ref={box} style={{ x, y, touchAction: 'none' }}
                onPointerDown={onPointerDown}
                title="Geser untuk memindahkan"
                className="fixed bottom-[7.5rem] right-3 z-50 flex cursor-grab select-none flex-col items-end gap-3 active:cursor-grabbing sm:right-6 lg:bottom-6">
                {chat && (
                    <motion.button type="button" onClick={guard(() => setOpen((o) => !o))} aria-label={open ? 'Tutup Chat Bot' : 'Buka Chat Bot'} aria-expanded={open}
                        initial={reduce || !firstEntrance ? false : { opacity: 0, y: 80, scale: 0.6 }} animate={{ opacity: 1, y: 0, scale: 1 }}
                        transition={reduce || !firstEntrance ? undefined : { delay: 1, type: 'spring', stiffness: 420, damping: 14 }}
                        className="flex items-center gap-2.5 rounded-full bg-gradient-to-r from-primary-700 to-primary-900 p-1 text-sm sm:p-2 font-bold text-white sm:py-3 sm:pl-3.5 sm:pr-5 shadow-lg shadow-primary-900/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2">
                        <span className="relative grid h-10 w-10 place-items-center rounded-full bg-white/15 sm:h-8 sm:w-8">
                            {open ? <X className="h-4 w-4" aria-hidden="true" /> : <Bot className="h-5 w-5" aria-hidden="true" />}
                            {!open && (
                                <span className="absolute -right-0.5 -top-0.5 flex h-3 w-3" aria-hidden="true">
                                    <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-green-400 opacity-75 motion-reduce:hidden" />
                                    <span className="relative inline-flex h-3 w-3 rounded-full bg-green-400 ring-2 ring-primary-900" />
                                </span>
                            )}
                        </span>
                        {/* HP: tombol bulat ikon saja agar tidak menutupi isi halaman */}
                        <span className="hidden sm:inline">{open ? 'Tutup' : 'Chat Bot'}</span>
                    </motion.button>
                )}
            </motion.div>
            {chat && <ChatWidget open={open} onOpenChange={setOpen} launcher={false} />}
        </>
    );
}
