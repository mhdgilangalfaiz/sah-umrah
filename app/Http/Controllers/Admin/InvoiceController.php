<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\FlightOrder;
use App\Models\Invoice;
use App\Models\VisaApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** Laporan invoice semua pembelian (dapat dilihat Admin dan Super Admin). */
class InvoiceController extends Controller
{
    private const SERVICES = [Booking::class => 'Paket Umrah', FlightOrder::class => 'Tiket Pesawat', VisaApplication::class => 'Visa'];

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:belum_lunas,lunas,batal',
            'layanan' => 'nullable|in:umrah,tiket,visa',
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date',
        ]);
    }

    /** Invoice terbaru tiap pesanan sesuai filter (invoice yang sudah diganti revisi ada di riwayat pesanannya) */
    private function query(array $filters, Carbon $from, Carbon $to)
    {
        $serviceMap = ['umrah' => Booking::class, 'tiket' => FlightOrder::class, 'visa' => VisaApplication::class];

        return Invoice::with(['user:id,name,email', 'invoiceable' => fn ($m) => $m->morphWith([Booking::class => ['departure'], FlightOrder::class => ['flight']])])
            ->where('type', 'invoice')->where('status', '!=', 'direvisi')
            ->whereBetween('issued_at', [$from, $to])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['layanan'] ?? null, fn ($q, $v) => $q->where('invoiceable_type', (new $serviceMap[$v])->getMorphClass()))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('number', 'like', "%$v%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$v%")->orWhere('email', 'like', "%$v%"))));
    }

    /** Unduh rekap Laporan Invoice (Excel / PDF), urut No. Invoice, sesuai filter yang aktif */
    public function export(Request $request, \App\Services\InvoiceReportExport $export)
    {
        $filters = $this->filters($request);
        $from = Carbon::parse($filters['dari'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($filters['sampai'] ?? now())->endOfDay();
        $rows = $export->rows($this->query($filters, $from, $to)->orderBy('number')->orderBy('id')->get());

        $labels = ['umrah' => 'Paket Umrah', 'tiket' => 'Tiket Pesawat', 'visa' => 'Visa'];
        $subtitle = 'Periode '.$from->translatedFormat('d F Y').' s/d '.$to->translatedFormat('d F Y').' · '.($labels[$filters['layanan'] ?? ''] ?? 'Semua layanan')
            .(! empty($filters['status']) ? ' · status '.str_replace('_', ' ', $filters['status']) : '').' · '.count($rows).' invoice';
        $name = 'laporan-invoice-'.$from->format('Y-m-d').'_'.$to->format('Y-m-d').(! empty($filters['layanan']) ? '-'.$filters['layanan'] : '');
        \App\Support\Audit::log('laporan.ekspor_invoice', "Ekspor laporan invoice {$from->format('Y-m-d')} s/d {$to->format('Y-m-d')} ({$request->query('format', 'xlsx')})");

        if ($request->query('format') === 'pdf') {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice-report', ['rows' => $rows, 'subtitle' => $subtitle, 'company' => \App\Models\Setting::allCached()])
                ->setPaper('a4', 'landscape')->download($name.'.pdf');
        }

        return response()->download($export->excel($rows, 'LAPORAN INVOICE', $subtitle), $name.'.xlsx')->deleteFileAfterSend();
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $from = Carbon::parse($filters['dari'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($filters['sampai'] ?? now())->endOfDay();
        $serviceMap = ['umrah' => Booking::class, 'tiket' => FlightOrder::class, 'visa' => VisaApplication::class];
        $q = $this->query($filters, $from, $to);

        $summary = (clone $q)->selectRaw('type, status, COUNT(*) as n, SUM(amount) as total')->groupBy('type', 'status')->get();
        $counted = $summary->reject(fn ($r) => $r->type === 'invoice' && in_array($r->status, Invoice::INACTIVE, true));
        $sum = fn ($type, $status = null) => (int) $counted->where('type', $type)->when($status, fn ($c) => $c->where('status', $status))->sum('total');

        $received = \App\Models\Payment::where('status', 'dibayar')->whereBetween('paid_at', [$from, $to])
            ->when($filters['layanan'] ?? null, fn ($q, $v) => $q->where('payable_type', (new $serviceMap[$v])->getMorphClass()));

        return Inertia::render('Admin/Invoices', [
            'invoices' => $this->withHistory($q->orderBy('number')->orderBy('id')->paginate(25)->withQueryString())->through(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->number,
                'type' => $i->type,
                'revision' => $i->revision,
                'status' => $i->display_status,
                'amount' => $i->amount,
                'issued_at' => $i->issued_at?->format('Y-m-d H:i'),
                'customer' => $i->user?->name,
                'email' => $i->user?->email,
                'service' => $i->invoiceable ? (self::SERVICES[$i->invoiceable::class] ?? '-') : '-',
                // tanggal keberangkatan & batas pelunasan → admin tahu tagihan mana yang paling mendesak
                ...$this->schedule($i->invoiceable),
                'order_code' => $i->invoiceable?->code,
                'order_url' => $this->orderUrl($i),
                'pdf_url' => route('invoices.pdf', $i),
                'history_url' => route('admin.invoices.history', $i),
                // seluruh invoice pesanan ini, dari yang pertama terbit sampai yang terbaru
                'history' => $i->getAttribute('history') ?? [],
            ]),
            'summary' => [
                'invoice_count' => (int) $counted->where('type', 'invoice')->sum('n'),
                'invoice_total' => $sum('invoice'),
                'unpaid_total' => $sum('invoice', 'belum_lunas'),
                // uang diterima = pembayaran sukses pada periode (dicatat di riwayat pembayaran invoice)
                'receipt_count' => (clone $received)->count(),
                'receipt_total' => (int) (clone $received)->sum('amount'),
            ],
            'filters' => $filters + ['dari' => $from->format('Y-m-d'), 'sampai' => $to->format('Y-m-d')],
        ]);
    }

    /** Lampirkan riwayat invoice tiap pesanan di halaman ini (satu query untuk semua baris) */
    private function withHistory($page)
    {
        $items = $page->getCollection();
        $all = Invoice::where('type', 'invoice')
            ->where(function ($w) use ($items) {
                foreach ($items->groupBy('invoiceable_type') as $type => $rows) {
                    $w->orWhere(fn ($x) => $x->where('invoiceable_type', $type)->whereIn('invoiceable_id', $rows->pluck('invoiceable_id')));
                }
            })
            ->orderBy('issued_at')->orderBy('id')->get()
            ->groupBy(fn ($i) => $i->invoiceable_type.'#'.$i->invoiceable_id);

        $items->each(function (Invoice $i) use ($all) {
            $list = $all->get($i->invoiceable_type.'#'.$i->invoiceable_id, collect());
            $i->setRelation('invoiceable', $i->invoiceable); // pakai pesanan yang sudah dimuat untuk label status
            $i->setAttribute('history', $list->map(function (Invoice $h) use ($i) {
                $h->setRelation('invoiceable', $i->invoiceable);

                return [
                    'id' => $h->id, 'number' => $h->number, 'revision' => $h->revision, 'status' => $h->display_status,
                    'amount' => (int) $h->amount, 'issued_at' => $h->issued_at?->format('Y-m-d H:i'), 'notes' => $h->notes,
                    'current' => $h->id === $i->id, 'pdf_url' => route('invoices.pdf', $h),
                ];
            })->values()->all());
        });

        return $page;
    }

    /** Halaman riwayat invoice sebuah pesanan: dari invoice pertama sampai yang terbaru */
    public function history(Request $request, Invoice $invoice)
    {
        // kembali ke Laporan Invoice dengan filter (tanggal, layanan, …) yang sedang dipakai
        $back = (string) $request->query('kembali', '');
        $back = str_starts_with($back, '/admin/invoice') && ! str_contains($back, '//') ? $back : route('admin.invoices.index');

        abort_unless($invoice->type === 'invoice' && $invoice->invoiceable, 404);
        $order = $invoice->invoiceable;
        $order->loadMissing($order instanceof Booking ? ['departure.package'] : ($order instanceof FlightOrder ? ['flight'] : ['service']));

        $list = Invoice::with('reviser:id,name')->where('type', 'invoice')
            ->where('invoiceable_type', $invoice->invoiceable_type)->where('invoiceable_id', $invoice->invoiceable_id)
            ->orderBy('issued_at')->orderBy('id')->get();
        $latest = $list->whereNotIn('status', ['direvisi'])->last() ?? $list->last();
        $prev = null;

        return Inertia::render('Admin/InvoiceHistory', [
            'backUrl' => $back,
            'order' => [
                'code' => $order->code,
                'service' => self::SERVICES[$order::class] ?? '-',
                'name' => match (true) {
                    $order instanceof Booking => $order->departure?->package?->name,
                    $order instanceof FlightOrder => trim(($order->flight?->airline ?? '').' · '.($order->flight?->route_label ?? ''), ' ·'),
                    $order instanceof VisaApplication => $order->service?->name,
                    default => null,
                },
                'customer' => $order instanceof FlightOrder && $order->bill_company ? $order->bill_company : $invoice->user?->name,
                'email' => $invoice->user?->email,
                'qty' => (int) ($order->pax_count ?? 0),
                'total' => (int) $order->total_amount,
                'paid' => (int) $order->paid_amount,
                'status' => $order->status,
                'url' => $this->orderUrl($invoice),
                ...$this->schedule($order),
            ],
            'invoices' => $list->map(function (Invoice $h) use ($latest, $order, &$prev) {
                $h->setRelation('invoiceable', $order);
                $row = [
                    'id' => $h->id, 'number' => $h->number, 'revision' => (int) $h->revision, 'status' => $h->display_status,
                    'amount' => (int) $h->amount, 'diff' => $prev === null ? null : (int) $h->amount - $prev,
                    'issued_at' => $h->issued_at?->format('Y-m-d H:i'), 'notes' => $h->notes, 'by' => $h->reviser?->name,
                    'refund' => (int) ($h->details['refund'] ?? 0),
                    'items' => collect($h->items ?? [])->map(fn ($it) => ['description' => $it['description'] ?? '', 'qty' => $it['qty'] ?? 0, 'total' => (int) ($it['total'] ?? 0)])->values(),
                    'current' => $latest && $h->id === $latest->id,
                    'pdf_url' => route('invoices.pdf', $h),
                ];
                $prev = (int) $h->amount;

                return $row;
            })->values(),
        ]);
    }

    /** Tanggal keberangkatan, batas pelunasan, dan sisa tagihan pesanan */
    private function schedule($o): array
    {
        [$depart, $deadline] = match (true) {
            $o instanceof Booking => [$o->departure?->departure_date, $o->payment_deadline],
            $o instanceof FlightOrder => [$o->flight?->depart_at, $o->settlement_due_at],
            $o instanceof VisaApplication => [$o->planned_departure, null],
            default => [null, null],
        };
        $open = $o && ! in_array($o->status, ['dibatalkan', 'kedaluwarsa', 'refund', 'ditolak'], true);

        return [
            'departure_date' => $depart?->format('Y-m-d'),
            'deadline' => $deadline?->format('Y-m-d'),
            'outstanding' => $o && $open ? $o->outstandingAmount() : 0,
        ];
    }

    private function orderUrl(Invoice $i): ?string
    {
        $o = $i->invoiceable;

        return match (true) {
            $o instanceof Booking => route('admin.bookings.show', $o),
            $o instanceof FlightOrder => route('admin.flight-orders.show', $o),
            $o instanceof VisaApplication => route('admin.visa.show', $o),
            default => null,
        };
    }
}
