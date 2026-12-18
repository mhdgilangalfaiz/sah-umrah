<?php

namespace App\Console\Commands;

use App\Models\PackageDeparture;
use App\Support\DepartureHistory;
use Illuminate\Console\Command;

/** Bersihkan otomatis histori keberangkatan yang sudah lewat sesuai pengaturan admin (1/2 minggu setelah berangkat) */
class PruneDepartureHistory extends Command
{
    protected $signature = 'departures:prune-history';
    protected $description = 'Bersihkan histori keberangkatan yang sudah lewat sesuai pengaturan admin';

    public function handle(): int
    {
        $days = DepartureHistory::retentionDays();
        if (! $days) {
            $this->info('Pembersihan otomatis tidak aktif.');

            return self::SUCCESS;
        }
        $n = 0;
        PackageDeparture::whereNull('history_hidden_at')->where('departure_date', '<=', today()->subDays($days)->toDateString())
            ->lazyById()->each(function (PackageDeparture $d) use (&$n) {
                DepartureHistory::forget($d);
                $n++;
            });
        $this->info("Histori keberangkatan dibersihkan: $n");

        return self::SUCCESS;
    }
}
