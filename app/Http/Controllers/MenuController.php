<?php

namespace App\Http\Controllers;

use App\Models\Feature;
use App\Models\Menu;
use App\Models\Permission;
use App\Services\MenuService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    /**
     * Tampilkan daftar menu.
     */
    public function index(Request $request)
    {
        $query = Menu::with('parent')->withCount('children');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('route_name', 'like', "%{$search}%")
                    ->orWhere('permission', 'like', "%{$search}%")
                    ->orWhere('group_label', 'like', "%{$search}%");
            });
        }

        if ($request->filled('section')) {
            $query->where('section', $request->input('section'));
        }

        if ($request->filled('group')) {
            $query->where('group_label', $request->input('group'));
        }

        $menus = $query
            ->orderBy('section')
            ->orderBy('group_label')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        $groups = Menu::query()
            ->whereNotNull('group_label')
            ->where('group_label', '!=', '')
            ->distinct()
            ->orderBy('group_label')
            ->pluck('group_label');

        return view('master.menu.index', [
            'title'  => 'Manajemen Menu',
            'menus'  => $menus,
            'groups' => $groups,
        ]);
    }

    /**
     * Tampilkan form tambah menu.
     */
    public function create()
    {
        return view('master.menu.form', $this->formData());
    }

    /**
     * Simpan menu baru.
     */
    public function store(Request $request)
    {
        $data = $this->validatedData($request);
        $this->ensurePermissionExists($data);

        Menu::create($data);
        $this->clearMenuCache();

        return redirect()
            ->route('dashboard.master.menu.index')
            ->with('success', 'Menu berhasil ditambahkan.');
    }

    /**
     * Tampilkan form edit menu.
     */
    public function edit(Menu $menu)
    {
        return view('master.menu.form', $this->formData($menu));
    }

    /**
     * Perbarui menu.
     */
    public function update(Request $request, Menu $menu)
    {
        $data = $this->validatedData($request, $menu);
        $this->ensurePermissionExists($data);

        $menu->update($data);
        $this->clearMenuCache();

        return redirect()
            ->route('dashboard.master.menu.index')
            ->with('success', 'Menu berhasil diperbarui.');
    }

    /**
     * Hapus menu.
     */
    public function destroy(Menu $menu)
    {
        $title = $menu->title;
        $menu->delete();
        $this->clearMenuCache();

        return redirect()
            ->route('dashboard.master.menu.index')
            ->with('success', "Menu '{$title}' berhasil dihapus.");
    }

    /**
     * Data yang dibutuhkan form create/edit.
     */
    private function formData(?Menu $menu = null): array
    {
        return [
            'title'            => $menu ? 'Edit Menu' : 'Tambah Menu',
            'action'           => $menu ? 'Edit Menu' : 'Tambah Menu',
            'menu'             => $menu,
            'parents'          => $this->parentOptions($menu),
            'permissions'      => Permission::orderBy('group')->orderBy('name')->get(),
            'groups'           => Menu::query()
                ->whereNotNull('group_label')
                ->where('group_label', '!=', '')
                ->distinct()
                ->orderBy('group_label')
                ->pluck('group_label'),
            'features'         => Feature::orderBy('name')->get(),
            'featureLabels'    => $this->featureLabels(),
            'visibilityConfig' => $this->normalizedVisibilityConfig($menu),
        ];
    }

    /**
     * Label tampilan untuk nama fitur dari tabel features.
     */
    private function featureLabels(): array
    {
        return [
            'junior'   => 'Mode Sekolah (junior)',
            'senior'   => 'Mode Kampus (senior)',
            'halaqoh'  => 'Halaqah',
            'rfid'     => 'RFID',
            'jurnal'   => 'Jurnal',
            'payment'  => 'Pembayaran',
            'student'  => 'Siswa / Mahasiswa',
            'faceid'   => 'Face ID',
            'midtrans' => 'Midtrans',
        ];
    }

    /**
     * Ambil visibility_config yang tersimpan dan sesuaikan key lama
     * (school_mode) ke nama fitur di model Feature (junior).
     */
    private function normalizedVisibilityConfig(?Menu $menu): array
    {
        $config = $menu?->visibility_config;

        if (!is_array($config)) {
            return [];
        }

        if (array_key_exists('school_mode', $config) && !array_key_exists('junior', $config)) {
            $config['junior'] = $config['school_mode'];
        }

        return $config;
    }

    /**
     * Validasi dan normalisasi input menu.
     */
    private function validatedData(Request $request, ?Menu $menu = null): array
    {
        $request->merge([
            'is_active'   => $request->boolean('is_active'),
            'sort_order'  => $request->filled('sort_order') ? $request->input('sort_order') : 0,
            'parent_id'   => $request->filled('parent_id') ? $request->input('parent_id') : null,
            'permission'  => $request->filled('permission') ? trim((string) $request->input('permission')) : null,
            'group_label' => $request->filled('group_label') ? trim((string) $request->input('group_label')) : null,
            'icon'        => $request->filled('icon') ? $request->input('icon') : null,
        ]);

        $validated = $request->validate([
            'title'       => ['required', 'string', 'max:255'],
            'route_name'  => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (!Route::has($value)) {
                        $fail('Nama route "' . $value . '" tidak ditemukan. Pastikan route sudah didaftarkan di routes/web.php.');
                    }
                },
            ],
            'icon'        => ['nullable', 'string'],
            'permission'  => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'parent_id'   => [
                'nullable',
                'integer',
                'exists:menus,id',
                function (string $attribute, mixed $value, Closure $fail) use ($menu) {
                    if (!$value) {
                        return;
                    }

                    if ($menu && (int) $value === $menu->id) {
                        $fail('Menu tidak dapat menjadi parent dari dirinya sendiri.');
                        return;
                    }

                    if ($menu && in_array((int) $value, $this->descendantIds($menu), true)) {
                        $fail('Menu tidak dapat dijadikan parent karena merupakan turunan dari menu ini.');
                    }
                },
            ],
            'sort_order'  => ['nullable', 'integer', 'min:-1000', 'max:100000'],
            'group_label' => ['nullable', 'string', 'max:255'],
            'section'     => ['required', 'in:home,master'],
            'is_active'   => ['boolean'],
            'visibility_features' => ['nullable', 'array'],
        ], [
            'title.required'       => 'Judul menu wajib diisi.',
            'route_name.required'  => 'Nama route wajib diisi.',
            'permission.regex'     => 'Format permission hanya boleh huruf, angka, titik, underscore, dan strip. Contoh: menu.laporan',
            'section.required'     => 'Section wajib dipilih.',
            'section.in'           => 'Section harus home atau master.',
            'parent_id.exists'     => 'Menu parent tidak ditemukan.',
            'sort_order.integer'   => 'Urutan harus berupa angka.',
        ]);

        $featureNames = Feature::pluck('name')->all();
        $selectedFeatures = $request->input('visibility_features', []);

        if (!is_array($selectedFeatures)) {
            throw ValidationException::withMessages([
                'visibility_features' => 'Format visibility fitur tidak valid.',
            ]);
        }

        $visibilityConfig = [];

        foreach ($selectedFeatures as $featureName) {
            if (!is_string($featureName) || !in_array($featureName, $featureNames, true)) {
                throw ValidationException::withMessages([
                    'visibility_features' => 'Fitur yang dipilih tidak ditemukan di master fitur.',
                ]);
            }

            $visibilityConfig[$featureName] = true;
        }

        // Pertahankan aturan fitur nonaktif (false) yang sudah ada saat edit,
        // karena form hanya memilih fitur yang harus AKTIF (true).
        if ($menu && is_array($menu->visibility_config)) {
            foreach ($menu->visibility_config as $key => $value) {
                $normalizedKey = $key === 'school_mode' ? 'junior' : $key;

                if ($value === false && !array_key_exists($normalizedKey, $visibilityConfig)) {
                    $visibilityConfig[$normalizedKey] = false;
                }
            }
        }

        $validated['visibility_config'] = count($visibilityConfig) > 0 ? $visibilityConfig : null;
        $validated['parent_id']         = $validated['parent_id'] ? (int) $validated['parent_id'] : null;
        $validated['sort_order']        = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active']         = (bool) ($validated['is_active'] ?? false);
        $validated['permission']        = $validated['permission'] ?: null;
        $validated['group_label']       = $validated['group_label'] ?: null;
        $validated['icon']              = $validated['icon'] ?: null;

        return $validated;
    }

    /**
     * Semua menu yang bisa dijadikan parent, kecuali diri sendiri & turunannya.
     */
    private function parentOptions(?Menu $current = null)
    {
        $menus = Menu::query()
            ->orderBy('section')
            ->orderBy('group_label')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        if (!$current) {
            return $menus;
        }

        $excluded = array_merge([$current->id], $this->descendantIds($current));

        return $menus
            ->reject(fn (Menu $menu) => in_array($menu->id, $excluded, true))
            ->values();
    }

    /**
     * Ambil semua ID turunan dari sebuah menu.
     */
    private function descendantIds(Menu $menu): array
    {
        $ids = [];
        $queue = [$menu->id];

        while ($queue) {
            $parentId = array_shift($queue);
            $children = Menu::where('parent_id', $parentId)->pluck('id')->all();

            foreach ($children as $childId) {
                if ($childId !== $menu->id && !in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $ids;
    }

    /**
     * Buat permission otomatis jika belum ada di tabel permissions,
     * agar menu baru langsung bisa diatur di halaman Hak Akses.
     */
    private function ensurePermissionExists(array $data): void
    {
        if (empty($data['permission'])) {
            return;
        }

        $name = preg_replace('/^menu\./', '', $data['permission']);

        Permission::firstOrCreate(
            ['name' => $data['permission']],
            [
                'display_name' => Str::headline(str_replace(['.', '_', '-'], ' ', $name)),
                'group'        => $data['group_label'] ?: 'Lainnya',
                'guard_name'   => 'web',
            ]
        );
    }

    private function clearMenuCache(): void
    {
        app(MenuService::class)->clearCache();
    }
}
