<?php

namespace App\Models;

use App\Support\Airports;
use Illuminate\Database\Eloquent\Model;

/**
 * Rute tiket yang dilayani + harga PERKIRAAN per penumpang (tanpa stok seat).
 * Asal = negara (pelanggan bebas memilih bandara di negara itu), tujuan = bandara pilihan admin.
 * Harga final ditetapkan admin per pengajuan setelah mengecek harga maskapai saat itu.
 */
class FlightRoute extends Model
{
    protected $fillable = ['airline_id', 'origin_country', 'destination_code', 'price_oneway', 'price_pp', 'note', 'is_active'];

    protected $appends = ['airline_name', 'logo_url', 'route_label'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'price_oneway' => 'integer', 'price_pp' => 'integer'];
    }

    public function airline() { return $this->belongsTo(Airline::class); }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /** Harga perkiraan per penumpang; PP tanpa harga khusus → null (dikonfirmasi admin) */
    public function estimate(bool $roundTrip): ?int
    {
        return $roundTrip ? $this->price_pp : $this->price_oneway;
    }

    public function getAirlineNameAttribute(): ?string
    {
        return $this->airline?->name;
    }

    /** Logo maskapai (dipakai juga kolom "Logo" di halaman kelola) */
    public function getLogoUrlAttribute(): ?string
    {
        return Airline::logoFor($this->airline?->name);
    }

    /** "Indonesia → Kuala Lumpur (KUL)" */
    public function getRouteLabelAttribute(): string
    {
        return $this->origin_country.' → '.Airports::label($this->destination_code);
    }

    public function forPublic(): array
    {
        return [
            'id' => $this->id, 'airline_id' => $this->airline_id, 'airline' => $this->airline_name, 'logo' => $this->logo_url,
            'origin_country' => $this->origin_country,
            'destination_code' => $this->destination_code, 'destination_city' => Airports::city($this->destination_code),
            'destination_country' => Airports::country($this->destination_code),
            'price_oneway' => $this->price_oneway, 'price_pp' => $this->price_pp, 'note' => $this->note,
        ];
    }
}
