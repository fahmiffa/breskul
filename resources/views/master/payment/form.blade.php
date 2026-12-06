@extends('base.layout')
@section('title', $action)
@section('content')
    <div class="flex flex-col bg-white rounded-lg shadow-md p-6">
        <div class="font-semibold mb-3 text-xl">{{ $action }}</div>
        <form method="POST"
            action="{{ isset($items) ? route('dashboard.master.pembayaran.update', ['pembayaran' => $items->id]) : route('dashboard.master.pembayaran.store') }}"
            class="grid grid-cols-1">
            @isset($items)
                @method('PUT')
            @endisset
            @csrf
            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-semibold mb-2">Nama</label>
                <div class="relative">
                    <input type="text" name="name" value="{{ old('name', $items->name ?? '') }}"
                        class="border border-gray-300  ring-0 rounded-xl px-3 py-2 w-full md:w-1/2 focus:outline-[#177245]">
                </div>
                @error('name')
                    <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                @enderror
            </div>

            <div class="mb-4" x-data="currencyInput('{{ old('nominal',isset($items) ? $items->nominal : "") }}')">
                <label class="block text-gray-700 text-sm font-semibold mb-2">Nominal</label>
                <div class="relative">
                    <input type="text" x-model="display" @input="formatInput"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full md:w-1/2 focus:outline-[#177245]">
                    <input type="hidden" name="nominal" :value="raw">
                </div>
                @error('nominal')
                    <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                @enderror
            </div>

            <div class="mb-4">
                <label class="block text-gray-700 text-sm font-semibold mb-2">Tanggal Jatuh Tempo</label>
                <div class="relative">
                    <input type="date" name="jatuh_tempo"
                        value="{{ old('jatuh_tempo', isset($items) && $items->jatuh_tempo ? \Carbon\Carbon::parse($items->jatuh_tempo)->format('Y-m-d') : '') }}"
                        class="border border-gray-300 ring-0 rounded-xl px-3 py-2 w-full md:w-1/2 focus:outline-[#177245]">
                </div>
                <p class="text-gray-500 text-xs mt-1">
                    Batas pembayaran untuk otomatis potong saldo jika melewati jatuh tempo. Jika opsi <strong>Auto Renew</strong> aktif, tanggal (hari) ini akan otomatis dijadikan batas jatuh tempo di setiap bulannya (contoh: tanggal 10 setiap bulan).
                </p>
                @error('jatuh_tempo')
                    <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                @enderror
            </div>

            <div class="mb-5">
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" name="auto_renew" value="1"
                        {{ old('auto_renew', $items->auto_renew ?? false) ? 'checked' : '' }}
                        class="rounded border-gray-300 text-green-600 focus:ring-green-500 w-4 h-4 cursor-pointer">
                    <span class="text-gray-700 text-sm font-semibold">Generate otomatis perbulan (Auto Renew)</span>
                </label>
                <p class="text-gray-500 text-xs mt-1">Centang opsi ini jika pembayaran ini digenerate secara otomatis setiap bulan.</p>
            </div>

            <div class="mb-5">
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="hidden" name="spp" value="0">
                    <input type="checkbox" name="spp" value="1"
                        {{ old('spp', $items->spp ?? false) ? 'checked' : '' }}
                        class="rounded border-gray-300 text-green-600 focus:ring-green-500 w-4 h-4 cursor-pointer">
                    <span class="text-gray-700 text-sm font-semibold">SPP</span>
                </label>
                <p class="text-gray-500 text-xs mt-1">Centang opsi ini jika pembayaran termasuk kategori SPP.</p>
                @error('spp')
                    <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                @enderror
            </div>
            <div class="flex items-center">
                <button type="submit"
                    class="cursor-pointer bg-green-500 text-sm hover:bg-green-700 text-white font-bold py-2 px-3 rounded-2xl focus:outline-none focus:shadow-outline">
                    Simpan
                </button>
            </div>
        </form>
    </div>
@endsection
