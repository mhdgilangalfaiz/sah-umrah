<?php

namespace App\Http\Controllers;

use App\Models\Airline;
use App\Models\FlightOrder;
use App\Models\FlightRoute;
use App\Models\Package;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\VisaService;
use App\Support\Airports;
use App\Support\LandingPage;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PublicController extends Controller
{
    public function home()
    {
        // Paket unggulan diutamakan, lalu dilengkapi paket aktif lain (jumlah kartu diatur admin).
        return Inertia::render('landing', LandingPage::props());
    }

    public function packages(Request $request)
    {
        $category = $request->string('kategori')->toString();
        // tautan lama "Umrah Mandiri" (?kategori=mandiri) → Umrah Private
        if ($category === 'mandiri') {
            return redirect()->route('packages.index', ['kategori' => 'private'] + $request->except('kategori'), 301);
        }
        $category = array_key_exists($category, Package::CATEGORIES) ? $category : null;
        $categories = collect(Package::CATEGORIES)->map(fn ($label, $k) => [
            'key' => $k, 'label' => $label, 'description' => Package::CATEGORY_DESCRIPTIONS[$k],
            'count' => Package::active()->where('category', $k)->count(),
        ])->values();

        // Tanpa kategori → halaman pilihan: Umrah Grup / Umrah Private
        if (! $category) {
            return Inertia::render('Public/Packages', ['category' => null, 'categories' => $categories, 'packages' => null, 'filters' => [], 'types' => Package::TYPES]);
        }

        $q = Package::active()->where('category', $category)->with('upcomingDepartures');

        if ($m = $request->integer('bulan')) {
            $q->whereHas('upcomingDepartures', fn ($d) => $d->whereMonth('departure_date', $m));
        }
        if ($d = $request->integer('durasi')) {
            $q->where('duration_days', $d);
        }
        if ($t = $request->string('jenis')->toString()) {
            $q->where('type', $t);
        }
        // termasuk = harga sudah dengan tiket pesawat PP, tanpa = land arrangement (tiket diurus terpisah)
        $ticket = in_array($request->query('tiket'), ['termasuk', 'tanpa'], true) ? $request->query('tiket') : null;
        if ($ticket) {
            $q->where('includes_flight', $ticket === 'termasuk');
        }
        if ($max = $request->integer('harga_maks')) {
            $q->where('price_quad', '<=', $max);
        }
        // paket yang sudah punya jadwal keberangkatan selalu tampil lebih dulu, baru diurutkan harga
        $q->withExists('upcomingDepartures as has_schedule')->orderByDesc('has_schedule');
        $sort = $request->string('urut', 'termurah')->toString();
        $sort === 'termahal' ? $q->orderByDesc('price_quad') : $q->orderBy('price_quad');

        return Inertia::render('Public/Packages', [
            'packages' => $q->paginate(12)->withQueryString(),
            'filters' => $request->only('kategori', 'bulan', 'durasi', 'jenis', 'harga_maks', 'urut', 'tiket'),
            // jumlah paket per pilihan tiket (untuk tombol pilihan; tombol hanya tampil bila kedua jenis ada)
            'ticketCounts' => Package::active()->where('category', $category)
                ->selectRaw('includes_flight, count(*) as total')->groupBy('includes_flight')->pluck('total', 'includes_flight')
                ->mapWithKeys(fn ($n, $k) => [$k ? 'termasuk' : 'tanpa' => $n]),
            'types' => Package::TYPES,
            'category' => $category,
            'categories' => $categories,
        ]);
    }

    public function package(Package $package)
    {
        abort_unless($package->is_active, 404);

        return Inertia::render('Public/PackageShow', [
            'package' => $package->load('upcomingDepartures'),
            'roomTypes' => Package::ROOM_TYPES,
            'flexible' => $package->flexible_date ? Package::flexibleDateRange() : null,
            'payment' => [
                'deposit_per_pax' => config('payment.deposit_per_pax'),
                'min_installment' => config('payment.min_installment_amount'),
                'settlement_days' => config('payment.settlement_days_before_departure'),
            ],
        ]);
    }

    /**
     * Halaman Tiket Pesawat: form pengajuan (maskapai, tanggal, asal, tujuan, penumpang) di atas,
     * daftar rute yang dilayani + harga perkiraan per orang di bawahnya. Rute & harga diatur admin.
     */
    public function flights()
    {
        $routes = FlightRoute::with('airline')->active()->whereHas('airline')->get()
            ->sortBy([fn ($r) => $r->airline->name, fn ($r) => $r->origin_country, fn ($r) => Airports::city($r->destination_code)])->values();

        return Inertia::render('Public/Flights', [
            'routes' => $routes->map->forPublic(),
            // semua maskapai langsung tampil begitu ditambahkan admin; yang punya rute lebih dulu
            'airlines' => Airline::orderBy('name')->get()->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'logo' => $a->logo_url, 'has_routes' => $routes->contains('airline_id', $a->id)])
                ->sortByDesc('has_routes')->values(),
            'airports' => Airports::options(),
            'minDate' => now()->addDays(FlightOrder::MIN_LEAD_DAYS)->toDateString(),
        ]);
    }
    public function visa()
    {
        return Inertia::render('Public/Visa', [
            'services' => VisaService::where('is_active', true)->get(),
        ]);
    }

    public function blog()
    {
        return Inertia::render('Public/Blog', [
            'posts' => Post::published()->latest('published_at')->paginate(9),
        ]);
    }

    public function post(Post $post)
    {
        abort_unless($post->published_at && $post->published_at->isPast(), 404);

        return Inertia::render('Public/PostShow', [
            'post' => $post->load('author:id,name'),
            'others' => Post::published()->where('id', '!=', $post->id)->latest('published_at')->take(3)->get(),
        ]);
    }

    public function contact()
    {
        return Inertia::render('Public/Contact', [
            'page' => Page::where('slug', 'kontak')->first(),
            'mapEmbed' => Setting::get('map_embed'),
        ]);
    }

    public function page(string $slug)
    {
        return Inertia::render('Public/Page', ['page' => Page::where('slug', $slug)->firstOrFail()]);
    }
}
