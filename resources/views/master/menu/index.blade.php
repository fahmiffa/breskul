@extends('base.layout')
@section('title', $title)
@section('content')
    <div class="flex flex-col bg-white rounded-lg shadow-md p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 mb-4 border-b border-gray-200">
            <div>
                <h1 class="text-xl font-bold text-gray-800">Manajemen Menu</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Kelola menu sidebar dinamis (section home &amp; master), urutan, permission, dan feature flag.
                </p>
            </div>
            <a href="{{ route('dashboard.master.menu.create') }}"
                class="inline-flex items-center justify-center gap-1.5 cursor-pointer bg-green-500 text-xs hover:bg-green-700 text-white font-semibold py-2.5 px-4 rounded-2xl focus:outline-none focus:shadow-outline transition-colors">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 12h14" />
                    <path d="M12 5v14" />
                </svg>
                Tambah Menu
            </a>
        </div>

        <form method="GET" action="{{ route('dashboard.master.menu.index') }}"
            class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-4">
            <input type="text" name="search" value="{{ request('search') }}"
                placeholder="Cari judul, route, permission..."
                class="border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]">

            <select name="section"
                class="border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm bg-white focus:outline-[#177245]">
                <option value="">Semua Section</option>
                <option value="home" @selected(request('section') === 'home')>home</option>
                <option value="master" @selected(request('section') === 'master')>master</option>
            </select>

            <select name="group"
                class="border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm bg-white focus:outline-[#177245]">
                <option value="">Semua Group</option>
                @foreach ($groups as $group)
                    <option value="{{ $group }}" @selected(request('group') === $group)>{{ $group }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit"
                    class="cursor-pointer bg-green-500 text-xs hover:bg-green-700 text-white font-semibold py-2.5 px-4 rounded-2xl transition-colors">
                    Filter
                </button>
                <a href="{{ route('dashboard.master.menu.index') }}"
                    class="cursor-pointer bg-gray-100 text-xs hover:bg-gray-200 text-gray-700 font-semibold py-2.5 px-4 rounded-2xl transition-colors">
                    Reset
                </a>
            </div>
        </form>

        <div class="overflow-x-auto border border-gray-200 rounded-xl">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-green-500 text-left text-white">
                    <tr>
                        <th class="px-4 py-2.5 font-semibold">Menu</th>
                        <th class="px-4 py-2.5 font-semibold">Route</th>
                        <th class="px-4 py-2.5 font-semibold">Permission</th>
                        <th class="px-4 py-2.5 font-semibold">Group / Section</th>
                        <th class="px-4 py-2.5 font-semibold text-center">Urutan</th>
                        <th class="px-4 py-2.5 font-semibold">Status</th>
                        <th class="px-4 py-2.5 font-semibold text-center w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                    @forelse ($menus as $menu)
                        <tr class="hover:bg-gray-50 transition-colors align-top">
                            <td class="px-4 py-3">
                                <div class="flex items-start gap-3">
                                    <span class="text-green-600 shrink-0">
                                        @if ($menu->icon)
                                            {!! $menu->icon !!}
                                        @else
                                            <span
                                                class="inline-flex h-6 w-6 items-center justify-center rounded bg-gray-100 text-[10px] font-bold text-gray-500">
                                                {{ strtoupper(substr($menu->title, 0, 1)) }}
                                            </span>
                                        @endif
                                    </span>
                                    <div>
                                        <div class="font-semibold text-gray-800">{{ $menu->title }}</div>
                                        @if ($menu->parent)
                                            <div class="text-[11px] text-gray-400">
                                                Sub dari: {{ $menu->parent->title }}
                                            </div>
                                        @endif
                                        @if ($menu->children_count > 0)
                                            <div class="text-[11px] text-gray-400">
                                                {{ $menu->children_count }} submenu
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-mono text-xs text-gray-600">{{ $menu->route_name }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @if ($menu->permission)
                                    <span
                                        class="inline-block rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-mono text-blue-700">
                                        {{ $menu->permission }}
                                    </span>
                                @else
                                    <span class="text-xs text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-xs text-gray-700">{{ $menu->group_label ?: '-' }}</div>
                                <div class="text-[11px] text-gray-400 uppercase tracking-wide">{{ $menu->section }}</div>
                            </td>
                            <td class="px-4 py-3 text-center text-xs text-gray-600">{{ $menu->sort_order }}</td>
                            <td class="px-4 py-3">
                                @if ($menu->is_active)
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-semibold text-green-700">
                                        <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span> Aktif
                                    </span>
                                @else
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-500">
                                        <span class="h-1.5 w-1.5 rounded-full bg-gray-400"></span> Nonaktif
                                    </span>
                                @endif
                                @if (!empty($menu->visibility_config))
                                    <div class="mt-1.5 flex flex-wrap gap-1">
                                        @foreach ($menu->visibility_config as $key => $value)
                                            <span
                                                class="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-mono text-amber-700">
                                                {{ $key }}={{ is_bool($value) ? ($value ? 'true' : 'false') : $value }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="{{ route('dashboard.master.menu.edit', $menu) }}"
                                        class="text-green-600 hover:text-green-700" title="Edit Menu">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                            stroke-linecap="round" stroke-linejoin="round">
                                            <path
                                                d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z" />
                                            <path d="m15 5 4 4" />
                                        </svg>
                                    </a>

                                    <form action="{{ route('dashboard.master.menu.destroy', $menu) }}" method="POST"
                                        onsubmit="return confirm('Yakin ingin menghapus menu ini? Menu turunan juga akan ikut terhapus.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-500 hover:text-red-700 cursor-pointer"
                                            title="Hapus Menu">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                                stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M10 11v6" />
                                                <path d="M14 11v6" />
                                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />
                                                <path d="M3 6h18" />
                                                <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                Belum ada menu yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div class="text-xs text-gray-500">
                Menampilkan {{ $menus->firstItem() ?? 0 }} - {{ $menus->lastItem() ?? 0 }}
                dari {{ $menus->total() }} menu
            </div>
            <div>
                {{ $menus->links() }}
            </div>
        </div>
    </div>
@endsection
