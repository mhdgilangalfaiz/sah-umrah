<?php

namespace Tests\Feature;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\Captcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Captcha, pesan gagal yang seragam, dan kunci bertingkat 5 → 10 menit. */
class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.login.captcha' => true, 'auth.login.free_attempts' => 1, 'auth.login.lockout_minutes' => 1]);
    }

    private function login(array $data, string $captcha = 'ABCDE')
    {
        return $this->withSession(Captcha::fake('ABCDE'))->post('/login', $data + ['captcha' => $captcha]);
    }

    public function test_captcha_image_and_wrong_captcha(): void
    {
        $this->get(route('captcha.login'))->assertOk()->assertHeader('content-type', 'image/png');

        $u = User::factory()->create(['email' => 'budi@gmail.com']);
        $this->login(['email' => $u->email, 'password' => 'password'], 'ZZZZZ')->assertSessionHasErrors('captcha');
        $this->assertGuest();

        $this->login(['email' => $u->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
    }

    public function test_failure_message_is_identical_and_does_not_mention_gmail(): void
    {
        User::factory()->admin()->create(['email' => 'finance@sah.co.id']);
        $cases = [
            ['email' => 'orang@yahoo.com', 'password' => 'x'],          // pelanggan non-gmail
            ['email' => 'finance@sah.co.id', 'password' => 'salah'],     // admin, sandi salah
            ['email' => 'tidakada@gmail.com', 'password' => 'x'],        // email tidak terdaftar
        ];
        foreach ($cases as $data) {
            $this->login($data)->assertSessionHasErrors(['email' => LoginRequest::FAILED.' Demi keamanan, coba lagi dalam 1 menit.']);
        }
    }

    public function test_lockout_one_minute_extends_while_locked_and_survives_refresh(): void
    {
        $this->freezeSecond(); // hitungan detik pasti, tidak bergantung kecepatan test
        $u = User::factory()->create(['email' => 'budi@gmail.com']);

        // gagal 1x → kunci 1 menit
        $this->login(['email' => $u->email, 'password' => 'salah'])->assertSessionHasErrors(['lockout' => '60']);

        // halaman login dibuka ulang (refresh) → sisa kunci tetap dikirim server
        $this->travel(20)->seconds();
        $this->get('/login')->assertInertia(fn ($p) => $p->where('lockoutSeconds', 40));

        // tetap mencoba saat terkunci (sandi benar pun) → ditolak & sisa kunci +1 menit
        $this->login(['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors(['lockout' => '100']);
        $this->assertGuest();

        // setelah kunci habis boleh masuk; hitungan & sesi kunci direset
        $this->travel(101)->seconds();
        $this->login(['email' => $u->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertNull(session('login_lock_email'));
        Auth::logout();

        $this->login(['email' => $u->email, 'password' => 'salah'])->assertSessionHasErrors(['lockout' => '60']);
    }
}
