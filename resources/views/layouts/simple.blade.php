<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $data['pageTitle'] ?? 'Absen' }} - Al-Khumasi</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/media/app/favicon-48x48.png') }}" sizes="48x48" />
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('assets/media/app/apple-touch-icon.png') }}" />
    {{-- CSS sendiri: halaman peserta tidak bergantung pada build Vite/Tailwind --}}
    <style>
        :root {
            --bg: #f4f7f5;
            --card: #ffffff;
            --ink: #14231d;
            --muted: #4d6058;
            --line: #d3e1da;
            --brand: #0e5a44;
            --brand-ink: #ffffff;
            --alt: #fbf6ea;
            --ok-bg: #dcf2e5;
            --ok-ink: #0b5530;
            --err-bg: #fde4e1;
            --err-ink: #8f2418;
        }

        * { box-sizing: border-box; }

        html, body { margin: 0; }

        body {
            background: var(--bg);
            color: var(--ink);
            font: 18px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            -webkit-text-size-adjust: 100%;
        }

        .wrap { max-width: 480px; margin: 0 auto; padding: 20px 16px 32px; }

        .head { margin-bottom: 18px; }
        .loc { font-size: 16px; color: var(--muted); margin: 0; }
        .hello { font-size: 22px; font-weight: 700; margin: 2px 0 0; }
        .date { font-size: 18px; margin: 4px 0 0; }

        .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 18px 16px; margin-bottom: 16px; }
        .card h2 { font-size: 20px; margin: 0 0 6px; }
        .card p { margin: 0; }

        .opts { display: grid; gap: 10px; }
        .sep { height: 1px; background: var(--line); margin: 6px 0; }

        .opt {
            display: flex; align-items: center; gap: 12px;
            width: 100%; min-height: 56px; padding: 12px 16px;
            font-family: inherit; font-size: 18px; font-weight: 600; line-height: 1.3; text-align: left;
            color: var(--ink); background: var(--card);
            border: 2px solid var(--line); border-radius: 14px; cursor: pointer;
            text-decoration: none;
        }
        .opt.alt { background: var(--alt); }
        .opt .tick { flex: 0 0 26px; height: 26px; border-radius: 50%; border: 2px solid var(--line); display: grid; place-items: center; font-size: 16px; color: transparent; }
        .opt[aria-pressed="true"] { background: var(--brand); border-color: var(--brand); color: var(--brand-ink); }
        .opt[aria-pressed="true"] .tick { border-color: var(--brand-ink); background: var(--brand-ink); color: var(--brand); }
        .opt:disabled { opacity: .6; cursor: progress; }
        .opt:focus-visible { outline: 3px solid #e2b23c; outline-offset: 2px; }

        .status { border-radius: 14px; padding: 14px 16px; margin-top: 14px; font-size: 18px; }
        .status[hidden] { display: none; }
        .status.ok { background: var(--ok-bg); color: var(--ok-ink); }
        .status.err { background: var(--err-bg); color: var(--err-ink); }
        .status strong { display: block; font-size: 20px; }

        .foot { display: flex; justify-content: space-between; gap: 12px; margin-top: 26px; font-size: 16px; }
        .foot a, .foot button { color: var(--muted); background: none; border: 0; padding: 10px 0; font: inherit; text-decoration: underline; cursor: pointer; }

        @media (prefers-color-scheme: dark) {
            :root { --bg: #0d1714; --card: #15231e; --ink: #e6efea; --muted: #a8bdb4; --line: #2a3f37; --alt: #231f14; --brand: #7fd3ac; --brand-ink: #0d1714; --ok-bg: #173a29; --ok-ink: #aee8c7; --err-bg: #43201b; --err-ink: #f6b2a8; }
        }
    </style>
    @stack('head')
</head>

<body>
    <main class="wrap">
        @yield('content')

        <nav class="foot" aria-label="Tautan lain">
            <a href="{{ url('/dashboard') }}">Lihat nilai tahsin saya</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Keluar</button>
            </form>
        </nav>
    </main>
    @stack('scripts')
</body>

</html>
