<?php

namespace Tests\Feature;

use App\Models\Package;
use Database\Seeders\FlyerPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Paket dari flyer bisa dibawa ke database lain lewat seeder, tanpa dobel & tanpa menimpa ubahan admin. */
class FlyerPackageSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_paket_flyer_dan_aman_dijalankan_berulang(): void
    {
        Storage::fake('public');

        $this->seed(FlyerPackageSeeder::class);
        $this->assertSame(3, Package::where('category', 'grup')->count());
        $this->assertSame(1, Package::where('category', 'private')->count());

        $syawal = Package::where('slug', 'umrah-syawal-2027')->firstOrFail();
        $this->assertSame([33500000, 35000000, 37000000], [$syawal->price_quad, $syawal->price_triple, $syawal->price_double]);
        $this->assertSame(['2027-03-16', '2027-03-17'], $syawal->departures->pluck('departure_date')->map->toDateString()->all());
        $this->assertNull($syawal->itinerary);
        Storage::disk('public')->assertExists($syawal->cover_image);

        // admin mengubah harga, lalu seeder dijalankan lagi → tidak dobel & ubahan admin tetap
        $syawal->update(['price_quad' => 34000000]);
        $this->seed(FlyerPackageSeeder::class);
        $this->assertSame(4, Package::count());
        $this->assertSame(2, $syawal->departures()->count());
        $this->assertSame(34000000, $syawal->fresh()->price_quad);
    }
}
