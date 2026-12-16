<?php

namespace App\Http\Controllers;

use App\Models\Flight;
use App\Models\Package;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\VisaService;
use App\Services\Flights\FlightSearch;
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

    public function flights(Request $request, FlightSearch $search)
    {
        $criteria = $request->validate([
            'asal' => 'nullable|string|max:60',   // kode bandara atau nama kota yang diketik bebas
            'tujuan' => 'nullable|string|max:60',
            'tanggal' => 'nullable|date|after_or_equal:today',
            'penumpang' => 'nullable|integer|min:1|max:999',
            'kelas' => 'nullable|in:ekonomi,bisnis',
            'jenis' => 'nullable|in:oneway,pp',
            'transit' => 'nullable|in:langsung,transit',
            'hari' => 'nullable|integer|min:1|max:90', // lama perjalanan PP, mis. 12 = "12D"
        ], ['tanggal.after_or_equal' => 'Tanggal berangkat tidak boleh sebelum hari ini.']);
        $searched = $request->hasAny(['asal', 'tujuan', 'tanggal', 'jenis', 'transit', 'hari']);

        return Inertia::render('Public/Flights', [
            'criteria' => $criteria,
            'results' => $searched ? $search->search($criteria) : $search->upcoming(),
            'searched' => $searched,
            'airports' => $search->airports(),
            'tripDays' => $search->tripDayOptions(),
            'checkedAt' => now()->format('Y-m-d H:i:s'),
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
