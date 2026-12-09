<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Status kirim siaran per agen per saluran (wa | email): antri → terkirim / simulasi (WA token kosong atau mailer "log")
 * / dilewati (alamat di luar MAIL_ALLOWLIST saat uji coba lokal) / gagal.
 */
class AgentBroadcastRecipient extends Model
{
    public const STATUSES = ['antri' => 'Dalam antrean', 'terkirim' => 'Terkirim', 'simulasi' => 'Simulasi (belum aktif)', 'dilewati' => 'Dilewati (uji coba lokal)', 'gagal' => 'Gagal'];
    public const CHANNELS = ['wa' => 'WhatsApp', 'email' => 'Email'];

    protected $fillable = ['agent_broadcast_id', 'user_id', 'name', 'channel', 'phone', 'email', 'status', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function broadcast() { return $this->belongsTo(AgentBroadcast::class, 'agent_broadcast_id'); }
    public function user() { return $this->belongsTo(User::class); }
}
