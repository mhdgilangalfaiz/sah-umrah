<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\FlightOrder;
use App\Models\Payment;
use App\Models\VisaApplication;
use App\Services\BookingService;
use App\Services\FileStorage;
use App\Support\AdminNotifier;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrderController extends Controller
{
    /** Data form pembayaran untuk komponen <PayBox> */
    public static function payBox($payable, string $type): array
    {
        $pending = $payable->pendingPayment();
        // kwitansi tunai yang menunggu verifikasi mengurangi nominal yang masih bisa dibayar online
        $pendingCash = (int) $payable->payments()->where('status', 'menunggu_verifikasi')->sum('amount');
        $room = max(0, $payable->outstandingAmount() - $pendingCash);

        return [
            'type' => $type,
            'code' => $payable->code,
            'can_pay' => $payable->canBePaid() && $room > 0,
            'outstanding' => $room,
            'pending_cash' => $pendingCash,
            'minimum' => $payable->canBePaid() && $room > 0 ? min($payable->minimumPayment(), $room) : 0,
            'custom_amount' => $payable->allowsCustomAmount(),
            'methods' => collect(config('payment.methods'))->map(fn ($m) => ['value' => $m, 'label' => Payment::METHODS[$m]])->values(),
            'missing_proofs' => $payable->payments()->where('status', 'dibayar')->where('method', 'tunai')->whereNull('proof_path')->get()
                ->map(fn ($p) => ['code' => $p->code, 'amount' => $p->amount, 'paid_at' => $p->paid_at?->format('d/m/Y H:i')])->values(),
            'pending' => $pending ? ['code' => $pending->code, 'amount' => $pending->amount, 'method_label' => $pending->method_label, 'expires_at' => $pending->expires_at->toIso8601String()] : null,
        ];
    }

    private static function documentsOf($model)
    {
        return $model->documents()->latest()->get()->map(fn ($d) => [
            'id' => $d->id, 'type' => $d->type, 'type_label' => $d->type_label, 'file_name' => $d->file_name, 'status' => $d->status,
            'rejection_note' => $d->rejection_note, 'review' => $d->review, 'size' => $d->size,
            'created_at' => $d->created_at->format('d/m/Y H:i'), 'url' => $d->signedUrl(),
        ]);
    }

    public function bookings(Request $request)
    {
        return Inertia::render('Customer/Bookings', [
            'bookings' => Booking::with('departure.package:id,name,slug,cover_image')->where('user_id', $request->user()->id)->latest()->paginate(10)
                ->through(fn (Booking $b) => $b->toArray() + [
                    // keterangan singkat di daftar: perubahan terakhir & pengajuan yang masih ditinjau
                    'last_change' => ($c = $b->changes()->first()) ? ['type' => $c->type, 'label' => \App\Models\BookingChange::TYPES[$c->type] ?? $c->type,
                        'text' => \Illuminate\Support\Str::before($c->description, '. Alasan:'), 'at' => $c->created_at->format('d/m/Y')] : null,
                    'closure' => $b->closureInfo(),
                    'overdue' => $b->isOverdue(),
                    'pending_request' => ($r = $b->refunds()->where('status', 'diajukan')->latest()->first()) ? \App\Models\Refund::TYPES[$r->type] ?? $r->type : null,
                ]),
        ]);
    }

    public function booking(Booking $booking)
    {
        $this->ensureOwner($booking);
        $booking->load('departure.package', 'installments', 'passengers', 'invoices', 'refunds');

        return Inertia::render('Customer/BookingShow', [
            'booking' => $booking,
            'closure' => $booking->closureInfo(),
            'outstanding' => $booking->outstandingAmount(),
            'overdue' => $booking->isOverdue(),
            'deposit' => $booking->requiredDeposit(),
            'payments' => $booking->payments()->get(),
            'payBox' => self::payBox($booking, 'booking'),
            'canCancel' => $booking->status === 'menunggu_pembayaran' && (int) $booking->paid_amount === 0,
            // pesanan yang sudah dibayar: pelanggan mengajukan pembatalan / pengurangan jamaah, diputuskan admin
            'canRequest' => (int) $booking->paid_amount > 0 && ! in_array($booking->status, ['dibatalkan', 'refund', 'selesai', 'kedaluwarsa'], true)
                && $booking->refunds->whereIn('status', ['diajukan'])->isEmpty(),
            'requests' => $booking->refunds->sortByDesc('id')->values()->map(fn ($r) => [
                'code' => $r->code, 'type_label' => \App\Models\Refund::TYPES[$r->type] ?? $r->type, 'status' => $r->status,
                'requested_amount' => $r->requested_amount, 'approved_amount' => $r->approved_amount, 'admin_note' => $r->admin_note,
                'created_at' => $r->created_at->format('d/m/Y H:i'),
            ]),
            'changes' => $booking->changes()->get(['id', 'type', 'description', 'old_total', 'new_total', 'refund_amount', 'created_at'])
                ->map(fn ($c) => $c->only('id', 'description', 'old_total', 'new_total', 'refund_amount') + ['type_label' => \App\Models\BookingChange::TYPES[$c->type] ?? $c->type, 'at' => $c->created_at->format('d/m/Y H:i')]),
            'categories' => \App\Models\BookingPassenger::CATEGORIES,
            // pembayaran tunai di kantor (kwitansi diunggah, menunggu verifikasi / ditolak)
            'canPayCash' => $booking->canBePaid(),
            'cashPayments' => $booking->payments()->where('method', 'tunai')->whereIn('status', ['menunggu_verifikasi', 'ditolak'])->get()
                ->map(fn ($p) => ['code' => $p->code, 'amount' => (int) $p->amount, 'status' => $p->status, 'review_note' => $p->review_note,
                    'paid_at' => $p->paid_at?->format('d/m/Y'), 'proof_url' => $p->proof_url]),
            'settlementDays' => (int) config('payment.settlement_days_before_departure', 30),
        ]);
    }

    /** Pembayaran tunai di kantor: unggah kwitansi resmi kantor → menunggu verifikasi admin */
    public function payCash(Request $request, Booking $booking, \App\Services\Payment\CashPaymentService $cash)
    {
        $this->ensureOwner($booking);
        abort_unless($booking->canBePaid(), 422, 'Pesanan ini tidak dapat dibayar.');
        $data = $request->validate([
            'amount' => 'required|integer|min:10000',
            'paid_date' => 'required|date|before_or_equal:today|after_or_equal:'.$booking->created_at->toDateString(),
            'receipt' => 'required|file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'note' => 'nullable|string|max:500',
        ], [], ['amount' => 'nominal', 'paid_date' => 'tanggal bayar', 'receipt' => 'kwitansi', 'note' => 'catatan']);

        $cash->submit($booking, $request->user(), (int) $data['amount'], \Carbon\Carbon::parse($data['paid_date'])->setTimeFrom(now()), $request->file('receipt'), $data['note'] ?? null);

        return back()->with('success', 'Kwitansi terkirim. Pembayaran akan tercatat di invoice setelah diverifikasi admin.');
    }

    public function cancelBooking(Request $request, Booking $booking, BookingService $service)
    {
        $this->ensureOwner($booking);
        abort_unless($booking->status === 'menunggu_pembayaran' && (int) $booking->paid_amount === 0, 422,
            'Pesanan yang sudah dibayar dibatalkan melalui pengajuan refund.');
        $service->cancel($booking, 'Dibatalkan oleh pelanggan', $request->user());

        return redirect()->route('customer.bookings.index')->with('success', 'Pesanan dibatalkan dan kursi telah dilepas.');
    }

    /** Batalkan pengajuan tiket / invoice tiket yang belum dibayar sama sekali (yang sudah dibayar → pengajuan refund) */
    public function cancelFlightOrder(Request $request, FlightOrder $flightOrder)
    {
        $this->ensureOwner($flightOrder);
        // dicek ulang di dalam kunci: admin bisa saja menetapkan harga / pembayaran masuk bersamaan
        $ok = \Illuminate\Support\Facades\DB::transaction(function () use ($flightOrder) {
            $order = FlightOrder::lockForUpdate()->findOrFail($flightOrder->id);

            return $order->cancellableByCustomer() && $order->cancelOrder('dibatalkan');
        });
        abort_unless($ok, 422, 'Pesanan tiket yang sudah dibayar dibatalkan melalui pengajuan refund.');
        Audit::log('pesanan.tiket_batal_pelanggan', "Pelanggan membatalkan tiket {$flightOrder->code}", $flightOrder);
        AdminNotifier::notify('pesanan', 'Pengajuan tiket dibatalkan pelanggan '.$flightOrder->code,
            $flightOrder->airlineName().' '.$flightOrder->routeLabel().', '.$flightOrder->pax_count.' penumpang.', route('admin.flight-orders.show', $flightOrder));

        return redirect()->route('customer.flight-orders.index')->with('success', 'Pesanan tiket '.$flightOrder->code.' dibatalkan.');
    }

    public function flightOrders(Request $request)
    {
        return Inertia::render('Customer/FlightOrders', [
            'orders' => FlightOrder::with('flight')->where('user_id', $request->user()->id)->latest()->paginate(10)
                ->through(fn (FlightOrder $o) => $o->toArray() + ['closure' => $o->closureInfo(), 'overdue' => $o->isOverdue(), 'trip' => $o->tripSummary()]),
        ]);
    }

    public function flightOrder(FlightOrder $flightOrder)
    {
        $this->ensureOwner($flightOrder);
        $flightOrder->load('flight', 'passengers', 'invoices');

        $active = $flightOrder->activeInvoice();

        return Inertia::render('Customer/FlightOrderShow', [
            'order' => $flightOrder,
            // pesanan batal / refund / kedaluwarsa → halaman berhenti dengan keterangan akhir
            'closure' => $flightOrder->closureInfo(),
            'trip' => $flightOrder->tripSummary(),
            'request' => $flightOrder->isRequest() ? [
                'hold_hours' => (int) config('payment.flight_hold_hours', 24),
                'dp_percent' => (int) config('payment.flight_min_dp_percent', 30),
                'settlement_days' => (int) config('payment.flight_settlement_days', 30),
            ] : null,
            // Detail penerbangan & catatan revisi terbaru (bila admin merevisi invoice)
            'flightDetails' => $active?->details['flight'] ?? null,
            'revisionNote' => $active && $active->revision > 0 ? ['number' => $active->number, 'notes' => $active->notes, 'at' => $active->issued_at->format('d/m/Y H:i')] : null,
            'payments' => $flightOrder->payments()->get(),
            'documents' => self::documentsOf($flightOrder),
            'payBox' => self::payBox($flightOrder, 'flight'),
            'billTo' => $flightOrder->billTo(),
            'deposit' => (int) $flightOrder->paid_amount === 0 ? $flightOrder->minimumPayment() : 0,
            'overdue' => $flightOrder->isOverdue(),
            'manifest' => [
                'can_upload' => $flightOrder->canUploadManifest(),
                'uploaded_at' => $flightOrder->manifest_uploaded_at?->format('d/m/Y H:i'),
                'accepted_at' => $flightOrder->manifest_accepted_at?->format('d/m/Y H:i'),
                'revision_note' => $flightOrder->manifest_revision_note,
                'warnings' => $flightOrder->manifest_warnings ?? [],
                'count' => $flightOrder->passengers->count(),
            ],
        ]);
    }

    /** Template Excel manifest (berisi baris sebanyak seat yang dibeli) */
    public function manifestTemplate(FlightOrder $flightOrder, \App\Services\Flights\FlightManifest $manifest)
    {
        $this->ensureOwner($flightOrder);

        return response()->download($manifest->template($flightOrder), 'Manifest-'.$flightOrder->code.'.xlsx')->deleteFileAfterSend();
    }

    /** Unggah manifest penumpang (Excel) — hanya setelah tagihan lunas & sebelum e-ticket terbit */
    public function uploadManifest(Request $request, FlightOrder $flightOrder, \App\Services\Flights\FlightManifest $manifest)
    {
        $this->ensureOwner($flightOrder);
        if (! $flightOrder->canUploadManifest()) {
            return back()->with('error', match (true) {
                $flightOrder->status === 'tiket_terbit' => 'E-ticket sudah terbit. Hubungi admin bila ada perubahan data penumpang.',
                (bool) $flightOrder->manifest_accepted_at => 'Manifest sudah diterima admin. Hubungi admin bila ada perubahan data penumpang.',
                default => 'Manifest dapat diunggah setelah tagihan lunas.',
            });
        }
        $request->validate(['file' => 'required|file|max:10240|mimes:xlsx,xls,csv'], [], ['file' => 'file manifest']);

        $result = $manifest->store($flightOrder, $request->file('file'), $request->user());

        return back()->with('success', "Manifest diterima: {$result['count']} penumpang."
            .($result['warnings'] ? ' Mohon cek catatan di bawah.' : ' Tim kami akan memproses penerbitan tiket.'));
    }

    public function visas(Request $request)
    {
        return Inertia::render('Customer/Visas', [
            'applications' => VisaApplication::with('service:id,name')->where('user_id', $request->user()->id)->latest()->paginate(10)
                ->through(fn (VisaApplication $v) => $v->toArray() + ['closure' => $v->closureInfo()]),
            'statuses' => VisaApplication::STATUSES,
        ]);
    }

    /** Batas ukuran berkas visa (ZIP/RAR) */
    public const BERKAS_MAX = 50 * 1024 * 1024;

    /** Ukuran potongan unggahan: 1 MB, atau lebih kecil bila batas PHP server lebih kecil */
    public static function berkasChunkSize(): int
    {
        return max(64 * 1024, min(1024 * 1024, self::maxUploadBytes(1024 * 1024)));
    }

    public function visa(VisaApplication $visaApplication)
    {
        $this->ensureOwner($visaApplication);
        $v = $visaApplication->load('service', 'passengers', 'invoices', 'statusLogs.changer:id,name,role');

        return Inertia::render('Customer/VisaShow', [
            'application' => $v,
            'closure' => $v->closureInfo(),
            'statuses' => VisaApplication::STATUSES,
            'payments' => $v->payments()->get(),
            'documents' => self::documentsOf($v),
            'payBox' => self::payBox($v, 'visa'),
            // ditolak → pelanggan boleh mengajukan ulang dengan berkas baru (admin memeriksa lagi)
            'canUpload' => in_array($v->status, ['menunggu_dokumen', 'ditolak'], true),
            // berkas dikirim per potongan kecil → tidak terhalang batas upload PHP/Nginx server (error 413 / "failed to upload")
            'maxUpload' => self::BERKAS_MAX,
            'chunkSize' => self::berkasChunkSize(),
        ]);
    }

    /** Batas unggah efektif: nilai terkecil antara aturan aplikasi dan konfigurasi PHP server */
    public static function maxUploadBytes(int $appLimit): int
    {
        $toBytes = function (string $v): int {
            $v = trim($v);
            if ($v === '' || $v === '0' || $v === '-1') return PHP_INT_MAX;
            $n = (int) $v;

            return match (strtolower(substr($v, -1))) { 'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n };
        };
        // sisakan sedikit ruang untuk data form lain di dalam post_max_size
        return max(0, min($appLimit, $toBytes((string) ini_get('upload_max_filesize')), $toBytes((string) ini_get('post_max_size')) - 64 * 1024));
    }

    private function ensureCanUploadBerkas(VisaApplication $visaApplication): void
    {
        $this->ensureOwner($visaApplication);
        abort_unless(in_array($visaApplication->status, ['menunggu_dokumen', 'ditolak'], true), 422, 'Berkas hanya dapat diunggah setelah invoice lunas.');
    }

    /** Unggah berkas visa (ZIP/RAR) sekaligus dalam satu kiriman (dipakai bila file kecil / klien lama) */
    public function uploadVisaFiles(Request $request, VisaApplication $visaApplication)
    {
        $this->ensureCanUploadBerkas($visaApplication);
        $request->validate(['file' => self::berkasRules()], self::berkasMessages());

        return back()->with('success', $this->saveVisaBerkas($request->file('file'), $request, $visaApplication));
    }

    /**
     * Unggah berkas visa per potongan (1 MB): potongan disimpan sementara di penyimpanan privat, lalu disatukan
     * setelah potongan terakhir masuk, diperiksa (ukuran, format asli ZIP/RAR, ZIP tidak rusak), baru disimpan terenkripsi.
     * Isi arsip TIDAK pernah diekstrak di server.
     */
    public function uploadVisaChunk(Request $request, VisaApplication $visaApplication)
    {
        $this->ensureCanUploadBerkas($visaApplication);
        $chunkSize = self::berkasChunkSize();
        $data = $request->validate([
            'upload_id' => 'required|uuid',
            'index' => 'required|integer|min:0',
            'total' => 'required|integer|min:1|max:'.(int) ceil(self::BERKAS_MAX / $chunkSize),
            'name' => ['required', 'string', 'max:200', 'regex:/\.(zip|rar)$/i'],
            'size' => 'required|integer|min:1|max:'.self::BERKAS_MAX,
            'chunk' => 'required|file|max:'.((int) ceil($chunkSize / 1024) + 1),
        ], self::berkasMessages() + [
            'name.regex' => 'Berkas harus berformat .zip atau .rar',
            'size.max' => 'Ukuran berkas maksimal 50 MB.',
            'total.max' => 'Ukuran berkas maksimal 50 MB.',
            'chunk.uploaded' => 'Koneksi terputus saat mengunggah. Silakan coba lagi.',
        ]);
        abort_unless($data['index'] < $data['total'], 422, 'Potongan berkas tidak valid.');

        $disk = Storage::disk('local');
        $userDir = 'berkas-potongan/'.$request->user()->id;
        $dir = $userDir.'/'.Str::lower($data['upload_id']);
        if ((int) $data['index'] === 0) {
            // unggahan lama yang terputus / ditinggalkan dibersihkan
            foreach ($disk->directories($userDir) as $old) {
                if ($old !== $dir) $disk->deleteDirectory($old);
            }
        }
        $request->file('chunk')->storeAs($dir, sprintf('%05d', $data['index']), 'local');

        if (count($disk->files($dir)) < $data['total']) {
            return response()->json(['done' => false]);
        }

        // semua potongan lengkap → satukan berurutan ke file sementara
        $tmp = tempnam(sys_get_temp_dir(), 'berkas');
        $out = fopen($tmp, 'wb');
        try {
            for ($i = 0; $i < $data['total']; $i++) {
                $part = $disk->path($dir.'/'.sprintf('%05d', $i));
                abort_unless(is_file($part), 422, 'Sebagian berkas hilang saat diunggah. Silakan unggah ulang.');
                $in = fopen($part, 'rb');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
        } finally {
            fclose($out);
            $disk->deleteDirectory($dir);
        }
        if (filesize($tmp) !== (int) $data['size']) {
            @unlink($tmp);
            throw ValidationException::withMessages(['file' => 'Berkas tidak terunggah utuh. Silakan unggah ulang.']);
        }

        $file = new UploadedFile($tmp, $data['name'], null, null, true);
        try {
            Validator::make(['file' => $file], ['file' => self::berkasRules()], self::berkasMessages())->validate();
            $message = $this->saveVisaBerkas($file, $request, $visaApplication);
        } finally {
            @unlink($tmp);
        }
        session()->flash('success', $message);

        return response()->json(['done' => true, 'message' => $message]);
    }

    private static function berkasRules(): array
    {
        return ['required', 'file', 'max:'.(self::BERKAS_MAX / 1024), 'mimes:zip,rar',
            'mimetypes:application/zip,application/x-zip-compressed,application/x-rar-compressed,application/vnd.rar,application/x-rar,application/octet-stream'];
    }

    private static function berkasMessages(): array
    {
        return ['file.mimes' => 'Berkas harus berformat .zip atau .rar', 'file.mimetypes' => 'Berkas harus berformat .zip atau .rar',
            'file.max' => 'Ukuran berkas maksimal 50 MB.', 'file.uploaded' => 'Berkas gagal terunggah. Silakan coba lagi.'];
    }

    /** Pastikan isi file benar-benar ZIP/RAR (bukan file lain yang diganti namanya) dan ZIP tidak rusak */
    private static function assertRealArchive(UploadedFile $file): void
    {
        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 8);
        $isZip = str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06");
        $isRar = str_starts_with($head, "Rar!\x1a\x07");
        if (! $isZip && ! $isRar) {
            throw ValidationException::withMessages(['file' => 'Berkas bukan file .zip/.rar yang asli. Kompres ulang dokumen Anda menjadi .zip lalu unggah kembali.']);
        }
        if ($isZip) {
            $zip = new \ZipArchive;
            $ok = $zip->open($file->getRealPath(), \ZipArchive::CHECKCONS) === true && $zip->numFiles > 0;
            if ($ok) $zip->close();
            if (! $ok) {
                throw ValidationException::withMessages(['file' => 'File ZIP rusak atau kosong. Kompres ulang dokumen Anda menjadi .zip lalu unggah kembali.']);
            }
        }
    }

    /** Simpan berkas (terenkripsi) + catat status, audit & notifikasi admin. Mengembalikan pesan sukses. */
    private function saveVisaBerkas(UploadedFile $file, Request $request, VisaApplication $visaApplication): string
    {
        self::assertRealArchive($file);
        // enkripsi berkas besar (s.d. 50 MB) butuh memori ±3x ukuran berkas
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memory !== -1 && $memory < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
        $resubmit = $visaApplication->status === 'ditolak';

        $doc = FileStorage::storeDocument($file, $request->user(), 'berkas_visa', [
            'documentable_type' => $visaApplication->getMorphClass(), 'documentable_id' => $visaApplication->id,
        ]);
        if ($resubmit) {
            // Pengajuan ulang: status kembali ke Menunggu Dokumen, admin memeriksa berkas baru per dokumen
            $visaApplication->rejection_reason = null;
            $visaApplication->transitionTo('menunggu_dokumen', 'Pengajuan ulang — berkas baru '.$doc->file_name.' diunggah, menunggu verifikasi admin.', $request->user()->id);
        } else {
            $visaApplication->statusLogs()->create([
                'from_status' => 'menunggu_dokumen', 'to_status' => 'menunggu_dokumen',
                'note' => 'Berkas '.$doc->file_name.' diunggah, menunggu verifikasi admin.', 'changed_by' => $request->user()->id,
            ]);
        }
        Audit::log('visa.berkas_unggah', ($resubmit ? 'Pengajuan ulang' : 'Unggah berkas')." visa {$doc->file_name} untuk {$visaApplication->code}", $visaApplication);
        AdminNotifier::notify('dokumen', ($resubmit ? 'Pengajuan ulang visa — ' : 'Berkas visa masuk — ').$visaApplication->code,
            'Mohon verifikasi berkas '.$doc->file_name, route('admin.visa.show', $visaApplication));

        return $resubmit ? 'Pengajuan ulang terkirim. Admin akan memeriksa berkas baru Anda.' : 'Berkas berhasil diunggah. Admin akan segera memverifikasi.';
    }
}
