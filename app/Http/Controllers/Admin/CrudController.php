<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotIntent;
use App\Models\Faq;
use App\Models\Post;
use App\Models\Testimonial;
use App\Models\VisaService;
use App\Services\FileStorage;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * CRUD generik untuk data sederhana. Definisi field dikirim ke halaman React (Admin/Crud)
 * sehingga satu halaman melayani banyak jenis data.
 * Tipe field: text, textarea, richtext, number, money (Rupiah, boleh diketik 15.000.000), select, checkbox, image, list (array string per baris), datetime
 */
class CrudController extends Controller
{
    private function resources(): array
    {
        return [
            'visa' => [
                'model' => VisaService::class, 'title' => 'Jenis Layanan Visa', 'roles' => ['admin'],
                'columns' => ['name' => 'Nama', 'price_usd' => 'Harga (USD)', 'price' => 'Estimasi Rp (kurs kini)', 'processing_days' => 'Estimasi (hari)', 'is_active' => 'Aktif'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama layanan', 'type' => 'text', 'rules' => 'required|string|max:120'],
                    ['name' => 'description', 'label' => 'Deskripsi', 'type' => 'textarea', 'rules' => 'nullable|string|max:3000'],
                    ['name' => 'requirements', 'label' => 'Persyaratan dokumen (satu per baris)', 'type' => 'list', 'rules' => 'nullable|array'],
                    ['name' => 'processing_days', 'label' => 'Estimasi proses (hari kerja)', 'type' => 'number', 'rules' => 'required|integer|min:1|max:90'],
                    ['name' => 'price_usd', 'label' => 'Biaya per orang (USD) — Rupiah mengikuti kurs di Pengaturan', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:100000', 'audit_price' => true],
                    ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'chatbot' => [
                'model' => ChatbotIntent::class, 'title' => 'Basis Jawaban Chatbox', 'roles' => ['admin'],
                'description' => 'Kata kunci dipisah koma. Chatbox mencocokkan pertanyaan pelanggan dengan kata kunci ini; bila tidak ada yang cocok, pelanggan ditawari terhubung ke admin.',
                'columns' => ['title' => 'Judul', 'category' => 'Kategori', 'keywords' => 'Kata kunci', 'hits' => 'Dipakai', 'is_active' => 'Aktif'],
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text', 'rules' => 'required|string|max:120'],
                    ['name' => 'category', 'label' => 'Kategori', 'type' => 'select', 'options' => ['umum' => 'Umum', 'umrah' => 'Umrah', 'tiket' => 'Tiket', 'visa' => 'Visa', 'pembayaran' => 'Pembayaran', 'dokumen' => 'Dokumen'], 'rules' => 'required|string'],
                    ['name' => 'keywords', 'label' => 'Kata kunci (pisahkan dengan koma)', 'type' => 'textarea', 'rules' => 'required|string|max:1000'],
                    ['name' => 'answer', 'label' => 'Jawaban', 'type' => 'textarea', 'rules' => 'required|string|max:3000'],
                    ['name' => 'quick_replies', 'label' => 'Tombol lanjutan (satu per baris)', 'type' => 'list', 'rules' => 'nullable|array'],
                    ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'testimoni' => [
                'model' => Testimonial::class, 'title' => 'Testimoni', 'file_prefix' => 'foto-testimoni', 'roles' => ['admin'],
                'description' => 'Ulasan yang dikirim jamaah lewat tombol "Tulis Ulasan" di beranda masuk dalam keadaan tidak tampil. Periksa isinya, lalu centang Tampilkan.',
                'columns' => ['name' => 'Nama', 'city' => 'Kota', 'package_name' => 'Paket', 'rating' => 'Rating', 'is_active' => 'Tampil'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama', 'type' => 'text', 'rules' => 'required|string|max:100'],
                    ['name' => 'city', 'label' => 'Kota', 'type' => 'text', 'rules' => 'nullable|string|max:60'],
                    ['name' => 'content', 'label' => 'Isi testimoni', 'type' => 'textarea', 'rules' => 'required|string|max:1500'],
                    ['name' => 'rating', 'label' => 'Rating (1-5)', 'type' => 'number', 'rules' => 'required|integer|min:1|max:5'],
                    ['name' => 'departure_month', 'label' => 'Bulan berangkat', 'type' => 'month', 'rules' => 'nullable|date_format:Y-m'],
                    ['name' => 'package_name', 'label' => 'Paket yang diikuti', 'type' => 'text', 'rules' => 'nullable|string|max:150'],
                    ['name' => 'photo', 'label' => 'Foto', 'type' => 'image', 'rules' => 'nullable|image|max:2048'],
                    ['name' => 'is_active', 'label' => 'Tampilkan', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'faq' => [
                'model' => Faq::class, 'title' => 'FAQ', 'roles' => ['admin'],
                'columns' => ['question' => 'Pertanyaan', 'sort' => 'Urutan'],
                'fields' => [
                    ['name' => 'question', 'label' => 'Pertanyaan', 'type' => 'text', 'rules' => 'required|string|max:250'],
                    ['name' => 'answer', 'label' => 'Jawaban', 'type' => 'textarea', 'rules' => 'required|string|max:3000'],
                    ['name' => 'sort', 'label' => 'Urutan', 'type' => 'number', 'rules' => 'required|integer|min:0'],
                ],
            ],
            'maskapai' => [
                'model' => \App\Models\Airline::class, 'title' => 'Maskapai', 'file_prefix' => 'logo-maskapai', 'roles' => ['admin'],
                'description' => 'Maskapai beserta logonya tampil di halaman Tiket Pesawat (setelah diberi rute di menu Rute & Harga Tiket) dan di kartu paket umrah sesuai maskapai yang dipilih di paket. Gunakan logo berlatar transparan (PNG/WebP) agar rapi. Mengganti nama maskapai otomatis memperbarui paket yang memakainya.',
                'columns' => ['logo' => 'Logo', 'name' => 'Nama maskapai', 'routes_count' => 'Rute tiket', 'packages_count' => 'Dipakai paket'],
                'with_count' => ['packages', 'routes'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama maskapai (sama persis dengan yang dipilih di paket)', 'type' => 'text', 'rules' => 'required|string|max:80|unique:airlines,name,{id}'],
                    ['name' => 'logo', 'label' => 'Logo (PNG/WebP transparan, maks 2 MB)', 'type' => 'image', 'rules' => 'nullable|image|mimes:png,webp,jpg,jpeg|max:2048'],
                ],
            ],
            'rute-tiket' => [
                'model' => \App\Models\FlightRoute::class, 'title' => 'Rute & Harga Tiket', 'roles' => ['admin'],
                'description' => 'Rute yang dilayani di halaman Tiket Pesawat. Pelanggan bebas memilih bandara asal mana saja di negara asal, sedangkan tujuan hanya yang ada di daftar ini. Harga di sini adalah PERKIRAAN per penumpang — harga final ditetapkan per pengajuan di menu Pesanan Tiket setelah Anda mengecek harga maskapai terkini. Tidak ada stok kursi. Tambahkan maskapai & logonya dulu di menu Maskapai.',
                'columns' => ['logo' => 'Logo', 'airline_name' => 'Maskapai', 'route_label' => 'Rute', 'price_oneway' => 'Sekali jalan /org', 'price_pp' => 'PP /org', 'is_active' => 'Aktif'],
                'with' => ['airline'],
                'fields' => [
                    ['name' => 'airline_id', 'label' => 'Maskapai', 'type' => 'select', 'options' => \App\Models\Airline::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'required|integer|exists:airlines,id'],
                    ['name' => 'origin_country', 'label' => 'Negara asal (pelanggan memilih kota/bandara di negara ini)', 'type' => 'select', 'options' => array_combine(\App\Support\Airports::countries(), \App\Support\Airports::countries()), 'rules' => 'required|string|in:'.implode(',', \App\Support\Airports::countries())],
                    ['name' => 'destination_code', 'label' => 'Tujuan', 'type' => 'select', 'options' => collect(\App\Support\Airports::options())->mapWithKeys(fn ($a) => [$a['code'] => "{$a['city']} ({$a['code']}) — {$a['country']}"])->all(), 'rules' => 'required|string|in:'.implode(',', array_keys(\App\Support\Airports::LIST))],
                    ['name' => 'price_oneway', 'label' => 'Perkiraan harga sekali jalan per penumpang', 'type' => 'money', 'rules' => 'required|integer|min:0|max:1000000000', 'audit_price' => true],
                    ['name' => 'price_pp', 'label' => 'Perkiraan harga pulang-pergi per penumpang — kosongkan bila PP dikonfirmasi admin', 'type' => 'money', 'rules' => 'nullable|integer|min:0|max:1000000000'],
                    ['name' => 'note', 'label' => 'Keterangan singkat (opsional, mis. "Transit Kuala Lumpur, bagasi 30 kg")', 'type' => 'text', 'rules' => 'nullable|string|max:300'],
                    ['name' => 'is_active', 'label' => 'Tampilkan di halaman Tiket Pesawat', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'blog' => [
                'model' => Post::class, 'title' => 'Blog / Artikel', 'file_prefix' => 'sampul-blog', 'roles' => ['admin'],
                'columns' => ['cover_image' => 'Sampul', 'title' => 'Judul', 'published_at' => 'Terbit'],
                'fields' => [
                    ['name' => 'title', 'label' => 'Judul', 'type' => 'text', 'rules' => 'required|string|max:200'],
                    ['name' => 'excerpt', 'label' => 'Ringkasan', 'type' => 'textarea', 'rules' => 'nullable|string|max:500'],
                    ['name' => 'content', 'label' => 'Isi artikel (HTML sederhana diperbolehkan)', 'type' => 'richtext', 'rules' => 'required|string|max:50000'],
                    ['name' => 'cover_image', 'label' => 'Gambar sampul', 'type' => 'image', 'rules' => 'nullable|image|max:4096'],
                    ['name' => 'published_at', 'label' => 'Tanggal terbit (kosong = draft)', 'type' => 'datetime', 'rules' => 'nullable|date'],
                ],
            ],
        ];
    }

    private function resolve(string $resource): array
    {
        $cfg = $this->resources()[$resource] ?? abort(404);
        abort_unless(auth()->user()->hasRole(...$cfg['roles']), 403, 'Peran Anda tidak memiliki akses ke menu ini.');

        return $cfg;
    }

    public function index(string $resource)
    {
        $cfg = $this->resolve($resource);
        $items = $cfg['model']::when($cfg['with_count'] ?? null, fn ($q, $c) => $q->withCount($c))->when($cfg['with'] ?? null, fn ($q, $w) => $q->with($w))->latest('id')->paginate(25);

        return Inertia::render('Admin/Crud', [
            'resource' => $resource,
            'title' => $cfg['title'],
            'description' => $cfg['description'] ?? null,
            'columns' => $cfg['columns'],
            'fields' => collect($cfg['fields'])->map(fn ($f) => collect($f)->except('rules', 'audit_price'))->values(),
            'items' => $items,
        ]);
    }

    private function payload(Request $request, array $cfg, $model = null): array
    {
        // nominal Rupiah: titik/koma/spasi pemisah ribuan dibuang ("15.000.000" → 15000000)
        foreach ($cfg['fields'] as $f) {
            if ($f['type'] === 'money' && $request->filled($f['name'])) {
                $request->merge([$f['name'] => preg_replace('/\D/', '', (string) $request->input($f['name'])) ?: null]);
            }
        }
        $rules = [];
        $attributes = [];
        foreach ($cfg['fields'] as $f) {
            $attributes[$f['name']] = mb_strtolower(trim(explode('(', explode(' — ', $f['label'])[0])[0]));
            // {id} → id data yang sedang diubah (untuk aturan unique); NULL saat menambah
            $rules[$f['name']] = str_replace(['required_without:id|', '{id}'], [$model ? '' : 'required|', $model?->id ?? 'NULL'], $f['rules']);
            if ($f['type'] === 'list') $rules[$f['name'].'.*'] = 'string|max:300';
        }
        $data = $request->validate($rules, [], $attributes);

        foreach ($cfg['fields'] as $f) {
            if ($f['type'] === 'image') {
                if ($request->hasFile($f['name'])) {
                    // nama file: {tgl}-{jenis}-{judul/nama}-xxxx.ext, mis. 19-12-26-logo-maskapai-garuda-indonesia-a1b2.png
                    $data[$f['name']] = FileStorage::storePublic($request->file($f['name']), 'media', ($cfg['file_prefix'] ?? 'gambar').'-'.$request->input('title', $request->input('name', '')));
                } else {
                    unset($data[$f['name']]);
                }
            }
            if ($f['type'] === 'checkbox') $data[$f['name']] = $request->boolean($f['name']);
            if ($f['type'] === 'list') $data[$f['name']] = array_values(array_filter($data[$f['name']] ?? [], fn ($v) => trim($v) !== ''));
            if ($f['type'] === 'richtext') $data[$f['name']] = \App\Support\SafeHtml::clean($data[$f['name']], '<p><br><b><strong><i><em><ul><ol><li><h2><h3><h4><blockquote><a><img>');
        }

        return $data;
    }

    public function store(Request $request, string $resource)
    {
        $cfg = $this->resolve($resource);
        $data = $this->payload($request, $cfg);
        if ($cfg['model'] === Post::class) {
            $data['slug'] = Str::slug($data['title']).'-'.Str::lower(Str::random(4));
            $data['author_id'] = $request->user()->id;
        }
        $item = $cfg['model']::create($data);
        Audit::log("konten.$resource.tambah", "Menambah {$cfg['title']} #{$item->id}", $item);

        return back()->with('success', $cfg['title'].' ditambahkan.');
    }

    public function update(Request $request, string $resource, int $id)
    {
        $cfg = $this->resolve($resource);
        $item = $cfg['model']::findOrFail($id);
        $before = $this->imagePaths($cfg, $item);
        $item->fill($this->payload($request, $cfg, $item));
        $priceField = collect($cfg['fields'])->firstWhere('audit_price', true);
        $action = $priceField && $item->isDirty($priceField['name']) ? "konten.$resource.harga_ubah" : "konten.$resource.ubah";
        $item->save();
        // gambar yang diganti: file lama dihapus setelah data baru tersimpan
        FileStorage::deletePublic(array_diff($before, $this->imagePaths($cfg, $item)));
        Audit::changes($action, "Mengubah {$cfg['title']} #{$item->id}", $item);

        return back()->with('success', $cfg['title'].' diperbarui.');
    }

    public function destroy(string $resource, int $id)
    {
        $cfg = $this->resolve($resource);
        $item = $cfg['model']::findOrFail($id);
        if ($item instanceof VisaService && $item->applications()->exists()) {
            abort(422, 'Layanan visa sudah memiliki pengajuan. Nonaktifkan saja.');
        }
        Audit::log("konten.$resource.hapus", "Menghapus {$cfg['title']} #{$item->id}", $item);
        $images = $this->imagePaths($cfg, $item);
        $item->delete();
        FileStorage::deletePublic($images);

        return back()->with('success', $cfg['title'].' dihapus.');
    }

    /** Path gambar milik item (field bertipe image). */
    private function imagePaths(array $cfg, $item): array
    {
        return collect($cfg['fields'])->where('type', 'image')->map(fn ($f) => $item->getRawOriginal($f['name']) ?? $item->{$f['name']})
            ->filter()->values()->all();
    }
}
