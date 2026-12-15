import { Head } from '@inertiajs/react';
import SiteChrome from '@/Components/landing/SiteChrome';
import { Flash } from '@/Components/ui';
import BackButton from '@/Components/BackButton';

/**
 * Layout halaman publik (paket, detail paket, tiket, visa, checkout, blog, kontak, halaman statis).
 * Memakai kerangka yang sama dengan landing page: bar jam & konsultasi WhatsApp, navbar melayang
 * dengan dropdown Layanan Kami, footer, tombol Chat Bot, dan kembali ke atas.
 */
/** back: tombol Kembali di atas konten — hanya untuk halaman detail (menu utama cukup lewat navbar) · backHref: tujuan bila tidak ada halaman sebelumnya. */
export default function PublicLayout({ title, children, back = false, backHref = '/' }) {
    return (
        <SiteChrome>
            {title && <Head title={title} />}
            <Flash />
            {back && <div className="container-app pb-3 sm:pb-4"><BackButton fallback={backHref} /></div>}
            <div className="animate-page-in">{children}</div>
        </SiteChrome>
    );
}
