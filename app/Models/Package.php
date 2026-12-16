<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model
{
    use SoftDeletes;

    public const TYPES = ['hemat' => 'Hemat', 'reguler' => 'Reguler', 'plus' => 'Plus (Turki/Dubai)', 'vip' => 'VIP'];
    public const ROOM_TYPES = ['quad' => 'Quad (4 orang)', 'triple' => 'Triple (3 orang)', 'double' => 'Double (2 orang)'];

    /** Kategori paket — dipilih admin di awal form paket. Fasilitas tiap paket tetap diatur admin per paket. */
    public const CATEGORIES = ['grup' => 'Umrah Grup', 'private' => 'Umrah Private'];
    public const CATEGORY_DESCRIPTIONS = [
        'grup' => 'Berangkat bersama rombongan jamaah lain, didampingi tour leader & muthawwif dari keberangkatan hingga kembali ke tanah air.',
        'private' => 'Berangkat hanya bersama keluarga atau tim Anda sendiri, tanpa digabung dengan rombongan jamaah lain.',
    ];

    protected $fillable = [
        'name', 'slug', 'category', 'type', 'summary', 'description', 'duration_days', 'airline', 'includes_flight', 'departure_city',
        'hotel_makkah', 'hotel_makkah_star', 'hotel_makkah_distance', 'hotel_madinah', 'hotel_madinah_star',
        'hotel_madinah_distance', 'price_quad', 'price_triple', 'price_double', 'min_deposit', 'cover_image',
        'gallery', 'itinerary', 'facilities', 'excludes', 'document_requirements', 'is_featured', 'is_active',
    ];

    protected $appends = ['cover_url', 'gallery_urls', 'airline_logo', 'flexible_date'];

    /** Umrah Private: tanggal keberangkatan dipilih jamaah sendiri (bukan dari jadwal yang dibuat admin). */
    public function getFlexibleDateAttribute(): bool
    {
        return $this->category === 'private';
    }

    /** Rentang tanggal yang boleh dipilih untuk paket bertanggal bebas: ['min' => Y-m-d, 'max' => Y-m-d]. */
    public static function flexibleDateRange(): array
    {
        $min = today()->addDays((int) config('payment.settlement_days_before_departure', 40) + (int) config('payment.private_min_lead_days', 14));

        return ['min' => $min->toDateString(), 'max' => today()->addDays((int) config('payment.private_max_days_ahead', 365))->toDateString()];
    }

    /**
     * Jadwal untuk tanggal pilihan jamaah: memakai jadwal yang sudah ada di tanggal itu, atau membuatnya (kuota fleksibel).
     * Jadwal otomatis ini tampil di menu Keberangkatan admin seperti jadwal biasa.
     */
    public function departureForDate(string $date): PackageDeparture
    {
        $dep = \Illuminate\Support\Carbon::parse($date)->startOfDay();

        return $this->departures()->firstOrCreate(
            ['departure_date' => $dep->toDateString()],
            ['return_date' => $dep->copy()->addDays(max(1, $this->duration_days) - 1)->toDateString(), 'quota' => 0],
        );
    }

    /** Logo maskapai dari menu admin Maskapai (null → tampilkan nama maskapai). */
    public function getAirlineLogoAttribute(): ?string
    {
        return Airline::logoFor($this->airline);
    }

    protected static function booted(): void
    {
        // Nama maskapai baru (dari form/seeder) otomatis masuk daftar Maskapai agar admin tinggal unggah logonya
        static::saved(function (Package $p) {
            if ($name = trim((string) $p->airline)) {
                Airline::firstOrCreate(['name' => $name]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'gallery' => 'array', 'itinerary' => 'array', 'facilities' => 'array', 'excludes' => 'array',
            'document_requirements' => 'array', 'is_featured' => 'boolean', 'is_active' => 'boolean', 'includes_flight' => 'boolean',
            'price_quad' => 'integer', 'price_triple' => 'integer', 'price_double' => 'integer', 'min_deposit' => 'integer',
            'duration_days' => 'integer',
        ];
    }

    public static function mediaUrl(?string $path): ?string
    {
        if (! $path) return null;

        return str_starts_with($path, 'http') ? $path : asset('storage/'.$path);
    }

    public function getCoverUrlAttribute(): ?string
    {
        return self::mediaUrl($this->cover_image);
    }

    public function getGalleryUrlsAttribute(): array
    {
        return array_values(array_map(fn ($p) => self::mediaUrl($p), $this->gallery ?? []));
    }

    public function departures() { return $this->hasMany(PackageDeparture::class)->orderBy('departure_date'); }

    public function upcomingDepartures()
    {
        return $this->hasMany(PackageDeparture::class)
            ->where('departure_date', '>', now()->toDateString())
            ->where('status', 'open')->orderBy('departure_date');
    }

    public function priceFor(string $roomType): int
    {
        return (int) match ($roomType) {
            'double' => $this->price_double,
            'triple' => $this->price_triple,
            default => $this->price_quad,
        };
    }

    /** Harga kamar 0 = tipe kamar itu tidak dijual untuk paket ini (mis. brosur hanya mencantumkan Quad). */
    public function roomAvailable(string $roomType): bool
    {
        return array_key_exists($roomType, self::ROOM_TYPES) && $this->priceFor($roomType) > 0;
    }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /** Benar-benar bisa dipesan sekarang: aktif, dan Private (tanggal bebas) atau punya jadwal mendatang yang dibuka */
    public function scopeBookable($q)
    {
        return $q->active()->where(fn ($w) => $w->where('category', 'private')->orWhereHas('upcomingDepartures'));
    }
}
