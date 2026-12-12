<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use App\Notifications\SystemNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Kategori paket Umrah Grup / Private, dan email admin hanya untuk notifikasi penting. */
class PackageCategoryAndAdminMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_paket_umrah_menampilkan_pilihan_lalu_daftar_per_kategori(): void
    {
        $grup = Package::active()->first();
        $mandiri = Package::active()->where('id', '!=', $grup->id)->first();
        $mandiri->update(['category' => 'private']);

        $this->get('/paket-umrah')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Public/Packages')->where('category', null)->where('packages', null)->has('categories', 2));

        $this->get('/paket-umrah?kategori=private')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('category', 'private')->where('packages.data', fn ($d) => collect($d)->pluck('id')->contains($mandiri->id)));

        $this->get('/paket-umrah?kategori=grup')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('category', 'grup')->where('packages.data', fn ($d) => collect($d)->pluck('id')->doesntContain($mandiri->id)));

        // tautan lama ?kategori=mandiri dialihkan permanen ke Umrah Private
        $this->get('/paket-umrah?kategori=mandiri')->assertStatus(301)->assertRedirect('/paket-umrah?kategori=private');
    }

    public function test_admin_wajib_memilih_kategori_paket(): void
    {
        $admin = User::where('role', User::ROLE_ADMIN)->first();
        $pkg = Package::first();
        $base = array_merge($pkg->only('name', 'type', 'duration_days', 'departure_city', 'hotel_makkah_star', 'hotel_madinah_star', 'price_quad', 'price_triple', 'price_double', 'min_deposit'), ['is_active' => true]);

        $this->actingAs($admin)->put("/admin/paket/{$pkg->id}", $base)->assertSessionHasErrors('category');
        $this->actingAs($admin)->put("/admin/paket/{$pkg->id}", $base + ['category' => 'private'])->assertSessionHasNoErrors();
        $this->assertSame('private', $pkg->fresh()->category);
    }

    public function test_booking_baru_dikirim_ke_lonceng_dan_email_admin_tetapi_upload_dokumen_hanya_lonceng(): void
    {
        Notification::fake();
        $admin = User::where('role', User::ROLE_ADMIN)->where('is_active', true)->first();
        $customer = User::where('email', 'jaya.demo@gmail.com')->first();
        $dep = Package::first()->upcomingDepartures()->first();

        $this->actingAs($customer)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'cicilan', 'agree' => true,
            'passengers' => [['full_name' => 'Boy', 'gender' => 'L', 'birth_date' => '1990-01-01']]])->assertSessionHasNoErrors();
        $code = Booking::latest('id')->value('code');

        Notification::assertSentTo($admin, SystemNotification::class, fn ($n, $channels) => str_contains($n->title, $code)
            && in_array('database', $channels) && in_array('mail', $channels));

        \App\Support\AdminNotifier::notify('dokumen', 'Dokumen baru menunggu verifikasi', 'tes');
        Notification::assertSentTo($admin, SystemNotification::class, fn ($n, $channels) => $n->category === 'dokumen'
            && in_array('database', $channels) && ! in_array('mail', $channels));
    }
}
