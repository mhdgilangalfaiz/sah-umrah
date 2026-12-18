<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Maskapai + logo. Dicocokkan ke paket lewat nama (packages.airline). */
class Airline extends Model
{
    protected $fillable = ['name', 'logo'];

    protected $appends = ['logo_url'];

    /** Peta nama → URL logo, dimuat sekali per request. */
    private static ?array $logos = null;

    public function packages() { return $this->hasMany(Package::class, 'airline', 'name'); }

    /** Rute tiket pesawat yang dilayani maskapai ini (menu Rute & Harga Tiket) */
    public function routes() { return $this->hasMany(FlightRoute::class); }

    public function getLogoUrlAttribute(): ?string
    {
        // belum diunggah admin → logo bawaan (public/images/airlines) bila ada
        return Package::mediaUrl($this->logo) ?? ($this->name ? self::bundledLogo($this->name) : null);
    }

    /**
     * Logo maskapai: utamakan upload admin (menu Maskapai), cadangan file bawaan
     * public/images/airlines/{slug}.webp|png|svg. Nama dicocokkan longgar:
     * "Saudia Airlines" → saudia, "Batik Air Malaysia (OD)" → batik-air.
     */
    public static function logoFor(?string $name): ?string
    {
        if (! $name || ! trim($name)) {
            return null;
        }
        self::$logos ??= static::whereNotNull('logo')->get(['name', 'logo'])
            ->mapWithKeys(fn ($a) => [mb_strtolower($a->name) => $a->logo_url])->all();

        return self::$logos[mb_strtolower(trim($name))] ?? self::bundledLogo($name);
    }

    /** Cari logo bawaan: nama lengkap dulu, lalu buang kata terakhir satu per satu. */
    public static function bundledLogo(string $name): ?string
    {
        $words = explode('-', Str::slug(preg_replace('/\(.*?\)/', '', $name)));
        while ($words) {
            $slug = implode('-', $words);
            foreach (['webp', 'png', 'svg'] as $ext) {
                if (is_file(public_path("images/airlines/{$slug}.{$ext}"))) {
                    return "/images/airlines/{$slug}.{$ext}";
                }
            }
            array_pop($words);
        }

        return null;
    }

    public static function names(): array
    {
        return static::orderBy('name')->pluck('name')->all();
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$logos = null);
        static::deleted(fn () => self::$logos = null);

        // Nama diganti → paket yang memakai nama lama ikut diperbarui agar logo tetap tersambung
        static::updated(function (Airline $a) {
            if ($a->wasChanged('name')) {
                Package::withTrashed()->where('airline', $a->getOriginal('name'))->update(['airline' => $a->name]);
            }
        });
    }
}
