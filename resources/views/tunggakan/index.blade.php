<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Detail Tunggakan</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f5f7; margin: 0; display: grid; place-items: center; min-height: 100vh; }
        .card { background: #fff; padding: 28px 32px; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); width: 100%; max-width: 440px; }
        h1 { font-size: 20px; margin: 0 0 6px; }
        p.hint { color: #666; font-size: 14px; margin: 0 0 18px; }
        input[type=file] { width: 100%; padding: 10px; border: 1px dashed #aaa; border-radius: 8px; box-sizing: border-box; }
        button { margin-top: 16px; width: 100%; padding: 11px; border: 0; border-radius: 8px; background: #2563eb; color: #fff; font-size: 15px; cursor: pointer; }
        button:disabled { background: #93a8d8; cursor: wait; }
        .error { background: #fde8e8; color: #9b1c1c; padding: 10px 12px; border-radius: 8px; font-size: 14px; margin-bottom: 14px; }
    </style>
</head>
<body>
<div class="card">
    <h1>Detail Tunggakan</h1>
    <p class="hint">Unggah file tunggakan (.ods, .xlsx, .xls). Hasilnya berupa file Excel berisi sheet "Detail Tunggakan".</p>

    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('dashboard.tunggakan.detail') }}" enctype="multipart/form-data"
          onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Memproses...';setTimeout(function(){b.disabled=false;b.textContent='Proses & Unduh';},4000);">
        @csrf
        <input type="file" name="file" accept=".ods,.xlsx,.xls" required>
        <button type="submit">Proses &amp; Unduh</button>
    </form>
</div>
</body>
</html>
