<?php

namespace App\Http\Controllers;

use App\Models\FlightOrder;
use App\Models\FlightRoute;
use App\Models\Jamaah;
use App\Models\Package;
use App\Models\PackageDeparture;
use App\Models\VisaApplication;
use App\Models\VisaService;
use App\Notifications\SystemNotification;
use App\Services\BookingService;
use App\Services\InvoiceService;
use App\Support\AdminNotifier;
use App\Support\Airports;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CheckoutController extends Controller
{
    private function savedJamaah(Request $request)
    {
        return $request->user()->jamaah()->orderBy('full_name')->get()->map(fn ($j) => [
            'id' => $j->id, 'full_name' => $j->full_name, 'gender' => $j->gender, 'relation' => $j->relation,
            'birth_date' => $j->birth_date?->format('Y-m-d'), 'passport_expiry' => $j->passport_expiry?->format('Y-m-d'),
            'passport_issued_at' => $j->passport_issued_at?->format('Y-m-d'),
            'masked_passport' => $j->masked_passport, 'has_passport' => (bool) $j->passport_number, 'has_nik' => (bool) $j->nik,
            'mahram_name' => $j->mahram?->full_name, 'mahram_relation' => $j->mahram_relation,
        ]);
    }

    /** Validasi data penumpang & isi dari jamaah tersimpan bila dipilih */
    private function passengers(Request $request, array $rows, bool $passportRequired, ?string $travelDate = null): array
    {
        $out = [];
        foreach ($rows as $i => $p) {
            $j = null;
            if (! empty($p['jamaah_id'])) {
                $j = Jamaah::where('user_id', $request->user()->id)->findOrFail($p['jamaah_id']);
            }
            // Paspor baru yang diisi di form (mis. paspor tersimpan sudah diperpanjang) menggantikan data tersimpan
            $newPassport = ! empty($p['passport_number']) || ! empty($p['passport_expiry']);
            $passport = $p['passport_number'] ?? $j?->passport_number;
            $expiry = $p['passport_expiry'] ?? $j?->passport_expiry?->format('Y-m-d');
            $issued = $p['passport_issued_at'] ?? ($newPassport ? null : $j?->passport_issued_at?->format('Y-m-d'));

            if ($passportRequired && (! $passport || ! $expiry)) {
                throw ValidationException::withMessages(["passengers.$i.passport_number" => 'Nomor & masa berlaku paspor wajib diisi sesuai paspor.']);
            }
            if ($issued && $expiry && Carbon::parse($expiry)->lte(Carbon::parse($issued))) {
                throw ValidationException::withMessages(["passengers.$i.passport_expiry" => 'Masa berlaku paspor harus setelah tanggal pembuatan paspor.']);
            }
            $months = Jamaah::PASSPORT_MIN_MONTHS;
            if ($expiry && $travelDate && Carbon::parse($expiry)->lt(Carbon::parse($travelDate)->addMonths($months))) {
                throw ValidationException::withMessages(["passengers.$i.passport_expiry" => "Paspor harus masih berlaku minimal $months bulan dari tanggal keberangkatan (sampai ".Carbon::parse($travelDate)->addMonths($months)->translatedFormat('d F Y').' atau lebih).']);
            }

            $row = [
                'jamaah_id' => $j?->id,
                'title' => $p['title'] ?? null,
                'full_name' => $p['full_name'] ?? $j?->full_name,
                'gender' => $p['gender'] ?? $j?->gender,
                'birth_date' => $p['birth_date'] ?? $j?->birth_date?->format('Y-m-d'),
                'nik' => $p['nik'] ?? $j?->nik,
                'passport_number' => $passport ? strtoupper($passport) : null,
                'passport_issued_at' => $issued,
                'passport_expiry' => $expiry,
                'nationality' => $p['nationality'] ?? 'Indonesia',
                'mahram_name' => $p['mahram_name'] ?? $j?->mahram?->full_name,
                'mahram_relation' => $p['mahram_relation'] ?? $j?->mahram_relation,
            ];

            // Setiap orang yang dipesankan selalu tercatat di Data Jamaah pemilik akun (dipantau admin).
            // Orang yang sama (nama + tanggal lahir) dipakai ulang agar tidak dobel; paspor yang baru diisi ikut dilengkapi.
            if ($j && $newPassport) {
                $j->fill(array_filter(['passport_number' => $row['passport_number'], 'passport_issued_at' => $issued, 'passport_expiry' => $expiry]))->save();
            }
            if (! $j) {
                $j = $request->user()->jamaah()->whereRaw('LOWER(full_name) = ?', [mb_strtolower(trim($row['full_name']))])
                    ->whereDate('birth_date', $row['birth_date'])->first();
                if ($j) {
                    $j->fill(array_filter(['passport_number' => $row['passport_number'], 'passport_issued_at' => $issued, 'passport_expiry' => $row['passport_expiry'], 'nik' => $row['nik']]))->save();
                } else {
                    $j = $request->user()->jamaah()->create([
                        'full_name' => trim($row['full_name']), 'gender' => $row['gender'], 'birth_date' => $row['birth_date'],
                        'nik' => $row['nik'], 'passport_number' => $row['passport_number'], 'passport_issued_at' => $issued, 'passport_expiry' => $row['passport_expiry'],
                        'relation' => $p['relation'] ?? 'lainnya', 'mahram_relation' => $row['mahram_relation'],
                    ]);
                }
                $row['jamaah_id'] = $j->id;
            }
            $out[] = $row;
        }

        return $out;
    }

    private function passengerRules(bool $passport): array
    {
        return [
            'passengers' => 'required|array|min:1|max:10',
            'passengers.*.jamaah_id' => 'nullable|integer',
            'passengers.*.title' => 'nullable|in:Bapak,Ibu,Abang,Kakak',
            'passengers.*.full_name' => 'required_without:passengers.*.jamaah_id|nullable|string|max:120',
            'passengers.*.gender' => 'required_without:passengers.*.jamaah_id|nullable|in:L,P',
            'passengers.*.birth_date' => 'required_without:passengers.*.jamaah_id|nullable|date|before:today',
            'passengers.*.nik' => 'nullable|digits:16',
            'passengers.*.passport_number' => 'nullable|string|max:20|regex:/^[A-Za-z0-9]+$/',
            'passengers.*.passport_issued_at' => 'nullable|date|before_or_equal:today',
            'passengers.*.passport_expiry' => 'nullable|date|after:today',
            'passengers.*.mahram_name' => 'nullable|string|max:120',
            'passengers.*.mahram_relation' => 'nullable|string|max:30',
            'passengers.*.save' => 'nullable|boolean',
        ];
    }

    // ---------------- Paket Umrah ----------------
    public function package(Request $request, Package $package)
    {
        abort_unless($package->is_active, 404);

        return Inertia::render('Checkout/Package', [
            'package' => $package->load('upcomingDepartures'),
            'selectedDeparture' => $request->integer('departure') ?: null,
            // Dari halaman detail paket: kamar & jumlah jamaah sudah dipilih → langsung ke langkah Data Jamaah
            'selectedRoom' => $package->roomAvailable((string) $request->query('kamar')) ? $request->query('kamar') : null,
            'selectedPax' => $request->filled('jamaah') ? max(1, min(10, $request->integer('jamaah'))) : null,
            // Umrah Private: tanggal bebas dipilih jamaah (dari halaman paket lewat ?tanggal=YYYY-MM-DD)
            'flexible' => $package->flexible_date ? Package::flexibleDateRange() : null,
            'selectedDate' => $package->flexible_date && $this->validFlexibleDate((string) $request->query('tanggal')) ? $request->query('tanggal') : null,
            // tanggal dari halaman paket tidak valid (lampau / di luar rentang) → beri tahu, jangan diam-diam kembali ke langkah 1
            'dateNotice' => $package->flexible_date && $request->filled('tanggal') && ! $this->validFlexibleDate((string) $request->query('tanggal'))
                ? 'Tanggal yang Anda pilih tidak dapat dipesan. Pilih tanggal antara '.Carbon::parse(Package::flexibleDateRange()['min'])->translatedFormat('d F Y').' dan '.Carbon::parse(Package::flexibleDateRange()['max'])->translatedFormat('d F Y').'.'
                : null,
            'roomTypes' => Package::ROOM_TYPES,
            'jamaah' => $this->savedJamaah($request),
            'config' => [
                'deposit_per_pax' => config('payment.deposit_per_pax'),
                'passport_min_months' => Jamaah::PASSPORT_MIN_MONTHS,
                'min_installment' => config('payment.min_installment_amount'),
                'settlement_days' => config('payment.settlement_days_before_departure'),
                'hold_hours' => config('payment.seat_hold_hours'),
            ],
        ]);
    }

    public function storePackage(Request $request, BookingService $bookings)
    {
        $data = $request->validate([
            'departure_id' => 'required_without:departure_date|nullable|integer|exists:package_departures,id',
            // Umrah Private: tanggal pilihan jamaah sendiri
            'departure_date' => 'nullable|date_format:Y-m-d',
            'package_id' => 'required_with:departure_date|nullable|integer|exists:packages,id',
            'room_type' => ['required', Rule::in(array_keys(Package::ROOM_TYPES))],
            'scheme' => 'required|in:lunas,cicilan',
            'notes' => 'nullable|string|max:1000',
            'agree' => 'accepted',
        ] + $this->passengerRules(false), [
            'agree.accepted' => 'Anda harus menyetujui syarat & ketentuan serta kebijakan refund.',
            'passengers.*.nik.digits' => 'NIK harus 16 digit angka.',
            'passengers.*.passport_issued_at.before_or_equal' => 'Tanggal pembuatan paspor tidak boleh di masa depan.',
            'passengers.*.passport_expiry.after' => 'Paspor sudah habis masa berlakunya.',
            'passengers.*.passport_number.regex' => 'Nomor paspor hanya boleh huruf dan angka tanpa spasi.',
        ]);

        if (! empty($data['departure_date'])) {
            $package = Package::findOrFail($data['package_id']);
            abort_unless($package->is_active, 404);
            if (! $package->flexible_date) {
                throw ValidationException::withMessages(['departure' => 'Paket ini memakai jadwal keberangkatan yang sudah ditentukan.']);
            }
            if (! $this->validFlexibleDate($data['departure_date'])) {
                $range = Package::flexibleDateRange();
                throw ValidationException::withMessages(['departure' => 'Tanggal keberangkatan harus antara '.Carbon::parse($range['min'])->translatedFormat('d F Y').' dan '.Carbon::parse($range['max'])->translatedFormat('d F Y').'.']);
            }
            $departure = DB::transaction(fn () => $package->departureForDate($data['departure_date']));
            // Tanggal yang ditutup admin (mis. kantor libur / kuota hotel penuh) → pesan jelas, jamaah pilih tanggal lain
            if ($departure->status !== 'open') {
                throw ValidationException::withMessages(['departure' => 'Tanggal '.$departure->departure_date->translatedFormat('d F Y').' tidak tersedia untuk paket ini. Silakan pilih tanggal keberangkatan lain.']);
            }
        } else {
            $departure = PackageDeparture::with('package')->findOrFail($data['departure_id']);
        }
        $passengers = DB::transaction(fn () => $this->passengers($request, $data['passengers'], false, $departure->departure_date->format('Y-m-d')));
        $booking = $bookings->create($request->user(), $departure, $data['room_type'], $passengers, $data['scheme'], $data['notes'] ?? null);

        return redirect()->route('customer.bookings.show', $booking)->with('success', 'Pesanan berhasil dibuat. Silakan lakukan pembayaran untuk mengamankan kursi Anda.');
    }

    private function validFlexibleDate(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! strtotime($date)) {
            return false;
        }
        $range = Package::flexibleDateRange();

        return $date >= $range['min'] && $date <= $range['max'];
    }

    // ---------------- Tiket Pesawat ----------------
    /**
     * Langkah 2 pengajuan tiket: ringkasan pilihan dari halaman Tiket Pesawat (maskapai/rute, asal, tanggal),
     * jumlah penumpang, estimasi biaya, data pemesan & catatan. Harga final ditetapkan admin setelah pengajuan.
     * Data penumpang TIDAK diisi di sini — manifest (Excel) diunggah setelah tagihan lunas.
     */
    public function flight(Request $request)
    {
        $route = FlightRoute::with('airline')->active()->find($request->integer('rute'));
        if (! $route) {
            return redirect()->route('flights.index')->with('error', 'Rute tiket tidak ditemukan atau sudah tidak dilayani. Silakan pilih ulang.');
        }
        $u = $request->user();
        $last = FlightOrder::where('user_id', $u->id)->whereNotNull('bill_name')->latest()->first();
        $origins = Airports::codesIn($route->origin_country);
        $minDate = now()->addDays(FlightOrder::MIN_LEAD_DAYS)->toDateString();
        $depart = $request->date('berangkat')?->toDateString();
        $return = $request->date('pulang')?->toDateString();

        return Inertia::render('Checkout/Flight', [
            'ticketRoute' => $route->forPublic(),
            'origins' => collect($origins)->map(fn ($c) => ['code' => $c, 'city' => Airports::city($c)])->values(),
            'initial' => [
                'flight_route_id' => $route->id,
                'origin_code' => in_array($request->query('dari'), $origins, true) ? $request->query('dari') : ($origins[0] ?? ''),
                'depart_date' => $depart && $depart >= $minDate ? $depart : '',
                'round_trip' => (bool) $return,
                'return_date' => $return ?? '',
                'pax_count' => max(1, min(999, $request->integer('penumpang', 1))),
            ],
            'minDate' => $minDate,
            // isian awal: data penerima invoice pesanan sebelumnya (agen biasanya memesan berulang)
            'billing' => [
                'buyer_type' => $last?->buyer_type ?? 'perorangan',
                'bill_company' => $last?->bill_company ?? '',
                'bill_name' => $last?->bill_name ?? $u->name,
                'bill_address' => $last?->bill_address ?? ($u->address ?? ''),
                'contact_email' => $last?->contact_email ?? $u->email,
                'contact_phone' => $last?->contact_phone ?? ($u->phone ?? ''),
            ],
            'holdHours' => (int) config('payment.flight_hold_hours', 24),
            'dpPercent' => (int) config('payment.flight_min_dp_percent', 30),
            'settlementDays' => (int) config('payment.flight_settlement_days', 30),
        ]);
    }

    /** Kirim pengajuan tiket → status "menunggu_harga"; admin menetapkan harga final lalu invoice terbit */
    public function storeFlight(Request $request)
    {
        $minDate = now()->addDays(FlightOrder::MIN_LEAD_DAYS)->toDateString();
        $data = $request->validate([
            'flight_route_id' => 'required|integer',
            'origin_code' => 'required|string|max:5',
            'depart_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$minDate, 'before:+2 years'],
            'round_trip' => 'boolean',
            'return_date' => ['nullable', 'required_if_accepted:round_trip', 'date_format:Y-m-d', 'after_or_equal:depart_date', 'before:+2 years'],
            'pax_count' => 'required|integer|min:1|max:999',
            'request_note' => 'nullable|string|max:1000',
            'buyer_type' => ['required', Rule::in(array_keys(FlightOrder::BUYER_TYPES))],
            'bill_company' => 'nullable|required_if:buyer_type,agen|string|max:150',
            'bill_name' => 'required|string|max:150',
            'bill_address' => 'nullable|string|max:500',
            'contact_email' => 'required|email|max:150',
            'contact_phone' => 'required|string|max:20',
            'agree' => 'accepted',
        ], [
            'depart_date.after_or_equal' => 'Tanggal berangkat paling cepat '.Carbon::parse($minDate)->translatedFormat('d M Y').' (minimal '.FlightOrder::MIN_LEAD_DAYS.' hari dari hari ini).',
            'return_date.required_if_accepted' => 'Tanggal pulang wajib diisi untuk tiket pulang-pergi.',
            'return_date.after_or_equal' => 'Tanggal pulang tidak boleh sebelum tanggal berangkat.',
            'bill_company.required_if' => 'Nama travel / perusahaan wajib diisi untuk pembelian agen.',
        ], [
            'depart_date' => 'tanggal berangkat', 'return_date' => 'tanggal pulang', 'pax_count' => 'jumlah penumpang', 'request_note' => 'catatan',
            'bill_company' => 'nama travel / perusahaan', 'bill_name' => 'nama penanggung jawab',
            'bill_address' => 'alamat', 'contact_email' => 'email', 'contact_phone' => 'no. HP',
        ]);

        // rute & asal dicek ulang di server: hanya rute aktif, asal harus bandara di negara asal rute
        $route = FlightRoute::with('airline')->active()->find($data['flight_route_id']);
        if (! $route) {
            throw ValidationException::withMessages(['flight_route_id' => 'Rute ini sudah tidak dilayani. Silakan pilih rute lain.']);
        }
        $origin = strtoupper($data['origin_code']);
        if (! in_array($origin, Airports::codesIn($route->origin_country), true)) {
            throw ValidationException::withMessages(['origin_code' => 'Kota asal harus bandara di '.$route->origin_country.'.']);
        }
        if ($origin === $route->destination_code) {
            throw ValidationException::withMessages(['origin_code' => 'Kota asal tidak boleh sama dengan kota tujuan.']);
        }
        // cegah satu akun membanjiri antrean admin dengan pengajuan yang belum diproses
        if (FlightOrder::where('user_id', $request->user()->id)->where('status', FlightOrder::REQUESTED)->count() >= FlightOrder::MAX_OPEN_REQUESTS) {
            throw ValidationException::withMessages(['flight_route_id' => 'Anda masih punya '.FlightOrder::MAX_OPEN_REQUESTS.' pengajuan tiket yang menunggu harga. Tunggu admin memprosesnya atau batalkan salah satu di menu Tiket Saya.']);
        }
        $roundTrip = $request->boolean('round_trip');
        $pax = (int) $data['pax_count'];
        $estimate = $route->estimate($roundTrip);

        $order = DB::transaction(function () use ($request, $data, $route, $origin, $roundTrip, $pax, $estimate) {
            $order = FlightOrder::create([
                'code' => FlightOrder::generateCode('T'),
                'user_id' => $request->user()->id,
                'flight_route_id' => $route->id,
                'airline' => $route->airline->name,
                'origin_code' => $origin,
                'destination_code' => $route->destination_code,
                'trip_type' => $roundTrip ? 'pp' : 'oneway',
                'depart_date' => $data['depart_date'],
                'return_date' => $roundTrip ? $data['return_date'] : null,
                'request_note' => trim((string) ($data['request_note'] ?? '')) ?: null,
                'estimated_unit_price' => $estimate,
                'buyer_type' => $data['buyer_type'],
                'bill_company' => $data['buyer_type'] === 'agen' ? trim($data['bill_company']) : null,
                'bill_name' => trim($data['bill_name']),
                'bill_address' => $data['bill_address'] ?? null,
                'pax_count' => $pax,
                'unit_price' => 0,
                'total_amount' => 0,
                'status' => FlightOrder::REQUESTED,
                'contact_email' => $data['contact_email'],
                'contact_phone' => $data['contact_phone'],
            ]);
            Audit::log('pesanan.tiket_diajukan', "Pengajuan tiket {$order->code}: {$order->airline} {$order->routeLabel()}, {$pax} penumpang", $order);

            return $order;
        });

        $request->user()->notify(new SystemNotification('pesanan', 'Pengajuan Tiket Terkirim — '.$order->code,
            "Pengajuan tiket {$order->airline} {$order->routeLabel()} untuk {$pax} penumpang sudah kami terima. Admin akan mengecek harga terkini maskapai dan mengirim invoice. Anda akan diberi tahu begitu harga ditetapkan.",
            $order->customerUrl(), 'Lihat Pengajuan'));
        AdminNotifier::notify('pesanan', 'Pengajuan tiket baru '.$order->code,
            ($order->bill_company ?: $order->bill_name).' — '.$order->airline.' '.$order->routeLabel().', '.$pax.' penumpang, berangkat '.$order->depart_date->translatedFormat('d M Y').'. Tetapkan harga.',
            route('admin.flight-orders.show', $order), true);

        return redirect()->route('customer.flight-orders.show', $order)->with('success', 'Pengajuan tiket terkirim. Admin akan menetapkan harga final dan menerbitkan invoice.');
    }

    // ---------------- Visa ----------------
    public function visa(Request $request)
    {
        return Inertia::render('Checkout/Visa', [
            'services' => VisaService::where('is_active', true)->get(),
            'selected' => $request->integer('layanan') ?: null,
            'jamaah' => $this->savedJamaah($request),
        ]);
    }

    public function storeVisa(Request $request)
    {
        $data = $request->validate([
            'visa_service_id' => 'required|exists:visa_services,id',
            'pax_count' => 'required|integer|min:1|max:200',
            'planned_departure' => 'nullable|date|after:today|before:+2 years',
            'notes' => 'nullable|string|max:2000',
            'applicants' => 'nullable|array|max:200',
            'applicants.*.full_name' => 'required|string|max:120',
            'applicants.*.passport_number' => 'nullable|string|max:20|regex:/^[A-Za-z0-9]+$/',
            'agree' => 'accepted',
        ]);
        $service = VisaService::findOrFail($data['visa_service_id']);

        $app = DB::transaction(function () use ($request, $data, $service) {
            $app = VisaApplication::create([
                'code' => VisaApplication::generateCode('V'),
                'user_id' => $request->user()->id,
                'visa_service_id' => $service->id,
                'pax_count' => $data['pax_count'],
                'planned_departure' => $data['planned_departure'] ?? null,
                'notes' => $data['notes'] ?? null,
                'unit_price' => $service->price, // Rupiah dengan kurs saat pengajuan (estimasi; final di invoice)
                'unit_price_usd' => $service->price_usd,
                'exchange_rate' => $service->price_usd ? VisaService::currentRate() : null,
                'status' => 'menunggu_invoice',
            ]);
            $app->recalculateTotal();
            $app->save();
            foreach ($data['applicants'] ?? [] as $a) {
                $app->passengers()->create(['full_name' => $a['full_name'], 'passport_number' => isset($a['passport_number']) ? strtoupper($a['passport_number']) : null]);
            }
            $app->statusLogs()->create(['to_status' => 'menunggu_invoice', 'note' => 'Pengajuan diterima, menunggu invoice dari admin.', 'changed_by' => $request->user()->id]);
            Audit::log('visa.diajukan', "Pengajuan visa {$app->code} ({$app->pax_count} orang)", $app);

            return $app;
        });

        $request->user()->notify(new SystemNotification('visa', 'Pengajuan Visa Diterima — '.$app->code,
            'Pengajuan visa untuk '.$app->pax_count.' orang telah kami terima. Admin akan menerbitkan invoice, kemudian Anda dapat melakukan pembayaran.',
            $app->customerUrl(), 'Lihat Pengajuan'));
        AdminNotifier::notify('visa', 'Pengajuan visa baru '.$app->code, $request->user()->name.' — '.$app->pax_count.' orang. Terbitkan invoice.', route('admin.visa.show', $app), true);

        return redirect()->route('customer.visa.show', $app)->with('success', 'Pengajuan visa terkirim. Mohon tunggu invoice dari admin.');
    }
}
