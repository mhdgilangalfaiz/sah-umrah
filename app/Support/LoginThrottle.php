<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Pembatasan percobaan login (anti brute force):
 *   sandi salah → dikunci 1 menit (config auth.login.lockout_minutes);
 *   mencoba lagi saat masih terkunci → sisa kunci ditambah 1 menit lagi.
 * Kunci per email + IP; hitungan direset setelah login berhasil atau 24 jam tanpa percobaan gagal.
 * Email terakhir yang terkunci disimpan di sesi agar hitung mundur tetap tampil setelah halaman di-refresh.
 */
class LoginThrottle
{
    public function __construct(private string $email, private string $ip) {}

    private function key(): string
    {
        return 'login-throttle:'.sha1(Str::lower(trim($this->email)).'|'.$this->ip);
    }

    /** Sisa detik terkunci (0 = boleh mencoba) */
    public function lockedFor(): int
    {
        $until = (int) Cache::get($this->key().':until', 0);

        return max(0, $until - now()->getTimestamp());
    }

    /** Catat kegagalan, kembalikan lama kunci baru (detik; 0 bila belum dikunci) */
    public function fail(): int
    {
        $strikes = (int) Cache::get($this->key().':strikes', 0) + 1;
        Cache::put($this->key().':strikes', $strikes, now()->addDay());

        $free = max(1, (int) config('auth.login.free_attempts', 1));
        if ($strikes < $free) {
            return 0;
        }

        return $this->lockFor(self::step());
    }

    /** Mencoba lagi saat masih terkunci → kunci diperpanjang 1 langkah (default 1 menit). Kembalikan sisa detik baru. */
    public function extend(): int
    {
        return $this->lockFor($this->lockedFor() + self::step());
    }

    private static function step(): int
    {
        return max(1, (int) config('auth.login.lockout_minutes', 1)) * 60;
    }

    private function lockFor(int $seconds): int
    {
        Cache::put($this->key().':until', now()->getTimestamp() + $seconds, now()->addSeconds($seconds));
        session()->put('login_lock_email', Str::lower(trim($this->email)));

        return $seconds;
    }

    /** Sisa kunci untuk email terakhir yang terkunci di sesi ini (dipakai saat halaman login dibuka / di-refresh) */
    public static function remainingForSession(string $ip): int
    {
        $email = (string) session('login_lock_email');

        return $email === '' ? 0 : (new self($email, $ip))->lockedFor();
    }

    public function clear(): void
    {
        Cache::forget($this->key().':strikes');
        Cache::forget($this->key().':until');
        session()->forget('login_lock_email');
    }

    /** "5 menit", "4 menit 12 detik", "40 detik" */
    public static function human(int $seconds): string
    {
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        return trim(($m ? "$m menit " : '').($s ? "$s detik" : ''));
    }
}
