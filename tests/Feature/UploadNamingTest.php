<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Masukan 19/12/2026: nama file unggahan harus bermakna (bukan "1320101.jpg"),
 * dan foto galeri yang filenya tidak ada di server tidak tampil sebagai kotak kosong.
 */
class UploadNamingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'profile_completed_at' => now()]);
    }

    public function test_logo_maskapai_testimoni_dan_blog_bernama_jenis_dan_judul(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.crud.store', 'maskapai'), ['name' => 'Garuda Indonesia', 'logo' => UploadedFile::fake()->image('ga1231.png')])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.crud.store', 'testimoni'), ['name' => 'Budi Santoso', 'content' => 'Mantap', 'rating' => 5, 'photo' => UploadedFile::fake()->image('1320101.jpg')])->assertSessionHasNoErrors();

        $files = Storage::disk('public')->files('media');
        $this->assertCount(2, $files);
        $today = now()->format('d-m-y');
        $this->assertMatchesRegularExpression("#^media/$today-logo-maskapai-garuda-indonesia-[a-z0-9]{4}\.(png|jpg|webp)$#", collect($files)->first(fn ($f) => str_contains($f, 'logo')));
        $this->assertMatchesRegularExpression("#^media/$today-foto-testimoni-budi-santoso-[a-z0-9]{4}\.(jpg|webp|png)$#", collect($files)->first(fn ($f) => str_contains($f, 'testimoni')));
    }

    public function test_foto_profil_bernama_pemilik(): void
    {
        Storage::fake('public');
        $u = User::factory()->create(['name' => 'Siti Aminah']);

        $this->actingAs($u)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('IMG_20261219_0001.jpg', 400, 400)])->assertSessionHasNoErrors();

        $this->assertMatchesRegularExpression('#^avatars/foto-profil-siti-aminah-\d{2}-\d{2}-\d{2}-[a-z0-9]{4}\.webp$#', $u->fresh()->avatar);
    }

    public function test_foto_galeri_yang_filenya_hilang_tidak_tampil_di_beranda(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('galeri/foto/19-12-26-umrah-1.jpg', 'x');
        $album = new Gallery(['title' => 'Umrah', 'type' => 'foto']);
        $album->setPhotoPaths(['galeri/foto/19-12-26-umrah-hilang.jpg', 'galeri/foto/19-12-26-umrah-1.jpg']);
        $album->save();
        $lost = new Gallery(['title' => 'Anomali', 'type' => 'foto']);
        $lost->setPhotoPaths(['galeri/foto/21-11-26-anomali-1.jpg']);
        $lost->save();

        $this->get(route('home'))->assertInertia(fn (Assert $p) => $p
            ->has('galleries', 1)
            ->where('galleries.0.title', 'Umrah')
            ->where('galleries.0.photos', [asset('storage/galeri/foto/19-12-26-umrah-1.jpg')])
            ->where('galleries.0.image_url', asset('storage/galeri/foto/19-12-26-umrah-1.jpg')));

        $this->actingAs($this->admin())->get(route('admin.galeri.index'))->assertInertia(fn (Assert $p) => $p
            ->where('items.data.0.photo_items.0.missing', true)
            ->where('items.data.1.photo_items.0.missing', true)
            ->where('items.data.1.photo_items.1.missing', false));
    }
}
