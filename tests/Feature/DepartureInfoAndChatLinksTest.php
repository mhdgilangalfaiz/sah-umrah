<?php

namespace Tests\Feature;

use App\Http\Controllers\Customer\OrderController;
use App\Models\Booking;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\SystemNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Info keberangkatan dari admin setelah lunas, tombol tautan di jawaban chatbot, batas unggah efektif. */
class DepartureInfoAndChatLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = User::where('email', 'jaya.demo@gmail.com')->first();
        $this->admin = User::where('role', User::ROLE_ADMIN)->where('is_active', true)->first();
    }

    /** Booking 1 jamaah dengan pembayaran $paid (null = langsung lunas) */
    private function booking(?int $paid = null): Booking
    {
        $dep = Package::first()->upcomingDepartures()->first();
        $this->actingAs($this->customer)->post('/pesan/umrah', ['departure_id' => $dep->id, 'room_type' => 'quad', 'scheme' => 'cicilan', 'agree' => true,
            'passengers' => [['full_name' => 'Boy', 'gender' => 'L', 'birth_date' => '1990-01-01']]])->assertSessionHasNoErrors();
        $b = Booking::latest('id')->first();
        $this->post('/bayar', ['payable_type' => 'booking', 'code' => $b->code, 'method' => 'qris', 'amount' => $paid ?? $b->total_amount,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post('/bayar/'.Payment::latest('id')->first()->code.'/simulasi', ['status' => 'PAID']);

        return $b->fresh();
    }

    private function info(): array
    {
        return ['meeting_at' => '2027-06-12T05:00', 'meeting_point' => 'Bandara Kualanamu, pintu 3', 'maps_url' => 'https://maps.app.goo.gl/abc',
            'flight_info' => 'Saudia SV 821', 'notes' => 'Bawa paspor asli.'];
    }

    public function test_admin_sends_departure_info_to_paid_booking_and_customer_is_notified(): void
    {
        $b = $this->booking();
        $this->assertSame('lunas', $b->status);

        // sebelum dikirim: halaman jamaah belum punya info keberangkatan
        $this->actingAs($this->customer)->get(route('customer.bookings.show', $b))
            ->assertInertia(fn (Assert $p) => $p->where('booking.departure_info', null));

        Notification::fake();
        $this->actingAs($this->admin)->post(route('admin.bookings.departure-info', $b), $this->info())->assertSessionHasNoErrors();

        $b->refresh();
        $this->assertSame('Bandara Kualanamu, pintu 3', $b->departure_info['meeting_point']);
        $this->assertNotEmpty($b->departure_info['sent_at']);
        Notification::assertSentTo($this->customer, SystemNotification::class, fn ($n, $channels) => $n->category === 'keberangkatan'
            && $n->whatsapp && str_contains($n->message, 'Bandara Kualanamu') && str_contains($n->title, 'Info Keberangkatan'));

        $this->actingAs($this->customer)->get(route('customer.bookings.show', $b))
            ->assertInertia(fn (Assert $p) => $p->where('booking.departure_info.meeting_point', 'Bandara Kualanamu, pintu 3'));

        // kirim ulang → judul "Diperbarui"
        $this->actingAs($this->admin)->post(route('admin.bookings.departure-info', $b), ['meeting_point' => 'Kantor SAH'] + $this->info())->assertSessionHasNoErrors();
        Notification::assertSentTo($this->customer, SystemNotification::class, fn ($n) => str_contains($n->title, 'Diperbarui'));
    }

    public function test_departure_info_requires_paid_booking_admin_role_and_valid_fields(): void
    {
        $unpaid = $this->booking(3_000_000);
        $this->assertNotSame('lunas', $unpaid->status);
        $this->actingAs($this->admin)->post(route('admin.bookings.departure-info', $unpaid), $this->info())->assertStatus(422);

        $paid = $this->booking();
        $this->actingAs($this->customer)->post(route('admin.bookings.departure-info', $paid), $this->info())->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.bookings.departure-info', $paid), ['meeting_at' => '', 'meeting_point' => '', 'maps_url' => 'bukan-url'])
            ->assertSessionHasErrors(['meeting_at', 'meeting_point', 'maps_url']);
        $this->assertNull($paid->fresh()->departure_info);
    }

    public function test_chatbot_answers_include_links_to_the_relevant_page(): void
    {
        $links = fn (string $text) => collect($this->postJson('/bantuan/chat', ['message' => $text])->assertOk()->json('messages'))
            ->last()['options']['links'] ?? [];

        $this->assertSame(route('packages.index'), $links('Informasi Paket Umrah')[0]['url']);
        $this->assertSame(route('flights.index'), $links('Pemesanan Tiket Pesawat')[0]['url']);
        $this->assertSame(route('visa.index'), $links('Layanan Visa Umrah')[0]['url']);
        // tamu: tidak ditawari halaman portal (tagihan) yang butuh login
        $this->assertNotContains(route('customer.billing'), array_column($links('Cara Pembayaran & Cicilan'), 'url'));
    }

    public function test_effective_upload_limit_never_exceeds_php_or_app_limits(): void
    {
        $limit = OrderController::maxUploadBytes(50 * 1024 * 1024);
        $this->assertGreaterThan(0, $limit);
        $this->assertLessThanOrEqual(50 * 1024 * 1024, $limit);
    }
}
