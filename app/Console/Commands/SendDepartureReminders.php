<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\FlightOrder;
use App\Models\ReminderLog;
use App\Notifications\SystemNotification;
use App\Support\AdminNotifier;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/**
 * Pengingat keberangkatan umrah H-30, H-7, H-1 ke jamaah + ringkasan ke admin.
 * Tiket pesawat: pengingat H-1 (email) sebelum terbang berangkat & terbang pulang, berisi detail penerbangan.
 */
class SendDepartureReminders extends Command
{
    protected $signature = 'reminders:departures';
    protected $description = 'Kirim pengingat keberangkatan H-30, H-7, H-1';

    private const MESSAGES = [
        30 => 'Keberangkatan Anda tinggal 30 hari lagi. Pastikan seluruh dokumen (paspor, foto, KK/buku nikah) sudah diunggah dan diverifikasi, serta tagihan telah lunas.',
        7 => 'Keberangkatan Anda tinggal 7 hari lagi. Mohon hadir pada jadwal manasik, siapkan perlengkapan ibadah dan pastikan kondisi kesehatan prima.',
        1 => 'InsyaAllah besok Anda berangkat. Mohon tiba di titik kumpul bandara sesuai jadwal yang diinformasikan petugas. Semoga menjadi umrah yang mabrur. 🤲',
    ];

    public function handle(): int
    {
        $summary = [];

        foreach (self::MESSAGES as $days => $message) {
            $date = today()->addDays($days)->toDateString();
            $bookings = Booking::with('user', 'departure.package')->whereIn('status', ['cicilan_berjalan', 'lunas'])
                ->whereHas('departure', fn ($q) => $q->whereDate('departure_date', $date))->get();

            foreach ($bookings as $b) {
                try {
                    ReminderLog::create(['remindable_type' => $b->getMorphClass(), 'remindable_id' => $b->id, 'type' => 'berangkat_h'.$days, 'channel' => 'email', 'sent_on' => today()]);
                } catch (QueryException) {
                    continue;
                }
                $extra = $b->outstandingAmount() > 0 ? ' PERHATIAN: masih ada sisa tagihan Rp'.number_format($b->outstandingAmount(), 0, ',', '.').'.' : '';
                $b->user->notify(new SystemNotification('keberangkatan', ($days === 1 ? 'Besok Berangkat Umrah — ' : "Pengingat Keberangkatan H-{$days} — ").$b->departure->package->name,
                    $message.' Tanggal berangkat: '.$b->departure->departure_date->translatedFormat('l, d F Y').'.'.($days === 1 ? self::umrahDetails($b) : '').$extra,
                    $b->customerUrl(), 'Lihat Pesanan', true, true, $days === 1 ? 'danger' : ($days === 7 ? 'warning' : 'info')));
            }
            if ($bookings->isNotEmpty()) {
                $summary[] = "H-{$days}: ".$bookings->sum('pax_count').' jamaah';
            }
        }

        if ($summary) {
            AdminNotifier::notify('keberangkatan', 'Keberangkatan mendekat', implode(' | ', $summary), route('admin.departures.index'), false, 'warning');
        }
        $flights = $this->flightReminders();
        $this->info(($summary ? implode(' | ', $summary) : 'Tidak ada keberangkatan H-30/H-7/H-1.')." | Tiket H-1: {$flights}");

        return self::SUCCESS;
    }

    /** Detail umrah untuk pengingat H-1: paket, kode, jamaah, maskapai, titik kumpul & penerbangan dari admin */
    private static function umrahDetails(Booking $b): string
    {
        $p = $b->departure->package;
        $info = $b->departure_info ?? [];
        $parts = [
            ' Paket: '.$p->name.' ('.$p->duration_days.' hari), kode pesanan '.$b->code.', '.$b->pax_count.' jamaah.',
            $p->includes_flight !== false && $p->airline ? ' Maskapai: '.$p->airline.($p->departure_city ? ' dari '.$p->departure_city : '').'.' : '',
            ! empty($info['flight_info']) ? ' Penerbangan: '.$info['flight_info'].'.' : '',
            ! empty($info['meeting_at']) ? ' Berkumpul: '.\Illuminate\Support\Carbon::parse($info['meeting_at'])->locale('id')->translatedFormat('l, d F Y \p\u\k\u\l H:i').' WIB'.(! empty($info['meeting_point']) ? ' di '.$info['meeting_point'] : '').'.' : '',
            $b->departure->return_date ? ' Kembali ke tanah air: '.$b->departure->return_date->translatedFormat('d F Y').'.' : '',
        ];

        return implode('', $parts);
    }

