import { Link, usePage } from '@inertiajs/react';
import axios from 'axios';
import { Bell } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cx } from './ui';

/** Lonceng panel admin: langsung membuka halaman Notifikasi (tanpa pop-up) — sama seperti portal jamaah. */
export default function NotificationBell({ dark = false }) {
    const { unreadNotifications, auth } = usePage().props;
    const [count, setCount] = useState(unreadNotifications);

    useEffect(() => setCount(unreadNotifications), [unreadNotifications]);

    // jumlah belum dibaca diperbarui berkala tanpa memuat ulang halaman
    useEffect(() => {
        const poll = setInterval(() => {
            axios.get(route('notifications.latest')).then(({ data }) => setCount(data.unread)).catch(() => {});
        }, 45000);
        return () => clearInterval(poll);
    }, []);

    return (
        <Link href={auth.user?.is_admin ? route('admin.notifications') : route('notifications.index')}
            className={cx('relative rounded-xl p-2', dark ? 'text-white hover:bg-white/10' : 'text-slate-600 hover:bg-slate-100')}
            aria-label={count > 0 ? `Notifikasi, ${count} belum dibaca` : 'Notifikasi'}>
            <Bell className="h-5 w-5" />
            {count > 0 && (
                <span className="absolute -right-0.5 -top-0.5 grid h-5 min-w-[20px] place-items-center rounded-full bg-red-500 px-1 text-[11px] font-bold text-white">
                    {count > 99 ? '99+' : count}
                </span>
            )}
        </Link>
    );
}
