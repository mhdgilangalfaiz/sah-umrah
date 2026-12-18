<?php

use Illuminate\Support\Facades\Schedule;

/*
| Penjadwalan (jalankan `php artisan schedule:work` saat lokal,
| atau cron `* * * * * php /path/artisan schedule:run` di server).
*/
Schedule::command('orders:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('reminders:installments')->dailyAt('08:00')->timezone('Asia/Jakarta');
Schedule::command('reminders:departures')->dailyAt('07:00')->timezone('Asia/Jakarta');
Schedule::command('finance:verify-integrity')->everyFifteenMinutes();
Schedule::command('departures:prune-history')->hourly();
Schedule::command('queue:prune-failed --hours=168')->daily();

// Antrean email/WhatsApp notifikasi (QUEUE_CONNECTION=database). Tanpa worker, email tertahan di tabel jobs.
// Di server yang hanya punya cron schedule:run, antrean tetap terkirim tiap menit. Bila ada supervisor
// `php artisan queue:work` yang berjalan terus, baris ini aman (worker berhenti sendiri saat antrean kosong).
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=55')->everyMinute()->withoutOverlapping()->runInBackground();
