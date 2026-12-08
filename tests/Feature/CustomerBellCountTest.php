<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaService;
use App\Notifications\SystemNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Lonceng jamaah: notifikasi tetap terhitung walau halaman tujuannya dibuka, hilang setelah daftar notifikasi dibuka. */
class CustomerBellCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_notification_stays_counted_until_bell_list_is_opened(): void
    {
        $customer = User::factory()->create();
        $service = VisaService::create(['name' => 'Visa Umrah', 'price' => 2_000_000, 'processing_days' => 7, 'is_active' => true]);
        $visa = VisaApplication::create(['code' => 'SAH-V-BELL', 'user_id' => $customer->id, 'visa_service_id' => $service->id, 'pax_count' => 1,
            'status' => 'terbit', 'unit_price' => 2_000_000, 'total_amount' => 2_000_000, 'paid_amount' => 2_000_000]);

        $customer->notify(new SystemNotification('visa', 'Visa Terbit', 'Visa Anda telah terbit.', route('customer.visa.show', $visa), mail: false));

        // membuka halaman visa (tujuan notifikasi) TIDAK menghapus angka di lonceng
        $this->actingAs($customer)->get(route('customer.visa.show', $visa))
            ->assertInertia(fn (Assert $p) => $p->where('unreadNotifications', 1));
        $this->getJson(route('notifications.latest'))->assertJson(['unread' => 1]);

        // membuka daftar notifikasi lewat lonceng → dianggap sudah dilihat
        $this->get(route('notifications.index'))->assertOk();
        $this->getJson(route('notifications.latest'))->assertJson(['unread' => 0]);
    }
}
