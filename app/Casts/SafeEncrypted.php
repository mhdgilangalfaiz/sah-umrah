<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Sama dengan cast 'encrypted' bawaan Laravel (format terenkripsi identik), tetapi nilai yang tidak bisa dibuka
 * (mis. dibuat dengan APP_KEY lain / data impor dari laptop lain) tampil sebagai null + dicatat di log,
 * bukan membuat seluruh halaman error 500. Data asli di database tidak diubah.
 */
class SafeEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') return null;

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::warning('[DEKRIPSI-GAGAL] '.$model::class." #{$model->getKey()} kolom {$key}: APP_KEY tidak cocok, nilai ditampilkan kosong.");

            return null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null || $value === '' ? null : Crypt::encryptString((string) $value);
    }
}
