<?php

namespace Tests\Feature;

use App\Http\Controllers\Customer\OrderController;
use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaService;
use App\Support\BerkasArchive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Unggah berkas visa per potongan (1 MB): file besar tetap masuk walau batas upload PHP server kecil,
 * hanya ZIP/RAR asli yang diterima, ZIP rusak / tidak utuh ditolak dengan pesan jelas.
 */
class VisaChunkUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private VisaApplication $visa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create();
        $service = VisaService::create(['name' => 'Visa Umrah', 'price' => 2_000_000, 'processing_days' => 7, 'is_active' => true]);
        $this->visa = VisaApplication::create(['code' => 'SAH-V-CHUNK', 'user_id' => $this->customer->id, 'visa_service_id' => $service->id, 'pax_count' => 1,
            'status' => 'menunggu_dokumen', 'unit_price' => 2_000_000, 'total_amount' => 2_000_000, 'paid_amount' => 2_000_000]);
    }

    /** ZIP asli ±2,5 MB (isi acak, tidak bisa dikompres) → lebih dari 2 potongan */
    private function zipBytes(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('budi/paspor.jpg', random_bytes(2_500_000));
        $zip->addFromString('budi/ktp.pdf', '%PDF-1.4 ktp');
        $zip->close();
        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /** Kirim $bytes per potongan seperti browser; kembalikan respons potongan terakhir */
    private function sendInChunks(string $bytes, string $name = 'berkas.zip', ?int $declaredSize = null, ?User $as = null): TestResponse
    {
        $size = OrderController::berkasChunkSize();
        $parts = str_split($bytes, $size);
        $id = (string) Str::uuid();
        $response = null;
        foreach ($parts as $i => $part) {
            $tmp = tempnam(sys_get_temp_dir(), 'part');
            file_put_contents($tmp, $part);
            $response = $this->actingAs($as ?? $this->customer)->postJson(route('customer.visa.upload.chunk', $this->visa), [
                'upload_id' => $id, 'index' => $i, 'total' => count($parts), 'name' => $name, 'size' => $declaredSize ?? strlen($bytes),
                'chunk' => new UploadedFile($tmp, $name, 'application/octet-stream', null, true),
            ]);
            if ($i < count($parts) - 1) {
                if ($response->status() !== 200) return $response;
                $response->assertJson(['done' => false]);
            }
        }

        return $response;
    }

    public function test_large_zip_uploaded_in_chunks_is_reassembled_intact_and_readable(): void
    {
        $bytes = $this->zipBytes();
        $this->assertGreaterThan(2, (int) ceil(strlen($bytes) / OrderController::berkasChunkSize()));

        $this->sendInChunks($bytes)->assertOk()->assertJson(['done' => true]);

        $doc = $this->visa->documents()->where('type', 'berkas_visa')->first();
        $this->assertNotNull($doc);
        $this->assertSame(strlen($bytes), (int) $doc->size);
        $names = array_column(BerkasArchive::entries($doc) ?? [], 'name');
        $this->assertContains('budi/paspor.jpg', $names);
        $this->assertContains('budi/ktp.pdf', $names);
        // potongan sementara sudah dibersihkan
        $this->assertSame([], Storage::disk('local')->allFiles('berkas-potongan/'.$this->customer->id));
    }

    public function test_renamed_non_archive_is_rejected(): void
    {
        $this->sendInChunks(str_repeat('bukan zip ', 5000))->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, $this->visa->documents()->count());
    }

    public function test_corrupted_zip_is_rejected_with_clear_message(): void
    {
        $bytes = $this->zipBytes();
        $broken = substr($bytes, 0, (int) (strlen($bytes) * 0.6)); // terpotong: central directory hilang
        $response = $this->sendInChunks($broken)->assertStatus(422);
        $this->assertStringContainsString('rusak', json_encode($response->json('errors')));
        $this->assertSame(0, $this->visa->documents()->count());
    }

    public function test_incomplete_upload_and_wrong_extension_are_rejected(): void
    {
        $bytes = $this->zipBytes();
        // ukuran yang diumumkan tidak cocok dengan data yang masuk
        $this->sendInChunks($bytes, 'berkas.zip', strlen($bytes) + 10)->assertStatus(422)->assertJsonValidationErrors('file');
        // bukan .zip / .rar
        $this->sendInChunks($bytes, 'berkas.exe')->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertSame(0, $this->visa->documents()->count());
    }

    public function test_other_customer_cannot_upload_and_closed_application_is_refused(): void
    {
        // milik orang lain → 404 (keberadaan pesanan tidak dibocorkan)
        $this->sendInChunks($this->zipBytes(), as: User::factory()->create())->assertNotFound();

        $this->visa->update(['status' => 'diproses']);
        $this->sendInChunks($this->zipBytes())->assertStatus(422);
        $this->assertSame(0, $this->visa->documents()->count());
    }
}
