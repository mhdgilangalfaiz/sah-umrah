<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use App\Support\MailAllowlist;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Sengaja TIDAK memakai Vite::prefetch(): itu membuat setiap pengunjung mengunduh SEMUA file JS
        // (termasuk halaman admin & library grafik) — boros kuota di HP. Halaman lain dimuat saat dibuka (kecil).
        Carbon::setLocale('id');
        setlocale(LC_TIME, 'id_ID.UTF-8', 'id_ID', 'Indonesian');

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        $this->guardDevMail();
    }

    /**
     * Pengaman uji coba lokal: bila MAIL_ALLOWLIST diisi (mis. "nama*@gmail.com,teman@gmail.com"), email HANYA dikirim
     * ke alamat yang cocok — akun demo ber-alamat orang lain (jaya@gmail.com, dll.) dilewati. Lonceng tidak terpengaruh.
     * Kosongkan di produksi agar semua pelanggan menerima email.
     */
    private function guardDevMail(): void
    {
        if (! MailAllowlist::active()) return;

        Event::listen(MessageSending::class, function (MessageSending $event) {
            $ok = fn ($a) => MailAllowlist::allows($a->getAddress());
            $to = array_values(array_filter($event->message->getTo(), $ok));
            if (! $to) {
                Log::info('[MAIL-ALLOWLIST] dilewati: '.implode(', ', array_map(fn ($a) => $a->getAddress(), $event->message->getTo())));

                return false;
            }
            $event->message->to(...$to);
            $event->message->cc(...array_values(array_filter($event->message->getCc(), $ok)));
            $event->message->bcc(...array_values(array_filter($event->message->getBcc(), $ok)));
        });
    }
}
