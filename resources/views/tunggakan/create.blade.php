@extends('base.layout')
@section('title', $title)

@section('content')
    <div class="max-w-2xl mx-auto">
        <div class="bg-white rounded-xl shadow-md p-6 sm:p-8">
            <div class="flex items-center justify-between pb-4 mb-6 border-b border-gray-100">
                <div>
                    <h1 class="text-xl font-bold text-gray-800">Tambah Data Tunggakan</h1>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Upload file tunggakan (.ods, .xlsx, .xls) untuk menambahkan data ke tabel
                        <code>payment_ponpes</code>.
                    </p>
                </div>
                <a href="{{ route('dashboard.tunggakan.index') }}"
                    class="bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold py-2 px-3 rounded-xl transition flex items-center gap-1">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Kembali
                </a>
            </div>

            @if ($errors->any())
                <div class="mb-5 p-4 bg-red-50 border border-red-200 rounded-xl text-xs text-red-700 flex items-start gap-2.5">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        class="text-red-500 shrink-0 mt-0.5">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <div class="flex-1">
                        <p class="font-bold">Gagal Menambahkan Data</p>
                        @foreach ($errors->all() as $error)
                            <p class="mt-0.5">{{ $error }}</p>
                        @endforeach
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('dashboard.tunggakan.store') }}" enctype="multipart/form-data"
                class="space-y-5">
                @csrf

                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase mb-2">
                        File Tunggakan (.ods, .xlsx, .xls)
                    </label>
                    <div class="border-2 border-dashed border-gray-300 rounded-xl p-8 text-center hover:border-green-400 transition">
                        <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                            class="mx-auto text-gray-400 mb-3">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        <input type="file" name="file" accept=".ods,.xlsx,.xls" required
                            class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-green-50 file:text-green-700 hover:file:bg-green-100 cursor-pointer" />
                        <p class="text-xs text-gray-400 mt-2">
                            Kolom yang dibutuhkan: <code>Nama Di Pondok</code>, kolom SPP/pembayaran, dan
                            <code>TunggakanNon-SPP</code>. Nama siswa akan dicocokkan otomatis dengan data siswa.
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-3 p-4 bg-amber-50 rounded-xl border border-amber-200">
                    <input type="checkbox" id="fresh" name="fresh" value="1" @checked(old('fresh'))
                        class="mt-1 w-4 h-4 text-amber-600 rounded border-gray-300 focus:ring-amber-500" />
                    <label for="fresh" class="text-xs text-gray-700 cursor-pointer">
                        <span class="font-semibold block text-amber-800">Hapus Data Lama Sebelum Import</span>
                        Centang opsi ini jika ingin mengosongkan seluruh data tunggakan yang ada di database sebelum
                        menambahkan data dari file yang diupload.
                    </label>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                    <a href="{{ route('dashboard.tunggakan.index') }}"
                        class="bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold py-2.5 px-5 rounded-xl transition">
                        Batal
                    </a>
                    <button type="submit"
                        class="bg-green-500 hover:bg-green-700 text-white text-xs font-semibold py-2.5 px-6 rounded-xl transition shadow flex items-center gap-1.5 cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                            <polyline points="17 8 12 3 7 8"></polyline>
                            <line x1="12" y1="3" x2="12" y2="15"></line>
                        </svg>
                        Upload &amp; Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
