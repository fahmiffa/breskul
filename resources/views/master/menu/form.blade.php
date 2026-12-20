@extends('base.layout')
@section('title', $title)

@push('styles')
    <style>
        .ts-wrapper.menu-feature-select {
            width: 100%;
            font-size: 14px;
        }
        .ts-wrapper.menu-feature-select .ts-control {
            border-radius: 0.75rem;
            border: 1px solid #d1d5db;
            padding: 6px 10px;
            min-height: 42px;
            background-color: #ffffff;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        .ts-wrapper.menu-feature-select.focus .ts-control {
            border-color: #16a34a;
            box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.2);
        }
        .ts-dropdown.menu-feature-dropdown {
            font-size: 13px;
            z-index: 99999 !important;
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
        }
        .ts-dropdown.menu-feature-dropdown .option {
            padding: 8px 12px;
        }
        .ts-dropdown.menu-feature-dropdown .option.active {
            background-color: #f0fdf4 !important;
            color: #166534 !important;
        }
        .ts-dropdown.menu-feature-dropdown .option.selected {
            background-color: #dcfce7 !important;
            color: #15803d !important;
            font-weight: 600;
        }
    </style>
@endpush

@section('content')
    <div class="flex flex-col bg-white rounded-lg shadow-md p-6">
        <div class="pb-4 mb-4 border-b border-gray-200">
            <h1 class="text-xl font-bold text-gray-800">{{ $action }}</h1>
            <p class="text-xs text-gray-500 mt-1">
                Isi data menu sidebar. Pastikan route sudah terdaftar dan permission sudah tersedia.
            </p>
        </div>

        <form method="POST"
            action="{{ $menu ? route('dashboard.master.menu.update', $menu) : route('dashboard.master.menu.store') }}">
            @csrf
            @if ($menu)
                @method('PUT')
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Judul Menu <span
                            class="text-red-500">*</span></label>
                    <input type="text" name="title" value="{{ old('title', $menu->title ?? '') }}"
                        placeholder="Contoh: Laporan"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm focus:outline-[#177245]">
                    <p class="text-[11px] text-gray-400 mt-1">
                        Gunakan <code>dynamic:murid</code>, <code>dynamic:guru</code>, <code>dynamic:kelas</code>, atau
                        <code>dynamic:mapel</code> untuk judul dinamis.
                    </p>
                    @error('title')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Nama Route <span
                            class="text-red-500">*</span></label>
                    <input type="text" name="route_name" value="{{ old('route_name', $menu->route_name ?? '') }}"
                        placeholder="dashboard.master.laporan.index"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm font-mono focus:outline-[#177245]">
                    <p class="text-[11px] text-gray-400 mt-1">
                        Harus sesuai nama route di <code>routes/web.php</code>, contoh:
                        <code>dashboard.master.menu.index</code>.
                    </p>
                    @error('route_name')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Group Label</label>
                    <input type="text" name="group_label" list="group-list"
                        value="{{ old('group_label', $menu->group_label ?? '') }}" placeholder="Contoh: Operasional"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm focus:outline-[#177245]">
                    <datalist id="group-list">
                        @foreach ($groups as $group)
                            <option value="{{ $group }}"></option>
                        @endforeach
                    </datalist>
                    <p class="text-[11px] text-gray-400 mt-1">Heading kelompok menu di sidebar.</p>
                    @error('group_label')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Section <span
                            class="text-red-500">*</span></label>
                    <select name="section"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm bg-white focus:outline-[#177245]">
                        <option value="master" @selected(old('section', $menu->section ?? 'master') === 'master')>master
                            (Dashboard Master)</option>
                        <option value="home" @selected(old('section', $menu->section ?? 'master') === 'home')>home
                            (Dashboard Home)</option>
                    </select>
                    @error('section')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Permission</label>
                    <input type="text" name="permission" list="permission-list"
                        value="{{ old('permission', $menu->permission ?? '') }}" placeholder="menu.laporan"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm font-mono focus:outline-[#177245]">
                    <datalist id="permission-list">
                        @foreach ($permissions as $permission)
                            <option value="{{ $permission->name }}">
                                {{ $permission->display_name }} ({{ $permission->group }})
                            </option>
                        @endforeach
                    </datalist>
                    <p class="text-[11px] text-gray-400 mt-1">
                        Kosongkan jika menu boleh dilihat semua user yang login. Jika permission belum ada di tabel
                        <code>permissions</code>, permission akan dibuat otomatis dan bisa diatur di menu Hak Akses.
                    </p>
                    @error('permission')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Parent Menu</label>
                    <select name="parent_id"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm bg-white focus:outline-[#177245]">
                        <option value="">— Tanpa Parent (Menu Utama) —</option>
                        @foreach ($parents as $parent)
                            <option value="{{ $parent->id }}"
                                @selected((string) old('parent_id', $menu->parent_id ?? '') === (string) $parent->id)>
                                {{ $parent->title }} ({{ $parent->section }}{{ $parent->group_label ? ' - ' . $parent->group_label : '' }})
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-gray-400 mt-1">
                        Catatan: sidebar saat ini hanya menampilkan menu dengan <code>parent_id = null</code>.
                    </p>
                    @error('parent_id')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Urutan (Sort Order)</label>
                    <input type="number" name="sort_order" value="{{ old('sort_order', $menu->sort_order ?? 0) }}"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-sm focus:outline-[#177245]">
                    <p class="text-[11px] text-gray-400 mt-1">Semakin kecil angkanya, semakin atas posisinya.</p>
                    @error('sort_order')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Status</label>
                    <input type="hidden" name="is_active" value="0">
                    <label
                        class="inline-flex items-center gap-2 cursor-pointer border border-gray-300 rounded-xl px-3 py-2 w-full text-sm hover:bg-gray-50">
                        <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-green-600 focus:ring-green-500"
                            @checked(old('is_active', $menu->is_active ?? true))>
                        <span class="text-gray-700">Aktif (tampil di sidebar)</span>
                    </label>
                    @error('is_active')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Icon (SVG)</label>
                    <textarea name="icon" rows="4" placeholder="<svg ...>...</svg>"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full text-xs font-mono focus:outline-[#177245]">{{ old('icon', $menu->icon ?? '') }}</textarea>
                    <p class="text-[11px] text-gray-400 mt-1">
                        Tempel kode SVG (tanpa script). Icon dirender langsung di sidebar.
                    </p>
                    @error('icon')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-2">
                    <label class="block text-gray-700 text-sm font-semibold mb-2">Visibility Config (Berdasarkan Master Fitur)</label>
                    <p class="text-[11px] text-gray-400 mb-3">
                        Pilih fitur yang harus <strong>AKTIF</strong> agar menu ini tampil. Daftar fitur diambil
                        otomatis dari model <code>Feature</code> (tabel <code>features</code>). Fitur yang dipilih
                        otomatis disimpan sebagai <code>true</code> pada <code>visibility_config</code>.
                    </p>

                    @php
                        $selectedVisibilityFeatures = old(
                            'visibility_features',
                            array_keys(array_filter($visibilityConfig, fn ($value) => (bool) $value))
                        );
                        $selectedVisibilityFeatures = is_array($selectedVisibilityFeatures)
                            ? $selectedVisibilityFeatures
                            : [];
                        $inactiveVisibilityFeatures = array_keys(
                            array_filter($visibilityConfig, fn ($value) => !(bool) $value)
                        );
                    @endphp

                    @if ($features->isEmpty())
                        <div class="p-4 bg-gray-50 rounded-xl text-xs text-gray-500 border border-dashed border-gray-300">
                            Belum ada master fitur yang tersedia. Silakan tambahkan fitur terlebih dahulu di menu
                            <a href="{{ route('dashboard.master.fitur.index') }}"
                                class="text-green-600 underline font-semibold">Master Fitur</a>.
                        </div>
                    @else
                        <select name="visibility_features[]" multiple
                            x-data
                            x-init="initMenuFeatureSelect($el)"
                            class="w-full"
                            data-placeholder="Pilih fitur...">
                            @foreach ($features as $feature)
                                <option value="{{ $feature->name }}"
                                    @selected(in_array($feature->name, $selectedVisibilityFeatures, true))>
                                    {{ $featureLabels[$feature->name] ?? $feature->name }} ({{ $feature->name }})
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-gray-400 mt-1">
                            Pilih satu atau lebih fitur dari dropdown. Fitur yang dipilih otomatis disimpan sebagai
                            <code>true</code>. Kosongkan jika menu tidak bergantung pada fitur.
                        </p>
                    @endif

                    @if (!empty($inactiveVisibilityFeatures))
                        <div class="mt-2 text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            Aturan fitur nonaktif yang dipertahankan otomatis:
                            @foreach ($inactiveVisibilityFeatures as $inactiveFeature)
                                <code class="font-semibold">{{ $inactiveFeature }}=false</code>@if (!$loop->last), @endif
                            @endforeach
                        </div>
                    @endif

                    @error('visibility_features')
                        <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                    @enderror
                    @error('visibility_features.*')
                        <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex items-center gap-2 mt-6">
                <button type="submit"
                    class="cursor-pointer bg-green-500 text-sm hover:bg-green-700 text-white font-bold py-2 px-4 rounded-2xl focus:outline-none focus:shadow-outline transition-colors">
                    Simpan
                </button>
                <a href="{{ route('dashboard.master.menu.index') }}"
                    class="cursor-pointer bg-gray-500 text-sm hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-2xl focus:outline-none focus:shadow-outline transition-colors">
                    Batal
                </a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        function initMenuFeatureSelect(el) {
            function setup() {
                const TomSelectClass = window.TomSelect || (typeof TomSelect !== 'undefined' ? TomSelect : null);

                if (!TomSelectClass) {
                    setTimeout(setup, 30);
                    return;
                }

                if (el.tomselect) {
                    return;
                }

                new TomSelectClass(el, {
                    plugins: ['remove_button'],
                    create: false,
                    maxOptions: null,
                    placeholder: 'Pilih fitur...',
                    dropdownClass: 'ts-dropdown menu-feature-dropdown',
                });

                el.closest('.ts-wrapper')?.classList.add('menu-feature-select');
            }

            setup();
        }
    </script>
@endpush
