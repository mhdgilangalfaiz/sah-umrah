import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, LogIn, UserPlus } from 'lucide-react';
import { AnimatePresence, MotionConfig, motion, useReducedMotion } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import AuthBackground from '@/Components/auth/AuthBackground';
import AuthPlane, { PLANE_SRC } from '@/Components/auth/AuthPlane';
import { AuthTabs, type AuthMode, type AuthSlide, type PlaneState } from '@/Components/auth/fields';
import LoginForm from '@/Components/auth/LoginForm';
import RegisterForm from '@/Components/auth/RegisterForm';
import VisualPanel from '@/Components/auth/VisualPanel';

interface AuthScreenProps {
    mode: AuthMode;
    status: string | null;
    canResetPassword: boolean;
    captchaEnabled: boolean;
    lockoutSeconds?: number;
    slides: AuthSlide[];
    /** Diisi setelah login Google berhasil: pesawat langsung terbang lalu menuju alamat ini */
    autoFly?: string | null;
}

const TABS = [
    { key: 'login' as const, label: 'Login', icon: LogIn },
    { key: 'register' as const, label: 'Registrasi', icon: UserPlus },
];
const SWAP = { duration: 0.6, ease: [0.65, 0, 0.35, 1] as const };

/** Kembali ke halaman terakhir sebelum membuka login/daftar (dicatat di app.jsx), atau ke beranda. */
function goBack() {
    let last: string | null = null;
    try { last = sessionStorage.getItem('sah.lastPage'); } catch { /* abaikan */ }
    router.visit(last || route('home'));
}

function useDesktop(): boolean {
    const query = '(min-width: 768px)'; // tablet/iPad ikut tampilan 2 kolom (muat satu layar)
    const [desktop, setDesktop] = useState(() => window.matchMedia(query).matches);
    useEffect(() => {
        const mq = window.matchMedia(query);
        const on = () => setDesktop(mq.matches);
        mq.addEventListener('change', on);
        return () => mq.removeEventListener('change', on);
    }, []);
    return desktop;
}

/**
 * Login & Registrasi dalam satu komponen. Desktop: double slider (panel visual & form bertukar tempat).
 * Pesawat: melayang (idle), jatuh saat gagal, terbang lalu menuju dashboard saat berhasil.
 */
