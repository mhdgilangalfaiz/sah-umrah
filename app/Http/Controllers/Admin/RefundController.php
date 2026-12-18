<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Refund;
use App\Notifications\SystemNotification;
use App\Services\BookingService;
use App\Services\FileStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Refund & pembatalan — persetujuan admin Finance */
class RefundController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Admin/Refunds', [
            'refunds' => Refund::with('user:id,name,customer_code,phone', 'refundable', 'reviewer:id,name')
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%$s%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$s%")->orWhere('customer_code', 'like', "%$s%"))))
                ->latest()->paginate(20)->withQueryString()
                ->through(fn ($r) => [
                    'id' => $r->id, 'code' => $r->code, 'user' => $r->user->name, 'customer_code' => $r->user->customer_code,
                    'order' => $r->refundable?->code, 'order_status' => $r->refundable?->status, 'paid' => $r->refundable?->paid_amount,
                    'requested_amount' => $r->requested_amount, 'approved_amount' => $r->approved_amount, 'reason' => $r->reason,
                    'bank_name' => $r->bank_name, 'account_number' => $r->account_number, 'account_holder' => $r->account_holder,
                    'status' => $r->status, 'admin_note' => $r->admin_note, 'reviewer' => $r->reviewer?->name,
                    'has_proof' => (bool) $r->proof_path, 'created_at' => $r->created_at->format('d/m/Y H:i'),
                    'is_booking' => $r->refundable instanceof Booking,
                    'type' => $r->type, 'type_label' => Refund::TYPES[$r->type] ?? $r->type,
                    'order_url' => $r->adminOrderUrl(),
                    'passengers' => $r->passenger_ids && $r->refundable instanceof Booking
                        ? $r->refundable->passengers()->whereIn('id', $r->passenger_ids)->get(['full_name', 'category', 'price'])->map(fn ($p) => $p->full_name.' ('.($p->category ?: 'dewasa').', Rp'.number_format((int) $p->price, 0, ',', '.').')')
                        : [],
                    'order_total' => $r->refundable?->total_amount,
                    // nominal yang akan dikembalikan bila disetujui (ditetapkan sistem, tidak bisa diubah admin)
                    'payout' => $r->status === 'diajukan' ? $r->payoutAmount() : null,
                    'order_closed' => ! $r->excess_payment && $r->status === 'diajukan' && Refund::availableFor($r->refundable) <= 0,
                ]),
            'filters' => $request->only('status', 'q'),
        ]);
    }

    public function proof(Refund $refund)
    {
        abort_unless($refund->proof_path, 404);
        Audit::log('refund.lihat_bukti', "Melihat bukti refund {$refund->code}", $refund);
        $ext = pathinfo($refund->proof_path, PATHINFO_EXTENSION);

        return response(FileStorage::readPrivate($refund->proof_path), 200, [
            'Content-Type' => match (strtolower($ext)) { 'pdf' => 'application/pdf', 'png' => 'image/png', default => 'image/jpeg' },
            'Content-Disposition' => 'inline; filename="'.basename($refund->proof_path).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function update(Request $request, Refund $refund, BookingService $bookings)
    {
        $data = $request->validate([
            'action' => 'required|in:setujui,tolak,selesai',
            'admin_note' => 'nullable|string|max:1000',
            'cancel_order' => 'boolean',
            'transfer_proof' => 'required_if:action,selesai|nullable|file|max:5120|mimes:jpg,jpeg,png,pdf',
        ], ['transfer_proof.required_if' => 'Unggah bukti transfer terlebih dahulu.'], ['transfer_proof' => 'bukti transfer']);

        // Satu keputusan per pengajuan: baris refund dikunci agar klik ganda / dua admin bersamaan tidak memproses dua kali
        return DB::transaction(function () use ($request, $refund, $bookings, $data) {
            $refund = Refund::lockForUpdate()->findOrFail($refund->id);

            return $this->decide($request, $refund, $bookings, $data);
        });
    }

    private function decide(Request $request, Refund $refund, BookingService $bookings, array $data)
    {
        $old = $refund->only('status', 'approved_amount');

        switch ($data['action']) {
            case 'setujui':
                abort_unless($refund->status === 'diajukan', 422, 'Pengajuan ini sudah diputuskan.');
                // baris pesanan ikut dikunci: dua pengajuan berbeda untuk pesanan yang sama tidak bisa menghitung "dana tersedia" bersamaan
                $order = $refund->refundable()->lockForUpdate()->first();
                // Pesanan yang sudah dibatalkan / dananya sudah dikembalikan tidak bisa di-refund lagi (kecuali dana kelebihan,
                // yang memang tidak pernah dihitung ke pesanan)
                if (! $refund->excess_payment && Refund::availableFor($order) <= 0) {
                    abort(422, 'Pesanan '.($order?->code ?? '').' sudah dibatalkan atau dananya sudah dikembalikan — tidak ada dana yang bisa dikembalikan lagi. Tolak pengajuan ini.');
                }
                if ($refund->type === 'pengurangan' && $order instanceof Booking && $order->passengers()->whereIn('id', $refund->passenger_ids ?? [])->doesntExist()) {
                    abort(422, 'Jamaah pada pengajuan ini sudah tidak ada di pesanan.');
                }
                // Nominal ditetapkan sistem (bukan diketik admin) agar tidak ada salah ketik yang mengurangi / menambah dana
                $amount = $refund->payoutAmount();
                if ($refund->type === 'pengurangan' && $order instanceof Booking) {
                    // jamaah yang diajukan dikurangi dari pesanan, total & cicilan dihitung ulang
                    $bookings->reducePassengers($order, $refund->passenger_ids ?? [], $amount, $refund->reason, $request->user(), $refund);
                }
                $refund->update(['status' => 'disetujui', 'approved_amount' => $amount, 'admin_note' => $data['admin_note'] ?? null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
                // dana kelebihan tidak pernah tercatat di pesanan → tidak mengubah pesanan sama sekali
                $cancel = ! $refund->excess_payment && ($refund->type === 'pembatalan' || ($refund->type === 'refund' && ($data['cancel_order'] ?? false)));
                if ($refund->type === 'refund' && ! $refund->excess_payment && ! $cancel && $amount > 0) {
                    // pengembalian dana saja: total dibayar berkurang (dana yang sama tidak bisa dikembalikan lagi)
                    $order instanceof Booking
                        ? $bookings->refundPayment($order, $amount, $request->user(), $refund)
                        : $this->deductPaid($order, $amount);
                }
                if ($cancel && $order instanceof Booking && ! in_array($order->status, ['dibatalkan', 'refund'], true)) {
                    // status pesanan ikut berubah: Refund bila ada dana dikembalikan, Dibatalkan bila tidak
                    $bookings->cancel($order, 'Pengajuan '.$refund->code.' disetujui', $request->user(), $amount > 0 ? 'refund' : 'dibatalkan');
                    $order->changes()->create(['type' => 'pembatalan', 'description' => 'Pesanan dibatalkan atas pengajuan pelanggan ('.$refund->code.'). Alasan: '.$refund->reason,
                        'old_total' => $order->total_amount, 'new_total' => 0, 'refund_amount' => $amount, 'refund_id' => $refund->id, 'changed_by' => $request->user()->id]);
                } elseif ($cancel && $order instanceof \App\Models\VisaApplication && $order->status !== 'dibatalkan') {
                    $order->transitionTo('dibatalkan', 'Dibatalkan atas pengajuan '.$refund->code, $request->user()->id);
                    $order->cancelPendingPayments('Pengajuan visa dibatalkan');
                } elseif ($cancel && $order instanceof \App\Models\FlightOrder && $order->acceptsPayment()) {
                    // seat dikembalikan ke stok, VA aktif dinonaktifkan, invoice belum lunas dibatalkan
                    $order->cancelOrder($amount > 0 ? 'refund' : 'dibatalkan');
                }
                $rp = 'Rp'.number_format($refund->approved_amount, 0, ',', '.');
                // bukti transfer langsung diunggah saat menyetujui (opsional) → refund langsung selesai
                if ($request->hasFile('transfer_proof') && $amount > 0) {
                    $path = FileStorage::storePrivate($request->file('transfer_proof'), 'refunds/'.$refund->user_id, 'bukti-transfer-refund');
                    $refund->update(['status' => 'selesai', 'transfer_proof_path' => $path]);
                    $msg = "Pengajuan {$refund->code} DISETUJUI".($cancel ? " dan pesanan {$order->code} resmi dibatalkan" : '').". Dana {$rp} sudah ditransfer ke rekening Anda — bukti transfer dapat dilihat di menu Refund.";
                    break;
                }
                $msg = $cancel
                    ? "Pengajuan {$refund->code} DISETUJUI. Pesanan {$order->code} resmi dibatalkan".($amount > 0 ? " dan dana {$rp} sedang diproses untuk ditransfer ke rekening Anda." : '.')
                    : "Pengajuan {$refund->code} DISETUJUI sebesar {$rp}. Dana akan ditransfer ke rekening Anda.";
                break;
            case 'tolak':
                abort_unless($refund->status === 'diajukan', 422);
                $refund->update(['status' => 'ditolak', 'admin_note' => $data['admin_note'] ?? null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
                $msg = 'Pengajuan refund '.$refund->code.' ditolak. Catatan: '.($data['admin_note'] ?? '-');
                break;
            default: // selesai (dana sudah ditransfer)
                abort_unless($refund->status === 'disetujui', 422);
                $path = FileStorage::storePrivate($request->file('transfer_proof'), 'refunds/'.$refund->user_id, 'bukti-transfer-refund');
                $refund->update(['status' => 'selesai', 'transfer_proof_path' => $path, 'admin_note' => $data['admin_note'] ?? $refund->admin_note]);
                $msg = 'Dana refund '.$refund->code.' sebesar Rp'.number_format($refund->approved_amount, 0, ',', '.').' telah ditransfer.';
        }

        Audit::log('refund.'.$data['action'], "Refund {$refund->code}: {$data['action']}", $refund, $old, $refund->only('status', 'approved_amount'));
        $refund->user->notify(new SystemNotification('refund', 'Update Refund — '.$refund->code, $msg, route('customer.refunds.index'), 'Lihat Refund',
            true, false, $data['action'] === 'tolak' ? 'warning' : 'success'));

        return back()->with('success', 'Refund diperbarui.');
    }

    /** Pengembalian dana saja untuk tiket/visa: total dibayar berkurang, status & invoice menyesuaikan */
    private function deductPaid($order, int $amount): void
    {
        if (! $order) return;
        $order = $order::lockForUpdate()->findOrFail($order->getKey());
        $order->paid_amount = max(0, (int) $order->paid_amount - $amount);
        if ($order instanceof \App\Models\FlightOrder && $order->status === 'dibayar' && $order->outstandingAmount() > 0) {
            $order->status = 'cicilan_berjalan';
        }
        $order->save();
        if ($order->outstandingAmount() > 0) {
            $order->invoices()->where('type', 'invoice')->where('status', 'lunas')->update(['status' => 'belum_lunas']);
        }
    }
}
