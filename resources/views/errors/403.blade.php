{{-- Akses ditolak: alasan dari abort(403, '…') dan jalan kembali. Mandiri (tanpa layout) karena dapat muncul di halaman mana pun. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Akses ditolak — AMS</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; box-sizing: border-box; background: #eef4f2; color: #1f2937; font: 15px/1.6 'Nunito Sans', 'Segoe UI', Arial, sans-serif; }
        main { max-width: 30rem; padding: 2.2rem 2rem; border-radius: 1.1rem; background: #fff; border-top: 5px solid #005b4f; box-shadow: 0 18px 45px -18px rgba(0, 60, 50, .35); text-align: center; }
        svg { width: 3rem; height: 3rem; color: #005b4f; }
        h1 { margin: .7rem 0 .3rem; font-size: 1.25rem; font-weight: 800; }
        p { margin: 0 0 1.4rem; color: #4b5563; }
        a { display: inline-block; margin: .2rem; padding: .55rem 1.1rem; border-radius: .6rem; font-weight: 700; font-size: 13.5px; text-decoration: none; color: #005b4f; border: 1px solid #cfdcd8; }
        a.is-primary { background: #005b4f; border-color: #005b4f; color: #fff; }
    </style>
</head>
<body>
    <main>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        <h1>Akses ditolak</h1>
        <p>{{ $exception->getMessage() && $exception->getMessage() !== 'This action is unauthorized.' ? $exception->getMessage() : 'Anda tidak memiliki akses ke halaman ini.' }}</p>
        <a class="is-primary" href="{{ url('/dashboard') }}">Ke Dashboard</a>
        <a href="javascript:history.back()">Kembali</a>
    </main>
</body>
</html>