export default function AuthScreen({ mode: initialMode, status, canResetPassword, captchaEnabled, lockoutSeconds = 0, slides, autoFly = null }: AuthScreenProps) {
    const [mode, setMode] = useState<AuthMode>(initialMode);
    const [plane, setPlane] = useState<PlaneState>('idle');
    const [planeKey, setPlaneKey] = useState(0);
    const redirectTo = useRef<string | null>(null);
    const desktop = useDesktop();
    const reduce = useReducedMotion();
    const swapped = desktop && mode === 'register';

    const switchMode = (next: AuthMode) => {
        if (next === mode || plane === 'fly') return;
        setMode(next);
        // URL ikut berubah tanpa memuat ulang (state Inertia dipertahankan)
        window.history.replaceState(window.history.state, '', route(next));
    };

    const onResult = (ok: boolean, to?: string) => {
        if (ok) {
            redirectTo.current = to ?? route('dashboard');
            if (reduce) router.visit(redirectTo.current); else setPlane('fly');
            return;
        }
        if (reduce) return;
        setPlane('crash');
    };

    // Kembali dari Google (sudah login): pesawat melayang sebentar lalu terbang, sama seperti login biasa
    useEffect(() => {
        if (!autoFly) return undefined;
        window.history.replaceState(window.history.state, '', route('login')); // alamat rapi selama animasi
        const t = window.setTimeout(() => onResult(true, autoFly), 700);
        return () => window.clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [autoFly]);

    // pesawat jatuh → kembali melayang setelah 1,7 detik
    useEffect(() => {
        if (plane !== 'crash') return undefined;
        const t = window.setTimeout(() => { setPlane('idle'); setPlaneKey((k) => k + 1); }, 1700);
        return () => window.clearTimeout(t);
    }, [plane]);

    const onPlaneDone = () => { if (plane === 'fly' && redirectTo.current) router.visit(redirectTo.current); };

    // HP: banner di atas form terlalu kecil untuk animasi pesawat,
    // jadi animasi jatuh/terbang ditampilkan di tengah layar (di depan form) — lihat overlay di bawah.
    const centerPlane = !desktop && plane !== 'idle';
    const visual = (
        <VisualPanel slides={slides} mode={mode} plane={desktop ? plane : 'idle'} planeKey={planeKey}
            onPlaneDone={onPlaneDone} planeHidden={centerPlane} compact={!desktop} />
    );
    const formPanel = (
        <div className="flex h-full flex-col justify-center rounded-[1.4rem] border border-white bg-gradient-to-br from-white/80 via-white/65 to-white/50 p-4 shadow-[inset_0_1px_0_#fff] sm:p-7">
            <AuthTabs mode={mode} onChange={switchMode} tabs={TABS} />
            <AnimatePresence mode="wait" initial={false}>
                <motion.div key={mode} className="mt-4 sm:mt-5"
                    initial={{ opacity: 0, x: mode === 'register' ? 28 : -28 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: mode === 'register' ? -28 : 28 }}
                    transition={{ duration: 0.3, ease: 'easeOut' }}>
                    {mode === 'login'
                        ? <LoginForm status={status} canResetPassword={canResetPassword} captchaEnabled={captchaEnabled} lockoutSeconds={lockoutSeconds} busy={plane === 'fly' || !!autoFly} onResult={onResult} onSwitch={() => switchMode('register')} />
                        : <RegisterForm busy={plane === 'fly'} onResult={onResult} onSwitch={() => switchMode('login')} />}
                </motion.div>
            </AnimatePresence>
        </div>
    );

    return (
        <MotionConfig reducedMotion="user">
            <Head title={mode === 'login' ? 'Masuk' : 'Daftar Akun'}>
                <link head-key="preload-slide" rel="preload" as="image" href={slides[0]?.image} />
                <link head-key="preload-plane" rel="preload" as="image" href={PLANE_SRC} />
            </Head>
            <AuthBackground />

            <main className="landing-ds flex min-h-[100dvh] items-center justify-center px-3 py-3 font-jakarta sm:px-6 sm:py-6 text-neutral-900 [color-scheme:light]">
                <div className="auth-fit w-full max-w-[940px]">
                    {/* HP: tombol kembali di atas kartu (di desktop ada tautan "Kembali ke beranda" di bawah kartu) */}
                    <button type="button" onClick={goBack}
                        className="mb-2.5 inline-flex items-center gap-1.5 rounded-full bg-white/90 py-2 pl-3 pr-4 text-sm font-bold text-primary-800 shadow-md ring-1 ring-black/5 backdrop-blur transition active:scale-95 md:hidden">
                        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Kembali
                    </button>

                    <div className="glassy relative grid gap-[10px] rounded-[1.75rem] p-[10px] md:grid-cols-2">
                        {/* panel visual di atas: pesawat yang terbang melintas di depan form */}
                        <motion.div className="relative z-30" initial={false} animate={{ x: swapped ? 'calc(100% + 10px)' : '0%' }} transition={SWAP}>
                            {visual}
                        </motion.div>
                        <motion.div className="relative z-20" initial={false} animate={{ x: swapped ? 'calc(-100% - 10px)' : '0%' }} transition={SWAP}>
                            {formPanel}
                        </motion.div>
                    </div>

                    <p className="mt-4 hidden text-center text-xs text-neutral-600 md:block">
                        <Link href={route('home')} className="font-semibold text-primary-700 hover:underline">← Kembali ke beranda</Link>
                    </p>
                </div>
            </main>

            <AnimatePresence>
                {centerPlane && (
                    <motion.div key={`plane-${planeKey}`} aria-live="polite"
                        className="landing-ds pointer-events-none fixed inset-0 z-50 grid place-items-center overflow-hidden px-8 font-jakarta"
                        initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} transition={{ duration: 0.2 }}>
                        <span aria-hidden="true" className="absolute inset-0 bg-white/40 backdrop-blur-[2px]" />
                        <motion.div className="relative w-[82%] max-w-[360px]" initial={{ scale: 0.85 }} animate={{ scale: 1 }} transition={{ duration: 0.25, ease: 'easeOut' }}>
                            <AuthPlane state={plane} mode={mode} onDone={onPlaneDone} />
                        </motion.div>
                    </motion.div>
                )}
            </AnimatePresence>
        </MotionConfig>
    );
}
