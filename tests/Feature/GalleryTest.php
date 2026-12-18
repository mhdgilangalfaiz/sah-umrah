<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Galeri foto & video: penamaan file mengikuti judul, validasi jenis file, rename & hapus file. */
class GalleryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->admin()->create();
    }

    public function test_single_photo_is_named_date_and_title_without_number(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Kota Malam',
            'photos' => [UploadedFile::fake()->image('IMG_9999.jpg')],
        ])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists('galeri/foto/20-11-26-kota-malam.jpg');

        // Judul sama di hari yang sama → diberi nomor, file pertama tidak tertimpa
        $this->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Kota Malam',
            'photos' => [UploadedFile::fake()->image('lain.jpg')],
        ]);
        Storage::disk('public')->assertExists(['galeri/foto/20-11-26-kota-malam.jpg', 'galeri/foto/20-11-26-kota-malam-2.jpg']);

        // Hari lain → tanpa nomor lagi
        $this->travelTo('2026-11-21 08:00');
        $this->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Kota Malam',
            'photos' => [UploadedFile::fake()->image('besok.jpg')],
        ]);
        Storage::disk('public')->assertExists('galeri/foto/21-11-26-kota-malam.jpg');
    }

    public function test_multiple_photos_are_numbered_and_numbering_continues(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Mekah',
            'photos' => [UploadedFile::fake()->image('IMG_001.jpg'), UploadedFile::fake()->image('IMG_002.png')],
        ])->assertSessionHasNoErrors();

        Storage::disk('public')->assertExists(['galeri/foto/20-11-26-mekah-1.jpg', 'galeri/foto/20-11-26-mekah-2.png']);
        $album = Gallery::where('type', 'foto')->where('title', 'Mekah')->sole(); // satu album, bukan item terpisah
        $this->assertSame(['galeri/foto/20-11-26-mekah-1.jpg', 'galeri/foto/20-11-26-mekah-2.png'], $album->photos);
        $this->assertSame('galeri/foto/20-11-26-mekah-1.jpg', $album->image);

        $this->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Mekah',
            'photos' => [UploadedFile::fake()->image('x.jpg')],
        ])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists('galeri/foto/20-11-26-mekah-3.jpg');
    }

    public function test_video_is_stored_in_video_folder(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->post(route('admin.galeri.store'), [
            'type' => 'video', 'title' => 'Manasik Akbar',
            'video' => UploadedFile::fake()->create('rekaman.mp4', 500, 'video/mp4'),
        ])->assertSessionHasNoErrors();

        Storage::disk('public')->assertExists('galeri/video/20-11-26-manasik-akbar.mp4');
        $this->assertSame('video', Gallery::first()->type);
    }

    public function test_type_restricts_file_kind(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Salah',
            'photos' => [UploadedFile::fake()->create('film.mp4', 100, 'video/mp4')],
        ])->assertSessionHasErrors('photos.0');

        $this->post(route('admin.galeri.store'), [
            'type' => 'video', 'title' => 'Salah',
            'video' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertSessionHasErrors('video');

        $this->assertSame(0, Gallery::count());
    }

    public function test_title_change_renames_file_keeping_upload_date_and_delete_removes_it(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Mekah',
            'photos' => [UploadedFile::fake()->image('a.jpg')],
        ]);
        $item = Gallery::first();

        $this->travelTo('2026-11-25 10:00'); // diubah beberapa hari kemudian → tanggal masuk tetap 20-11-26
        $this->post(route('admin.galeri.update', $item), ['title' => 'Masjidil Haram', 'keep' => $item->photos])->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame('galeri/foto/20-11-26-masjidil-haram.jpg', $item->image);
        Storage::disk('public')->assertMissing('galeri/foto/20-11-26-mekah.jpg');

        $this->delete(route('admin.galeri.destroy', $item));
        Storage::disk('public')->assertMissing('galeri/foto/20-11-26-masjidil-haram.jpg');
        $this->assertSame(0, Gallery::count());
    }

    public function test_admin_page_and_home_receive_gallery_types(): void
    {
        // beranda hanya menampilkan foto yang filenya ada di disk
        foreach (['galeri/foto/mekah-1.jpg', 'galeri/foto/mekah-2.jpg'] as $p) { \Illuminate\Support\Facades\Storage::disk('public')->put($p, 'x'); }
        Gallery::create(['title' => 'Mekah', 'subtitle' => 'Thawaf', 'type' => 'foto', 'image' => 'galeri/foto/mekah-1.jpg', 'photos' => ['galeri/foto/mekah-1.jpg', 'galeri/foto/mekah-2.jpg']]);
        Gallery::create(['title' => 'Manasik', 'type' => 'video', 'image' => 'galeri/video/manasik-1.mp4']);

        $this->actingAs($this->admin)->get(route('admin.galeri.index', ['jenis' => 'video']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Gallery')->where('filter', 'video')->has('items.data', 1)->has('limits.file'));

        $this->get('/')->assertOk()
            // Landing hanya menampilkan foto
            ->assertInertia(fn ($p) => $p->component('landing')->has('galleries', 1)->where('galleries.0.title', 'Mekah')->where('galleries.0.subtitle', 'Thawaf')->has('galleries.0.photos', 2));
    }

    public function test_album_edit_removes_and_adds_photos(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $this->actingAs($this->admin)->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Mekah', 'subtitle' => 'Awal',
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertSessionHasNoErrors();
        $album = Gallery::sole();

        // buang foto pertama, tambah satu foto baru
        $this->post(route('admin.galeri.update', $album), [
            'title' => 'Mekah', 'subtitle' => 'Baru', 'keep' => ['galeri/foto/20-11-26-mekah-2.jpg'],
            'photos' => [UploadedFile::fake()->image('c.jpg')],
        ])->assertSessionHasNoErrors();
        $album->refresh();
        $this->assertSame('Baru', $album->subtitle);
        $this->assertSame(['galeri/foto/20-11-26-mekah-2.jpg', 'galeri/foto/20-11-26-mekah-3.jpg'], $album->photos);
        Storage::disk('public')->assertMissing('galeri/foto/20-11-26-mekah-1.jpg');

        // album tidak boleh kosong
        $this->post(route('admin.galeri.update', $album), ['title' => 'Mekah', 'keep' => []])->assertSessionHasErrors('photos');

        $this->delete(route('admin.galeri.destroy', $album));
        Storage::disk('public')->assertMissing(['galeri/foto/20-11-26-mekah-2.jpg', 'galeri/foto/20-11-26-mekah-3.jpg']);
    }

    public function test_details_are_saved_and_videos_shown_on_home(): void
    {
        $this->actingAs($this->admin)->post(route('admin.galeri.store'), [
            'type' => 'foto', 'title' => 'Kegiatan Umroh 2025', 'subtitle' => 'Umroh Berkah', 'event_date' => '2025-01-15',
            'location' => 'Masjidil Haram, Makkah', 'description' => 'Dokumentasi ibadah.', 'photos' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.galeri.store'), [
            'type' => 'video', 'title' => 'Manasik', 'location' => 'Medan', 'video' => UploadedFile::fake()->create('m.mp4', 500, 'video/mp4'),
        ])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn ($p) => $p
            ->where('galleries.0.date', '15 Januari 2025')->where('galleries.0.location', 'Masjidil Haram, Makkah')
            ->where('galleries.0.description', 'Dokumentasi ibadah.')
            ->has('galleryVideos', 1)->where('galleryVideos.0.type', 'video')->where('galleryVideos.0.location', 'Medan')
            ->where('galleryVideos.0.video_url', fn ($u) => str_contains($u, 'galeri/video/')));

        // ubah detail
        $album = Gallery::where('type', 'foto')->first();
        $this->post(route('admin.galeri.update', $album), ['title' => 'Kegiatan Umroh 2025', 'keep' => $album->photos, 'event_date' => '', 'location' => 'Madinah'])
            ->assertSessionHasNoErrors();
        $this->assertNull($album->fresh()->event_date);
        $this->assertSame('Madinah', $album->fresh()->location);
    }

    public function test_super_admin_cannot_manage_gallery(): void
    {
        $this->actingAs(User::factory()->admin('super_admin', true)->create())
            ->get(route('admin.galeri.index'))->assertForbidden();
    }
}
