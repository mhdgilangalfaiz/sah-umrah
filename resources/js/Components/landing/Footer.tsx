import { Link } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { NAV_ITEMS, SectionLink } from './Navbar';
import { waLink } from './lib';
import { SOCIAL_PATHS, WhatsAppIcon } from './shared';
import type { SharedProps } from './types';

interface FooterProps {
    company: SharedProps['company'];
    onHome: boolean;
}

export default function Footer({ company, onHome }: FooterProps) {
    return (
        <footer id="kontak" className="relative scroll-mt-24 bg-primary-900 pb-20 text-white/80 lg:pb-0">
            {/* gelombang di atas footer */}
            <svg viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true" className="absolute inset-x-0 bottom-full h-10 w-full text-primary-900 sm:h-16">
                <path fill="currentColor" d="M0 48c120-24 240-36 360-30s240 30 360 30 240-24 360-30 240 6 360 18v44H0z" />
                <path fill="none" stroke="#E8B923" strokeOpacity=".5" strokeWidth="1.5" d="M0 52c120-24 240-36 360-30s240 30 360 30 240-24 360-30 240 6 360 18" />
            </svg>

            <div className="mx-auto grid max-w-7xl gap-4 px-4 pb-4 pt-5 sm:grid-cols-2 sm:gap-10 sm:pb-10 sm:pt-12 sm:px-6 lg:grid-cols-[1.3fr_0.8fr_1.3fr_0.9fr] lg:px-8">
                {/* HP: logo & nama sebaris, semua blok dibuat ringkas agar footer tidak memenuhi satu layar */}
                <div>
                    <div className="flex items-center gap-3 sm:block">
                        <img src="/images/logo-sah-footer.webp" alt="SAH" loading="lazy" className="h-9 w-auto shrink-0 sm:h-14" />
                        <div className="min-w-0">
                            <p className="font-jakarta text-[13px] font-extrabold uppercase leading-snug tracking-wide text-white sm:mt-3 sm:text-base">{company.name}</p>
                            <p className="text-[11px] leading-snug text-white/70 sm:hidden">{company.tagline || 'Melayani perjalanan ibadah umrah dengan amanah & profesional.'}</p>
                        </div>
                    </div>
                    <p className="mt-2 hidden max-w-xs text-sm leading-relaxed sm:block">{company.tagline || 'Melayani perjalanan ibadah umrah dengan amanah & profesional.'}</p>
                </div>

                <div>
                    <FooterHeading mobileHidden>Navigasi</FooterHeading>
                    <ul className="flex justify-between gap-x-2 whitespace-nowrap border-y border-white/10 py-2.5 text-xs sm:block sm:whitespace-normal sm:text-sm sm:space-y-2.5 sm:border-0 sm:py-0">
                        {NAV_ITEMS.map(({ id, label }) => (
                            <li key={id}>
                                <SectionLink id={id} onHome={onHome} className="rounded transition hover:text-gold-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500">{label}</SectionLink>
                            </li>
                        ))}
                    </ul>
                </div>

                <div>
                    <FooterHeading mobileHidden>Alamat</FooterHeading>
                    <p className="flex gap-2 text-[11px] leading-relaxed sm:gap-2.5 sm:text-sm"><MapPin className="mt-0.5 h-3.5 w-3.5 sm:h-4 sm:w-4 shrink-0 text-gold-500" aria-hidden="true" />{company.address}</p>
                    <a href={waLink(company.whatsapp, "Assalamu'alaikum, saya ingin bertanya tentang layanan umrah.")} target="_blank" rel="noopener noreferrer"
                        className="mt-5 hidden items-center gap-2 rounded-full bg-white text-sm sm:inline-flex sm:px-5 sm:py-2.5 font-bold text-primary-900 transition hover:bg-gold-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2 focus-visible:ring-offset-primary-900">
                        <WhatsAppIcon className="h-4 w-4 text-primary-700" /> Hubungi via WhatsApp
                    </a>
                </div>

                <div className="flex items-center justify-between gap-3 sm:block">
                    <span className="hidden sm:block"><FooterHeading>Ikuti Kami</FooterHeading></span>
                    {/* HP: tombol WhatsApp & ikon sosial dalam satu baris */}
                    <a href={waLink(company.whatsapp, "Assalamu'alaikum, saya ingin bertanya tentang layanan umrah.")} target="_blank" rel="noopener noreferrer"
                        className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-xs font-bold text-primary-900 sm:hidden">
                        <WhatsAppIcon className="h-3.5 w-3.5 text-primary-700" /> Chat WhatsApp
                    </a>
                    <ul className="flex gap-1.5 sm:gap-3">
                        {company.socials.map((s) => (
                            <li key={s.key}>
                                <a href={s.url ?? '#'} target={s.url ? '_blank' : undefined} rel="noopener noreferrer" aria-label={s.label}
                                    className="grid h-8 w-8 place-items-center rounded-full bg-white sm:h-10 sm:w-10 text-primary-900 transition hover:-translate-y-0.5 hover:bg-gold-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2 focus-visible:ring-offset-primary-900">
                                    <svg viewBox="0 0 24 24" className="h-4 w-4 sm:h-[18px] sm:w-[18px]" fill="currentColor" aria-hidden="true"><path d={SOCIAL_PATHS[s.key]} /></svg>
                                </a>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            <div className="border-t border-white/10">
                <div className="mx-auto flex max-w-7xl flex-col items-center gap-1 px-4 py-3 text-center text-[10px] sm:flex-row sm:text-left sm:text-xs sm:py-5 sm:items-center sm:justify-between sm:px-6 lg:px-8">
                    <p>© {new Date().getFullYear()} {company.name}. All rights reserved.</p>
                    <p className="flex items-center gap-3">
                        <Link href={route('pages.show', 'kebijakan-privasi')} className="hover:text-gold-500">Kebijakan Privasi</Link>
                        <span className="text-white/30" aria-hidden="true">|</span>
                        <Link href={route('pages.show', 'syarat-ketentuan')} className="hover:text-gold-500">Syarat &amp; Ketentuan</Link>
                    </p>
                </div>
            </div>
        </footer>
    );
}

/** mobileHidden: judul disembunyikan di HP · inline: di HP tanpa garis & jarak bawah (sebaris dengan isinya) */
function FooterHeading({ children, mobileHidden = false, inline = false }: { children: string; mobileHidden?: boolean; inline?: boolean }) {
    return (
        <p className={`font-jakarta text-sm font-extrabold uppercase tracking-wider text-white sm:mb-4 ${mobileHidden ? 'hidden sm:block' : ''} ${inline ? 'mb-0' : 'mb-4'}`}>
            {children}
            <span className={`mt-2 h-0.5 w-8 rounded-full bg-gold-500 ${inline ? 'hidden sm:block' : 'block'}`} />
        </p>
    );
}