    /**
     * Tiket pesawat: H-1 sebelum terbang berangkat & terbang pulang (bila PP) → notifikasi + email berisi
     * maskapai, nomor penerbangan/jadwal, rute, tanggal & jam (bila ada), PNR dan jumlah penumpang.
     */
    private function flightReminders(): int
    {
        $tomorrow = today()->addDay();
        $sent = 0;
        FlightOrder::with('user', 'flight')->whereIn('status', ['cicilan_berjalan', 'dibayar', 'tiket_terbit'])
            // hanya yang mungkin berangkat/pulang besok (pesanan lama: tanggal ada di jadwal seat)
            ->where(fn ($q) => $q->whereDate('depart_date', $tomorrow)->orWhereDate('return_date', $tomorrow)
                ->orWhereNotNull('flight_id'))
            ->get()
            ->each(function (FlightOrder $o) use ($tomorrow, &$sent) {
                foreach (['berangkat' => $o->departAt(), 'pulang' => $o->returnAt()] as $leg => $at) {
                    if (! $at || ! $at->isSameDay($tomorrow)) continue;
                    try {
                        ReminderLog::create(['remindable_type' => $o->getMorphClass(), 'remindable_id' => $o->id, 'type' => 'terbang_'.$leg.'_h1', 'channel' => 'email', 'sent_on' => today()]);
                    } catch (QueryException) {
                        continue;
                    }
                    $o->user?->notify(new SystemNotification('keberangkatan',
                        ($leg === 'pulang' ? 'Besok Penerbangan Pulang — ' : 'Besok Penerbangan Anda — ').$o->code,
                        self::flightMessage($o, $leg, $at), $o->customerUrl(), 'Lihat Tiket', true, true, 'warning'));
                    $sent++;
                }
            });

        return $sent;
    }

    private static function flightMessage(FlightOrder $o, string $leg, $at): string
    {
        $d = $o->flightDetails();
        $t = $o->tripSummary();
        $route = $leg === 'pulang' ? "{$t['destination_city']} ({$t['destination_code']}) → {$t['origin_city']} ({$t['origin_code']})" : "{$t['origin_city']} ({$t['origin_code']}) → {$t['destination_city']} ({$t['destination_code']})";
        // jam hanya diketahui untuk jadwal seat lama / bila admin mengisi jadwal di invoice
        $hour = $o->flight ? ' pukul '.$at->format('H:i').' (waktu setempat)' : '';
        $schedule = $o->flight_id ? implode('; ', $o->flight?->ticketLines() ?? []) : trim((string) $o->ticket_info);

        return 'InsyaAllah besok Anda '.($leg === 'pulang' ? 'terbang pulang' : 'berangkat').'. '
            .'Maskapai: '.($d['airline'] ?? $o->airlineName()).(! empty($d['flight_number']) ? ' · No. penerbangan '.$d['flight_number'] : '').'. '
            .'Rute: '.$route.'. Tanggal: '.$at->translatedFormat('l, d F Y').$hour.'. '
            .($schedule !== '' ? 'Jadwal: '.preg_replace('/\R+/', '; ', $schedule).'. ' : '')
            .($o->pnr ? 'Kode booking (PNR): '.$o->pnr.'. ' : '')
            .'Penumpang: '.$o->pax_count.' orang. '
            .'Mohon tiba di bandara paling lambat 3 jam sebelum jadwal (penerbangan internasional) dan siapkan paspor, e-ticket & dokumen perjalanan.';
    }
}
