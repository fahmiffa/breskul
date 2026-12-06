@extends('base.layout')
@section('title', $title)
@push('styles')
<style>
    [x-cloak] {
        display: none !important;
    }
</style>
@endpush
@section('content')
<div class="flex flex-col bg-white rounded-lg shadow-md p-6" x-data="verificationPayment('{{ $defaultMonth }}', '{{ $defaultYear }}')">
    <!-- Filter Bar -->
    <div class="mb-4 flex flex-col md:flex-row justify-between items-stretch md:items-center gap-3">
        <div class="flex flex-wrap items-center gap-2 w-full md:w-5/6">
            <!-- Search Input -->
            <div class="w-full sm:w-52">
                <input type="text" x-model="search" @input="handleSearch()" placeholder="Cari {{ config('app.school_mode') ? 'NIS' : 'NIM' }} atau Nama..."
                    class="w-full border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]" />
            </div>

            <!-- Filter Kelas / Prodi -->
            <div class="w-full sm:w-40">
                <select x-model="selectedKelas" @change="handleFilterChange()"
                    class="w-full border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]">
                    <option value="">Semua {{ config('app.school_mode') ? 'Kelas' : 'Prodi' }}</option>
                    @foreach($classes as $kelas)
                    <option value="{{ $kelas->name }}">{{ $kelas->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Filter Pembayaran -->
            <div class="w-full sm:w-44">
                <select x-model="selectedPayment" @change="handleFilterChange()"
                    class="w-full border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]">
                    <option value="">Semua Pembayaran</option>
                    @foreach($payments as $payment)
                    <option value="{{ $payment->id }}">{{ $payment->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Filter Bulan (Dropdown Select) -->
            <div class="w-full sm:w-36">
                <select x-model="selectedMonth" @change="handleFilterChange()"
                    class="w-full border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]">
                    <option value="">Semua Bulan</option>
                    @foreach($months as $num => $label)
                    <option value="{{ $num }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Filter Tahun (Dropdown Select) -->
            <div class="w-full sm:w-32">
                <select x-model="selectedYear" @change="handleFilterChange()"
                    class="w-full border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]">
                    <option value="">Semua Tahun</option>
                    @foreach($years as $yr)
                    <option value="{{ $yr }}">{{ $yr }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Filter Status Tagihan -->
            <div class="w-full sm:w-40">
                <select x-model="billFilter" @change="handleFilterChange()"
                    class="w-full border border-gray-300 ring-0 rounded-xl px-3 py-2 text-sm focus:outline-[#177245]">
                    <option value="">Semua Siswa</option>
                    <option value="has_bill">Punya Tagihan</option>
                    <option value="unpaid">Belum Lunas</option>
                    <option value="paid">Sudah Lunas</option>
                </select>
            </div>

            <!-- Per Page -->
            <div class="w-auto">
                <select x-model="perPage" @change="handleFilterChange()"
                    class="border border-gray-300 ring-0 rounded-xl px-2.5 py-2 text-sm focus:outline-[#177245]">
                    <option value="10">10 data</option>
                    <option value="25">25 data</option>
                    <option value="50">50 data</option>
                    <option value="100">100 data</option>
                </select>
            </div>
        </div>

        <div class="flex justify-end">
            <button @click="openAssignModal()" :disabled="selectedItems.length === 0"
                class="cursor-pointer bg-blue-500 text-xs hover:bg-blue-700 text-white font-semibold py-2.5 px-4 rounded-2xl focus:outline-none focus:shadow-outline disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap shadow-sm">
                + Tambah Pembayaran
            </button>
        </div>
    </div>

    <!-- Action & Selection Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div class="flex items-center gap-3">
            <button @click="selectAll()" :disabled="rows.length === 0"
                class="cursor-pointer bg-blue-500 text-xs hover:bg-blue-700 text-white font-semibold py-2 px-3 rounded-2xl focus:outline-none focus:shadow-outline disabled:opacity-50 disabled:cursor-not-allowed">
                <span x-text="isAllSelected() ? 'Batalkan Semua' : 'Pilih Semua'"></span>
            </button>
            <div class="text-sm font-medium text-red-500">
                {{ config('app.school_mode') ? 'Murid' : 'Mahasiswa' }} Terpilih : <span x-text="selectedItems.length" class="font-bold"></span>
            </div>
        </div>

        <div class="flex items-center gap-2" x-show="isLoading" x-cloak>
            <svg class="animate-spin h-4 w-4 text-green-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            <span class="text-xs text-gray-500">Memuat data...</span>
        </div>
    </div>

    <!-- Server-Side DataTable -->
    <div class="overflow-x-auto relative">
        <table class="min-w-full bg-white border border-gray-200 text-sm">
            <thead>
                <tr class="bg-green-500 text-left text-white select-none">
                    <th class="px-4 py-2.5 w-12 text-center">Opsi</th>
                    <th @click="sortBy('nis')" class="cursor-pointer px-4 py-2.5 hover:bg-green-600 transition">
                        <div class="flex items-center gap-1">
                            <span>{{ config('app.school_mode') ? 'NIS' : 'NIM' }}</span>
                            <span class="text-[10px]" x-show="sortColumn === 'nis'" x-text="sortAsc ? '▲' : '▼'"></span>
                        </div>
                    </th>
                    <th @click="sortBy('name')" class="cursor-pointer px-4 py-2.5 hover:bg-green-600 transition">
                        <div class="flex items-center gap-1">
                            <span>Nama</span>
                            <span class="text-[10px]" x-show="sortColumn === 'name'" x-text="sortAsc ? '▲' : '▼'"></span>
                        </div>
                    </th>
                    <th class="px-4 py-2.5">{{ config('app.school_mode') ? 'Kelas' : 'Prodi' }}</th>
                    <th class="px-4 py-2.5">Data Tagihan & Pembayaran</th>
                </tr>
            </thead>
            <tbody class="relative">
                <template x-for="(row, index) in rows" :key="row.id">
                    <tr class="border-t border-gray-200 hover:bg-gray-50 transition">
                        <td class="px-4 py-2 text-center">
                            <input type="checkbox" :checked="selectedItems.includes(row.head)"
                                @change="toggleItem(row.head, $event)" :value="row.head" class="rounded cursor-pointer">
                        </td>
                        <td class="px-4 py-2 font-mono text-xs text-gray-700" x-text="row.nis"></td>
                        <td class="px-4 py-2 font-medium text-gray-800" x-text="row.name"></td>
                        <td class="px-4 py-2 text-gray-600" x-text="row.kelas || '-'"></td>
                        <td class="px-4 py-2">
                            <div class="flex flex-col gap-1.5">
                                <template x-for="(val, bIndex) in (row.bill || [])" :key="bIndex">
                                    <div class="flex flex-wrap items-center gap-2 bg-gray-50 border border-gray-200 px-2.5 py-1 rounded-lg">
                                        <span class="text-xs font-semibold text-gray-800" x-text="val.name"></span>
                                        <template x-if="val.date">
                                            <span class="text-[10px] text-gray-500 bg-gray-200/70 px-1.5 py-0.5 rounded" x-text="val.date"></span>
                                        </template>
                                        <span class="text-xs font-medium text-gray-700" x-text="'Rp ' + (val.nominal || '0')"></span>
                                        <template x-if="val.adjustment_count > 0">
                                            <span class="text-[10px] font-medium px-1.5 py-0.5 rounded"
                                                :class="val.adjustment_total < 0 ? 'bg-blue-100 text-blue-700' : (val.adjustment_total > 0 ? 'bg-rose-100 text-rose-700' : 'bg-gray-100 text-gray-600')"
                                                x-text="'Penyesuaian: ' + val.adjustment_total_display"
                                                :title="'Tagihan awal: Rp ' + (val.base_nominal || '0')"></span>
                                        </template>
                                        <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded"
                                            :class="val.status === 'Lunas' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'"
                                            x-text="val.status"></span>
                                        <template x-if="val.status === 'Tagihan'">
                                            <div class="flex items-center gap-1.5">
                                                <button @click="verifyBill(val.bill)"
                                                    class="bg-green-600 hover:bg-green-700 text-white text-[10px] font-medium px-2 py-0.5 rounded shadow-sm cursor-pointer transition">
                                                    Verifikasi
                                                </button>
                                                <button @click="openAdjustmentModal(val)"
                                                    class="bg-amber-500 hover:bg-amber-600 text-white text-[10px] font-medium px-2 py-0.5 rounded shadow-sm cursor-pointer transition">
                                                    Biaya Penyesuaian
                                                </button>
                                            </div>
                                        </template>
                                        <template x-if="val.status !== 'Tagihan' && val.adjustment_count > 0">
                                            <button @click="openAdjustmentModal(val)"
                                                class="bg-gray-500 hover:bg-gray-600 text-white text-[10px] font-medium px-2 py-0.5 rounded shadow-sm cursor-pointer transition">
                                                Biaya Penyesuaian
                                            </button>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="!row.bill || row.bill.length === 0">
                                    <span class="text-xs text-gray-400 italic">Belum ada tagihan di bulan ini</span>
                                </template>
                            </div>
                        </td>
                    </tr>
                </template>
                <tr x-show="rows.length === 0 && !isLoading">
                    <td colspan="5" class="text-center py-6 text-gray-400">Tidak ada data ditemukan.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Server-Side Pagination Controls -->
    <div class="flex flex-col sm:flex-row justify-between items-center mt-4 gap-2 text-sm text-gray-600">
        <div>
            Menampilkan <span class="font-semibold text-gray-800" x-text="from"></span> sampai <span class="font-semibold text-gray-800" x-text="to"></span> dari <span class="font-semibold text-gray-800" x-text="totalRows"></span> data
        </div>

        <div class="flex items-center gap-2">
            <button @click="prevPage()" :disabled="currentPage === 1 || isLoading"
                class="px-3 py-1.5 text-xs text-white font-medium rounded-xl bg-green-500 hover:bg-green-600 disabled:opacity-40 disabled:cursor-not-allowed transition">
                Prev
            </button>

            <span class="text-xs">Halaman <span class="font-bold" x-text="currentPage"></span> dari <span class="font-bold" x-text="totalPages"></span></span>

            <button @click="nextPage()" :disabled="currentPage >= totalPages || isLoading"
                class="px-3 py-1.5 text-xs text-white font-medium rounded-xl bg-green-500 hover:bg-green-600 disabled:opacity-40 disabled:cursor-not-allowed transition">
                Next
            </button>
        </div>
    </div>

    <!-- Modal Tambah Pembayaran -->
    <div x-show="showTambahKelas" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
        x-transition>
        <div class="bg-white rounded-xl shadow-xl p-6 w-full max-w-lg max-h-[90vh] overflow-y-auto"
            @click.away="closeAssignModal()">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-800">
                    Tambah Bayar untuk <span class="text-green-600" x-text="selectedItems.length"></span> {{ config('app.school_mode') ? 'Murid' : 'Mahasiswa' }}
                </h2>
                <button type="button" @click="closeAssignModal()"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">&times;</button>
            </div>

            <form @submit.prevent="assignPay" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Pilih Pembayaran</label>
                    <select x-model="selectedClass" x-ref="assignPaymentSelect" required
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                        <option value="" data-nominal="0">-- Pilih Pembayaran --</option>
                        @foreach ($payments as $item)
                        <option value="{{ $item->id }}" data-nominal="{{ $item->nominal }}">{{ $item->name }} (Rp {{ number_format($item->nominal, 0, ',', '.') }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="block text-sm font-medium text-gray-700">
                            Tanggal Tagihan <span class="text-xs font-normal text-gray-400">(Opsional / default kosong)</span>
                        </label>
                        <template x-if="assignDate">
                            <button type="button" @click="assignDate = ''"
                                class="text-xs text-gray-500 hover:text-gray-700 underline cursor-pointer">
                                Reset
                            </button>
                        </template>
                    </div>
                    <input type="date" x-model="assignDate"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500" />
                    <p class="text-[11px] text-gray-400 mt-1">Jika diisi, akan mengisi kolom <code>created_at</code> pada tagihan (bill). Kosongkan untuk tanggal hari ini.</p>
                </div>

                <!-- Checklist Biaya Penyesuaian -->
                <div class="pt-1">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="useAdjustmentOnAssign"
                            class="rounded text-green-600 focus:ring-green-500 cursor-pointer" />
                        <span class="text-sm font-medium text-gray-700">Tambahkan Biaya Penyesuaian</span>
                    </label>
                </div>

                <!-- Form Biaya Penyesuaian (Muncul jika checklist aktif) -->
                <div x-show="useAdjustmentOnAssign" x-transition
                    class="border border-amber-200 bg-amber-50/40 rounded-xl p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-800 uppercase tracking-wide">Daftar Biaya Penyesuaian</span>
                        <button type="button" @click="addAssignAdjustmentRow()"
                            class="text-xs font-semibold text-green-700 hover:text-green-800 cursor-pointer">
                            + Tambah Baris
                        </button>
                    </div>

                    <div class="space-y-2.5">
                        <template x-for="(adj, idx) in assignAdjustments" :key="idx">
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-start bg-white border border-gray-200 rounded-lg p-2.5">
                                <div class="sm:col-span-6">
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Catatan (Note)</label>
                                    <input type="text" x-model="adj.note" :required="useAdjustmentOnAssign" maxlength="255"
                                        placeholder="Contoh: Potongan / Denda"
                                        class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-green-500" />
                                </div>
                                <div class="sm:col-span-4">
                                    <label class="block text-[11px] font-medium text-gray-600 mb-1">Nominal (+/-)</label>
                                    <input type="number" step="any" x-model="adj.nominal" :required="useAdjustmentOnAssign"
                                        placeholder="-50000 / 25000"
                                        class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-green-500" />
                                </div>
                                <div class="sm:col-span-2 flex sm:justify-end sm:pt-5">
                                    <button type="button" @click="removeAssignAdjustmentRow(idx)"
                                        :disabled="assignAdjustments.length <= 1"
                                        class="px-2 py-1.5 text-[11px] font-medium text-red-600 hover:text-red-700 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <p class="text-[11px] text-gray-500">Gunakan tanda minus (-) untuk pengurangan atau angka positif untuk penambahan.</p>

                    <div class="grid grid-cols-3 gap-2 bg-white border border-gray-200 rounded-lg p-2.5 text-xs">
                        <div>
                            <span class="text-gray-400 block text-[11px]">Nominal Awal</span>
                            <span class="font-semibold text-gray-800" x-text="formatCurrency(getSelectedPaymentNominal())"></span>
                        </div>
                        <div>
                            <span class="text-gray-400 block text-[11px]">Penyesuaian</span>
                            <span class="font-semibold"
                                :class="getAssignAdjustmentTotal() < 0 ? 'text-blue-600' : (getAssignAdjustmentTotal() > 0 ? 'text-rose-600' : 'text-gray-700')"
                                x-text="formatSignedCurrency(getAssignAdjustmentTotal())"></span>
                        </div>
                        <div>
                            <span class="text-gray-400 block text-[11px]">Estimasi Total</span>
                            <span class="font-bold text-green-700"
                                x-text="formatCurrency(Math.max(0, getSelectedPaymentNominal() + getAssignAdjustmentTotal()))"></span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="closeAssignModal()"
                        class="px-4 py-2 text-sm bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition cursor-pointer" :disabled="isLoading">
                        Batal
                    </button>

                    <button type="submit" class="px-4 py-2 text-sm bg-green-600 text-white font-semibold rounded-lg hover:bg-green-700 disabled:opacity-50 transition cursor-pointer"
                        :disabled="isLoading || !selectedClass">
                        <span x-show="!isLoading">Simpan</span>
                        <span x-show="isLoading">Memproses...</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal CRUD Biaya Penyesuaian -->
    <div x-show="showAdjustmentModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4"
        x-transition>
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden"
            @click.away="closeAdjustmentModal()">
            <!-- Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800">Biaya Penyesuaian Tagihan</h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        <span class="font-medium text-gray-700" x-text="activeBillInfo.student_name"></span>
                        &middot;
                        <span x-text="activeBillInfo.payment_name"></span>
                    </p>
                </div>
                <button type="button" @click="closeAdjustmentModal()"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none cursor-pointer">&times;</button>
            </div>

            <!-- Body -->
            <div class="p-6 overflow-y-auto space-y-5">
                <!-- Ringkasan Tagihan -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-gray-50 border border-gray-200 rounded-xl p-3.5 text-xs">
                    <div>
                        <span class="text-gray-500 block">Nominal Awal</span>
                        <span class="text-sm font-semibold text-gray-800" x-text="formatCurrency(activeBillInfo.base_nominal)"></span>
                    </div>
                    <div>
                        <span class="text-gray-500 block">Total Penyesuaian</span>
                        <span class="text-sm font-semibold"
                            :class="activeBillInfo.adjustment_total < 0 ? 'text-blue-600' : (activeBillInfo.adjustment_total > 0 ? 'text-rose-600' : 'text-gray-700')"
                            x-text="formatSignedCurrency(activeBillInfo.adjustment_total)"></span>
                    </div>
                    <div>
                        <span class="text-gray-500 block">Total Tagihan Akhir</span>
                        <span class="text-sm font-bold text-green-700" x-text="formatCurrency(activeBillInfo.total_nominal)"></span>
                    </div>
                </div>

                <!-- Notice Lunas -->
                <template x-if="activeBillInfo.status === 1">
                    <div class="bg-green-50 border border-green-200 text-green-700 text-xs rounded-lg px-3.5 py-2.5">
                        Tagihan ini sudah <strong>Lunas</strong>. Daftar biaya penyesuaian hanya dapat dilihat.
                    </div>
                </template>

                <!-- Form Tambah / Edit -->
                <template x-if="activeBillInfo.status !== 1">
                    <form @submit.prevent="saveAdjustment()" class="border border-gray-200 rounded-xl p-4 space-y-3 bg-white">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-gray-800"
                                x-text="adjustmentForm.id ? 'Edit Biaya Penyesuaian' : 'Tambah Biaya Penyesuaian'"></h3>
                            <template x-if="adjustmentForm.id">
                                <button type="button" @click="resetAdjustmentForm()"
                                    class="text-xs text-gray-500 hover:text-gray-700 underline cursor-pointer">
                                    Batal Edit
                                </button>
                            </template>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Catatan (Note)</label>
                                <input type="text" x-model="adjustmentForm.note" required maxlength="255"
                                    placeholder="Contoh: Potongan beasiswa / Denda"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Nominal (+/-)</label>
                                <input type="number" step="any" x-model="adjustmentForm.nominal" required
                                    placeholder="Contoh: -50000 atau 25000"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-500" />
                                <p class="text-[11px] text-gray-400 mt-1">Gunakan tanda minus (-) untuk pengurangan atau angka positif untuk penambahan.</p>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" :disabled="adjustmentSaving"
                                class="px-4 py-2 text-xs font-semibold rounded-lg text-white bg-green-600 hover:bg-green-700 disabled:opacity-50 cursor-pointer transition">
                                <span x-show="!adjustmentSaving" x-text="adjustmentForm.id ? 'Simpan Perubahan' : '+ Tambah Penyesuaian'"></span>
                                <span x-show="adjustmentSaving">Menyimpan...</span>
                            </button>
                        </div>
                    </form>
                </template>

                <!-- Tabel Daftar Penyesuaian -->
                <div class="border border-gray-200 rounded-xl overflow-hidden">
                    <table class="min-w-full bg-white text-xs">
                        <thead>
                            <tr class="bg-gray-100 text-gray-700 text-left">
                                <th class="px-3 py-2.5 font-semibold w-10 text-center">No</th>
                                <th class="px-3 py-2.5 font-semibold">Catatan</th>
                                <th class="px-3 py-2.5 font-semibold text-right">Nominal</th>
                                <th class="px-3 py-2.5 font-semibold text-center w-32" x-show="activeBillInfo.status !== 1">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-if="adjustmentLoading">
                                <tr>
                                    <td colspan="4" class="text-center py-6 text-gray-400">Memuat data penyesuaian...</td>
                                </tr>
                            </template>
                            <template x-if="!adjustmentLoading && adjustments.length === 0">
                                <tr>
                                    <td colspan="4" class="text-center py-6 text-gray-400 italic">Belum ada biaya penyesuaian.</td>
                                </tr>
                            </template>
                            <template x-if="!adjustmentLoading && adjustments.length > 0">
                                <template x-for="(item, idx) in adjustments" :key="item.id">
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2.5 text-center text-gray-500" x-text="idx + 1"></td>
                                        <td class="px-3 py-2.5 text-gray-800" x-text="item.note"></td>
                                        <td class="px-3 py-2.5 text-right font-semibold"
                                            :class="Number(item.nominal) < 0 ? 'text-blue-600' : 'text-rose-600'"
                                            x-text="formatSignedCurrency(item.nominal)"></td>
                                        <td class="px-3 py-2.5 text-center" x-show="activeBillInfo.status !== 1">
                                            <div class="flex items-center justify-center gap-1.5">
                                                <button type="button" @click="editAdjustment(item)"
                                                    class="bg-blue-500 hover:bg-blue-600 text-white text-[10px] font-medium px-2 py-1 rounded cursor-pointer transition">
                                                    Edit
                                                </button>
                                                <button type="button" @click="deleteAdjustment(item)"
                                                    class="bg-red-500 hover:bg-red-600 text-white text-[10px] font-medium px-2 py-1 rounded cursor-pointer transition">
                                                    Hapus
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-3 border-t border-gray-200 flex justify-end bg-gray-50">
                <button type="button" @click="closeAdjustmentModal()"
                    class="px-4 py-2 text-xs font-semibold bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 cursor-pointer transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>

</div>
@endsection