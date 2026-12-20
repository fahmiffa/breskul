@extends('base.layout')
@section('title', $title)

@push('styles')
    <style>
        .ts-wrapper.tunggakan-student-select {
            width: 100%;
            font-size: 14px;
        }
        .ts-wrapper.tunggakan-student-select .ts-control {
            border-radius: 0.75rem;
            border: 1px solid #d1d5db;
            padding: 6px 10px;
            min-height: 38px;
            background-color: #ffffff;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        .ts-wrapper.tunggakan-student-select.focus .ts-control {
            border-color: #16a34a;
            box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.2);
        }
        .ts-dropdown.tunggakan-student-dropdown {
            font-size: 13px;
            z-index: 99999 !important;
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
        }
        .ts-dropdown.tunggakan-student-dropdown .option {
            padding: 8px 12px;
        }
        .ts-dropdown.tunggakan-student-dropdown .option.active {
            background-color: #f0fdf4 !important;
            color: #166534 !important;
        }
        .ts-dropdown.tunggakan-student-dropdown .option.selected {
            background-color: #dcfce7 !important;
            color: #15803d !important;
            font-weight: 600;
        }
    </style>
@endpush

@section('content')
    <div class="flex flex-col bg-white rounded-lg shadow-md p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 mb-4 border-b border-gray-200">
            <div>
                <h1 class="text-xl font-bold text-gray-800">Data Tunggakan</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Daftar tunggakan siswa yang tersimpan pada tabel <code>payment_ponpes</code>.
                </p>
            </div>
            <a href="{{ route('dashboard.tunggakan.create') }}"
                class="inline-flex items-center justify-center gap-1.5 cursor-pointer bg-green-500 text-xs hover:bg-green-700 text-white font-semibold py-2.5 px-4 rounded-2xl focus:outline-none focus:shadow-outline transition-colors">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                    <polyline points="17 8 12 3 7 8" />
                    <line x1="12" y1="3" x2="12" y2="15" />
                </svg>
                Tambah Data
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
            <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Jumlah Data</p>
                <p class="mt-1 text-lg font-bold text-gray-800">{{ number_format($totalRows, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl border border-green-100 bg-green-50/60 p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-green-600">Total Nominal</p>
                <p class="mt-1 text-lg font-bold text-green-700">
                    Rp {{ number_format((float) $totalNominal, 0, ',', '.') }}
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('dashboard.tunggakan.index') }}"
            class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-4">
            <div class="md:col-span-2">
                <select name="student_id" id="filter-student"
                    x-data
                    x-init="initTunggakanStudentFilter($el)"
                    data-placeholder="Cari nama siswa...">
                    <option value="">Semua Siswa</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}" @selected((string) $studentId === (string) $student->id)>
                            {{ $student->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <select name="type"
                class="border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm bg-white focus:outline-[#177245]">
                <option value="">Semua Type</option>
                @foreach ($types as $itemType)
                    <option value="{{ $itemType }}" @selected($type === $itemType)>{{ $itemType }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit"
                    class="cursor-pointer bg-green-500 text-xs hover:bg-green-700 text-white font-semibold py-2.5 px-4 rounded-2xl transition-colors">
                    Filter
                </button>
                <a href="{{ route('dashboard.tunggakan.index') }}"
                    class="cursor-pointer bg-gray-100 text-xs hover:bg-gray-200 text-gray-700 font-semibold py-2.5 px-4 rounded-2xl transition-colors">
                    Reset
                </a>
            </div>
        </form>

        <div class="overflow-x-auto border border-gray-200 rounded-xl">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-green-500 text-left text-white">
                    <tr>
                        <th class="px-4 py-2.5 font-semibold w-12 text-center">No</th>
                        <th class="px-4 py-2.5 font-semibold">Nama Siswa</th>
                        <th class="px-4 py-2.5 font-semibold text-right">Nominal</th>
                        <th class="px-4 py-2.5 font-semibold">Type</th>
                        <th class="px-4 py-2.5 font-semibold">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                    @forelse ($items as $item)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-4 py-3 text-center text-xs text-gray-500">
                                {{ $items->firstItem() + $loop->index }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-800">
                                    {{ $item->student->name ?? '-' }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-800 whitespace-nowrap">
                                Rp {{ number_format((float) $item->nominal, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($item->type)
                                    <span
                                        class="inline-block rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-semibold text-green-700">
                                        {{ $item->type }}
                                    </span>
                                @else
                                    <span class="text-xs text-gray-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ $item->keterangan ?: '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                Belum ada data tunggakan.
                                <a href="{{ route('dashboard.tunggakan.create') }}"
                                    class="text-green-600 underline font-semibold">Tambah data</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div class="text-xs text-gray-500">
                Menampilkan {{ $items->firstItem() ?? 0 }} - {{ $items->lastItem() ?? 0 }}
                dari {{ $items->total() }} data
            </div>
            <div>
                {{ $items->links() }}
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function initTunggakanStudentFilter(el) {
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
                    create: false,
                    allowEmptyOption: true,
                    maxOptions: null,
                    placeholder: 'Cari nama siswa...',
                    dropdownClass: 'ts-dropdown tunggakan-student-dropdown',
                });

                el.closest('.ts-wrapper')?.classList.add('tunggakan-student-select');
            }

            setup();
        }
    </script>
@endpush
