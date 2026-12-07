@php
    /**
     * Shared, dependency-free shell for all error pages.
     * Expects: $code, $title, $message, $icon (raw inline SVG markup).
     * Intentionally standalone — no layouts.app, no DB calls, no JS — so it
     * still renders when the database is down or the app isn't fully booted.
     */
    $code    = $code ?? 'Error';
    $title   = $title ?? 'Something went wrong';
    $message = $message ?? 'An unexpected error occurred.';
    $icon    = $icon ?? '<path d="M12 22V12"/><path d="M12 12C12 8 9 5 4 5c0 5 3 7 8 7Z"/><path d="M12 14c0-4 3-7 8-7 0 5-3 7-8 7Z"/>';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#10b981">
    <title>{{ $code }} — {{ $title }} · {{ config('app.name', 'OmniBalance') }}</title>
    <style>
        :root {
            --bg-1: #ecfdf5;
            --bg-2: #d1fae5;
            --bg-3: #f0fdfa;
            --card: rgba(255, 255, 255, 0.72);
            --card-border: rgba(16, 185, 129, 0.18);
            --ink: #064e3b;
            --muted: #4b6358;
            --primary: #10b981;
            --primary-600: #059669;
            --ghost-border: #d1d5db;
            --ghost-ink: #374151;
            --ring: rgba(16, 185, 129, 0.35);
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg-1: #052e26;
                --bg-2: #042f2e;
                --bg-3: #0b1120;
                --card: rgba(17, 24, 39, 0.66);
                --card-border: rgba(16, 185, 129, 0.22);
                --ink: #ecfdf5;
                --muted: #9ca3af;
                --ghost-border: #374151;
                --ghost-ink: #e5e7eb;
            }
        }

        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            color: var(--ink);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, var(--bg-1) 0%, var(--bg-2) 45%, var(--bg-3) 100%);
        }

        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(60px);
            opacity: 0.55;
            z-index: 0;
            animation: float 14s ease-in-out infinite;
        }
        .blob.b1 { width: 360px; height: 360px; top: -90px; left: -80px; background: #6ee7b7; }
        .blob.b2 { width: 300px; height: 300px; bottom: -90px; right: -60px; background: #5eead4; animation-delay: -5s; }
        .blob.b3 { width: 220px; height: 220px; bottom: 40px; left: 18%; background: #a7f3d0; animation-delay: -9s; }
        @media (prefers-color-scheme: dark) {
            .blob { opacity: 0.28; }
        }

        .card {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 480px;
            text-align: center;
            padding: 48px 36px;
            border-radius: 28px;
            background: var(--card);
            border: 1px solid var(--card-border);
            box-shadow: 0 24px 60px -18px rgba(6, 78, 59, 0.35);
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
            animation: rise 0.7s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .badge {
            width: 84px;
            height: 84px;
            margin: 0 auto 22px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #34d399, #10b981);
            box-shadow: 0 12px 28px -8px var(--ring), inset 0 0 0 6px rgba(255,255,255,0.35);
            animation: float 6s ease-in-out infinite;
        }
        .badge svg { width: 42px; height: 42px; color: #fff; }

        .code {
            font-size: clamp(72px, 22vw, 120px);
            font-weight: 800;
            line-height: 0.9;
            letter-spacing: -0.04em;
            margin: 0;
            background: linear-gradient(135deg, #10b981, #0d9488 60%, #047857);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        h1 {
            margin: 14px 0 8px;
            font-size: 22px;
            font-weight: 700;
            color: var(--ink);
        }
        p {
            margin: 0 auto 28px;
            max-width: 340px;
            font-size: 15px;
            line-height: 1.6;
            color: var(--muted);
        }

        .actions {
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-width: 280px;
            margin: 0 auto;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 14px 20px;
            border-radius: 16px;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            transition: transform 0.15s ease, box-shadow 0.2s ease, background 0.2s ease, border-color 0.2s ease;
        }
        .btn:focus-visible { outline: none; box-shadow: 0 0 0 4px var(--ring); }
        .btn-primary {
            color: #fff;
            background: linear-gradient(135deg, var(--primary), var(--primary-600));
            box-shadow: 0 12px 24px -10px var(--ring);
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 18px 30px -12px var(--ring); }
        .btn-ghost {
            color: var(--ghost-ink);
            background: transparent;
            border: 2px solid var(--ghost-border);
        }
        .btn-ghost:hover { transform: translateY(-2px); border-color: var(--primary); color: var(--primary-600); }
        .btn svg { width: 18px; height: 18px; }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-14px); }
        }
        @keyframes rise {
            from { opacity: 0; transform: translateY(18px) scale(0.98); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }
        @media (prefers-reduced-motion: reduce) {
            .blob, .badge, .card { animation: none; }
            .btn:hover { transform: none; }
        }
    </style>
</head>
<body>
    <div class="blob b1"></div>
    <div class="blob b2"></div>
    <div class="blob b3"></div>

    <main class="card">
        <div class="badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                {!! $icon !!}
            </svg>
        </div>

        <p class="code">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>

        <div class="actions">
            <a class="btn btn-primary" href="{{ url('/') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/>
                </svg>
                Back to Home
            </a>
            <a class="btn btn-ghost" href="{{ url('/login') }}">Go to Login</a>
        </div>
    </main>
</body>
</html>
