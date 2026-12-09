<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Email siaran ke agen — isi sama dengan pesan WhatsApp; format WA (*tebal*, _miring_, ~coret~) diubah ke HTML.
 * Dikirim langsung (notifyNow) dari SendAgentBroadcast, memakai template email yang sama dengan notifikasi lain.
 */
class AgentBroadcastMail extends Notification
{
    public function __construct(public string $title, public string $message) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title.' — '.config('app.name'));
        foreach (preg_split('/\n\s*\n/', trim($this->message)) as $paragraph) {
            $mail->line(new HtmlString(self::waToHtml($paragraph)));
        }

        return $mail->salutation(new HtmlString('Wassalam,<br>PT. Sumatera Andalan Haramain'));
    }

    /** Format WhatsApp → HTML aman (teks di-escape dulu) */
    public static function waToHtml(string $text): string
    {
        $html = e($text);
        $html = preg_replace('/\*([^*\n]+)\*/', '<strong>$1</strong>', $html);
        $html = preg_replace('/(?<![\w])_([^_\n]+)_(?![\w])/', '<em>$1</em>', $html);
        $html = preg_replace('/~([^~\n]+)~/', '<s>$1</s>', $html);

        return nl2br($html, false);
    }
}
