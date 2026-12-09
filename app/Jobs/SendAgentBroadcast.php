<?php

namespace App\Jobs;

use App\Models\AgentBroadcast;
use App\Models\AgentBroadcastRecipient;
use App\Notifications\AgentBroadcastMail;
use App\Services\WhatsAppService;
use App\Support\AgentMessage;
use App\Support\MailAllowlist;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Kirim siaran ke semua penerima yang masih "antri": email lebih dulu, lalu WhatsApp satu per satu dengan jeda
 * (mengurangi risiko nomor WA diblokir karena mengirim terlalu cepat).
 * Dijalankan setelah respons dikirim ke browser → tidak perlu queue worker.
 */
class SendAgentBroadcast
{
    use Dispatchable;

    public function __construct(public int $broadcastId) {}

    public function handle(WhatsAppService $wa): void
    {
        $broadcast = AgentBroadcast::find($this->broadcastId);
        if (! $broadcast) return;

        @set_time_limit(0);
        $simulate = ! config('services.whatsapp.token');
        $delay = (float) config('services.whatsapp.broadcast_delay', 2);
        $first = true;

        foreach ($broadcast->recipientsList()->where('status', 'antri')->orderBy('channel')->get() as $r) {
            if ($r->channel === 'email') {
                $this->sendEmail($broadcast, $r);

                continue;
            }
            if (! $r->phone) {
                $r->update(['status' => 'gagal', 'error' => 'Nomor WhatsApp belum diisi']);

                continue;
            }
            if (! $first && $delay > 0 && ! $simulate) usleep((int) ($delay * 1_000_000));
            $first = false;

            $res = $wa->sendDetailed($r->phone, AgentMessage::personalize($broadcast->message, $r->name));
            $r->update([
                'status' => $res['ok'] ? ($res['simulated'] ? 'simulasi' : 'terkirim') : 'gagal',
                'error' => $res['ok'] ? null : ($res['reason'] ?? 'Ditolak penyedia WhatsApp'),
                'sent_at' => $res['ok'] ? now() : null,
            ]);
        }
    }

    private function sendEmail(AgentBroadcast $broadcast, AgentBroadcastRecipient $r): void
    {
        if (! $r->email) {
            $r->update(['status' => 'gagal', 'error' => 'Email belum diisi']);

            return;
        }
        if (! MailAllowlist::allows($r->email)) {
            $r->update(['status' => 'dilewati', 'error' => 'Di luar MAIL_ALLOWLIST (mode uji coba)']);

            return;
        }

        try {
            Notification::route('mail', [$r->email => $r->name])
                ->notifyNow(new AgentBroadcastMail($broadcast->title, AgentMessage::personalize($broadcast->message, $r->name)));
            $simulated = in_array(config('mail.default'), ['log', 'array'], true);
            $r->update(['status' => $simulated ? 'simulasi' : 'terkirim', 'error' => null, 'sent_at' => now()]);
        } catch (Throwable $e) {
            report($e);
            $r->update(['status' => 'gagal', 'error' => Str::limit('Email gagal: '.$e->getMessage(), 250)]);
        }
    }
}
