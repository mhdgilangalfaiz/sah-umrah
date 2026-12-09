<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Pengaman uji coba lokal (MAIL_ALLOWLIST): bila diisi, email hanya dikirim ke alamat yang cocok.
 * Kosong (produksi) = semua alamat diizinkan.
 */
class MailAllowlist
{
    /** @return string[] pola alamat (huruf kecil), kosong = tidak dibatasi */
    public static function patterns(): array
    {
        return array_values(array_filter(array_map(fn ($p) => strtolower(trim($p)), explode(',', (string) config('mail.allowlist')))));
    }

    public static function active(): bool
    {
        return self::patterns() !== [];
    }

    public static function allows(?string $email): bool
    {
        if (! $email) return false;
        $patterns = self::patterns();

        return $patterns === [] || Str::is($patterns, strtolower($email));
    }
}
