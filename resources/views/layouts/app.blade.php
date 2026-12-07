<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ \App\Models\Setting::get('app_name', __('messages.app_name')) }}</title>
    
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#10b981">
    
    @vite(['assets/css/app.css', 'assets/js/app.js'])


    {{-- Dark-mode compatibility patch for updater/cache-bypass pages.
         Some new Tailwind opacity utilities may not exist in an already-built
         Vite CSS bundle after a browser ZIP update, so these rules guarantee
         readable dark surfaces without requiring npm build on shared hosting. --}}
    <style nonce="{{ $cspNonce }}">
        html.dark .dark\:bg-gray-900\/20 { background-color: rgb(17 24 39 / 0.20) !important; }
        html.dark .dark\:bg-gray-900\/30 { background-color: rgb(17 24 39 / 0.30) !important; }
        html.dark .dark\:bg-gray-900\/40 { background-color: rgb(17 24 39 / 0.40) !important; }
        html.dark .dark\:bg-emerald-900\/10 { background-color: rgb(6 78 59 / 0.10) !important; }
        html.dark .dark\:bg-sky-900\/20 { background-color: rgb(12 74 110 / 0.20) !important; }
        html.dark .dark\:bg-primary { background-color: #10b981 !important; }
        html.dark .dark\:border-amber-700 { border-color: #b45309 !important; }
        html.dark .dark\:border-sky-700 { border-color: #0369a1 !important; }
        html.dark .dark\:text-blue-200 { color: #bfdbfe !important; }
        html.dark .dark\:text-sky-300 { color: #7dd3fc !important; }
        html.dark textarea,
        html.dark input:not([type="checkbox"]):not([type="radio"]):not([type="file"]),
        html.dark select {
            color: #f8fafc;
            background-color: rgb(17 24 39 / 0.55);
            border-color: #4b5563;
        }
        html.dark textarea::placeholder,
        html.dark input::placeholder {
            color: #94a3b8;
            opacity: 1;
        }
        html.dark code {
            color: #cbd5e1;
        }
        .min-w-0 {
            min-width: 0;
        }
        input[type="time"] {
            min-width: 0;
            max-width: 100%;
        }
    </style>
    
    {{-- Self-hosted SweetAlert2 v11.26.25 (was the jsdelivr CDN). Served from /assets
         as a static file and cached by the service worker, so confirm dialogs work
         fully OFFLINE in the installed PWA. Same-origin, so it needs no SRI/crossorigin
         and is covered by the CSP 'self' source. --}}
    <script src="{{ asset('assets/vendor/sweetalert2.all.min.js') }}"></script>

    {{-- M1 fix: nonce allows this inline script without needing 'unsafe-inline' in CSP --}}
    <script nonce="{{ $cspNonce }}">
        if (localStorage.getItem('color-theme') === 'dark' || (!('color-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
</head>
<body class="bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 antialiased pb-20 selection:bg-primary selection:text-white">

    <header class="bg-white dark:bg-gray-800 shadow-sm sticky top-0 z-50">
        <div class="max-w-md mx-auto px-4 py-3 flex justify-between items-center">
            <h1 class="text-xl font-bold text-primary truncate max-w-[150px]">
                {{ \App\Models\Setting::get('app_name', __('messages.app_name')) }}
            </h1>
            
            <div class="flex items-center space-x-2">
                <button id="install-app-btn" class="hidden text-xs font-bold bg-primary text-white px-3 py-1.5 rounded-lg shadow-sm transition-all hover:bg-emerald-600">
                    Install App
                </button>

                {{-- L9 fix: POST+CSRF prevents cross-site locale injection via crafted link --}}
                <form method="POST" action="{{ route('lang.switch') }}" class="inline m-0 p-0">
                    @csrf
                    <input type="hidden" name="locale" value="{{ app()->getLocale() === 'bn' ? 'en' : 'bn' }}">
                    <button type="submit" class="text-xs font-bold bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 px-2 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 cursor-pointer">
                        {{ app()->getLocale() === 'bn' ? 'EN' : 'BN' }}
                    </button>
                </form>
                
                <button id="theme-toggle" class="text-gray-500 dark:text-gray-400 focus:outline-none rounded-lg p-1.5 bg-gray-100 dark:bg-gray-700 border border-gray-200 dark:border-gray-600">
                    <svg id="theme-toggle-dark-icon" class="hidden w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"></path></svg>
                    <svg id="theme-toggle-light-icon" class="hidden w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4 8a4 4 0 11-8 0 4 4 0 018 0zm-.464 4.95l.707.707a1 1 0 001.414-1.414l-.707-.707a1 1 0 00-1.414 1.414zm2.12-10.607a1 1 0 010 1.414l-.706.707a1 1 0 11-1.414-1.414l.707-.707a1 1 0 011.414 0zM17 11a1 1 0 100-2h-1a1 1 0 100 2h1zm-7 4a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zM5.05 6.464A1 1 0 106.465 5.05l-.708-.707a1 1 0 00-1.414 1.414l.707.707zm1.414 8.486l-.707.707a1 1 0 01-1.414-1.414l.707-.707a1 1 0 011.414 1.414zM4 11a1 1 0 100-2H3a1 1 0 000 2h1z"></path></svg>
                </button>

                @auth
                <a href="{{ route('profile') }}" class="text-gray-500 dark:text-gray-400 p-1.5 bg-gray-100 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-lg">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                </a>

                <form method="POST" action="{{ route('logout') }}" class="m-0 p-0 flex">
                    @csrf
                    <button type="submit" class="text-gray-500 dark:text-gray-400 hover:text-red-500 bg-gray-100 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-lg p-1.5 ml-1" title="{{ __('messages.logout') }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                    </button>
                </form>
                @endauth
            </div>
        </div>
    </header>

    <main class="max-w-md mx-auto w-full min-h-[85vh]">
        @auth
            @if((request()->routeIs('admin.*') || request()->routeIs('users.*')) && auth()->user()->role === 'admin' && !request()->routeIs('admin.mfa.*'))
                @php $cacheBypassActive = \App\Support\CacheBypassSettings::get()['enabled'] ?? true; @endphp
                <div class="px-4 pt-3">
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 no-scrollbar text-[11px] font-bold">
                        <a href="{{ route('admin.dashboard') }}" class="shrink-0 px-2.5 py-1.5 rounded-xl border {{ request()->routeIs('admin.dashboard') ? 'bg-primary text-white border-primary' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700' }}">Overview</a>
                        <a href="{{ route('admin.cache-bypass') }}" class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border {{ request()->routeIs('admin.cache-bypass*') ? 'bg-primary text-white border-primary' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700' }}">
                            <span>Cache Bypass</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9px] font-black uppercase {{ $cacheBypassActive ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300' }}">
                                {{ $cacheBypassActive ? 'Active' : 'Disabled' }}
                            </span>
                        </a>
                        <a href="{{ route('admin.audit-logs') }}" class="shrink-0 px-2.5 py-1.5 rounded-xl border {{ request()->routeIs('admin.audit-logs*') ? 'bg-primary text-white border-primary' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700' }}">Audit Logs</a>
                        <a href="{{ route('admin.queues') }}" class="shrink-0 px-2.5 py-1.5 rounded-xl border {{ request()->routeIs('admin.queues*') ? 'bg-primary text-white border-primary' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700' }}">Queues</a>
                        <a href="{{ route('admin.backups') }}" class="shrink-0 px-2.5 py-1.5 rounded-xl border {{ request()->routeIs('admin.backups*') ? 'bg-primary text-white border-primary' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700' }}">Backups</a>
                        <a href="{{ route('admin.sessions') }}" class="shrink-0 px-2.5 py-1.5 rounded-xl border {{ request()->routeIs('admin.sessions*') ? 'bg-primary text-white border-primary' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700' }}">Sessions</a>
                    </div>
                </div>
            @endif
        @endauth
        @yield('content')
    </main>

    <div id="offline-indicator" class="hidden fixed bottom-20 left-1/2 transform -translate-x-1/2 z-[60] transition-opacity duration-300 w-11/12 max-w-sm">
        <div class="bg-red-500 text-white px-4 py-3 rounded-xl shadow-lg flex items-center space-x-3 text-sm font-medium">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 2.829a4.978 4.978 0 01-1.414-2.83m-1.414 5.658a9 9 0 01-2.167-9.238m7.824 2.167a1 1 0 111.414 1.414m-1.414-1.414L3 3m8.293 8.293l1.414 1.414" />
            </svg>
            <span>You are currently offline. Changes will sync later.</span>
        </div>
    </div>

    @auth
        @php $isAdminRoute = request()->routeIs('admin.*') || request()->routeIs('users.*'); @endphp
        @if($isAdminRoute && auth()->user()->role === 'admin')
        {{-- Admin nav: only shown when actually on admin routes --}}
        <nav class="fixed bottom-0 w-full bg-white dark:bg-gray-800 border-t dark:border-gray-700 shadow-lg z-50">
            <div class="max-w-md mx-auto flex justify-around">
                <a href="{{ route('admin.dashboard') }}" class="flex flex-col items-center py-3 px-4 {{ request()->routeIs('admin.dashboard') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    <span class="text-[10px] font-medium">Dashboard</span>
                </a>
                <a href="{{ route('users.index') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('users.*') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    <span class="text-[10px] font-medium">Users</span>
                </a>
                <a href="{{ route('admin.updater') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('admin.updater*') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0-12l-4 4m4-4l4 4"></path></svg>
                    <span class="text-[10px] font-medium">Updater</span>
                </a>
                <a href="{{ route('admin.settings') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('admin.settings') || request()->routeIs('admin.cache-bypass*') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    <span class="text-[10px] font-medium">Settings</span>
                </a>
            </div>
        </nav>
        @else
        {{-- User nav: shown to regular users and to admins browsing user-facing pages --}}
        <nav class="fixed bottom-0 w-full bg-white dark:bg-gray-800 border-t dark:border-gray-700 shadow-lg z-50">
            <div class="max-w-md mx-auto flex justify-around">
                <a href="{{ route('dashboard') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('dashboard') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
                    <span class="text-[10px] font-medium">{{ __('messages.daily') }}</span>
                </a>

                <a href="{{ route('items.index') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('items.*') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>
                    <span class="text-[10px] font-medium">{{ __('messages.items_stock') }}</span>
                </a>

                <a href="{{ route('activities.index') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('activities.*') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span class="text-[10px] font-medium">Activities</span>
                </a>

                @if(auth()->user()->role === 'admin')
                <a href="{{ route('admin.dashboard') }}" class="flex flex-col items-center py-3 px-2 text-gray-500 w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                    <span class="text-[10px] font-medium">Admin</span>
                </a>
                @else
                <a href="{{ route('analytics') }}" class="flex flex-col items-center py-3 px-2 {{ request()->routeIs('analytics') ? 'text-primary' : 'text-gray-500' }} w-full text-center">
                    <svg class="w-6 h-6 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    <span class="text-[10px] font-medium">{{ __('messages.analytics') }}</span>
                </a>
                @endif
            </div>
        </nav>
        @endif
    @endauth

    <script nonce="{{ $cspNonce }}">
        // --- Theme Toggle Logic ---
        var themeToggleDarkIcon = document.getElementById('theme-toggle-dark-icon');
        var themeToggleLightIcon = document.getElementById('theme-toggle-light-icon');

        if (localStorage.getItem('color-theme') === 'dark' || (!('color-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            themeToggleLightIcon.classList.remove('hidden');
        } else {
            themeToggleDarkIcon.classList.remove('hidden');
        }

        var themeToggleBtn = document.getElementById('theme-toggle');
        themeToggleBtn.addEventListener('click', function() {
            themeToggleDarkIcon.classList.toggle('hidden');
            themeToggleLightIcon.classList.toggle('hidden');

            if (localStorage.getItem('color-theme')) {
                if (localStorage.getItem('color-theme') === 'light') {
                    document.documentElement.classList.add('dark');
                    localStorage.setItem('color-theme', 'dark');
                } else {
                    document.documentElement.classList.remove('dark');
                    localStorage.setItem('color-theme', 'light');
                }
            } else {
                if (document.documentElement.classList.contains('dark')) {
                    document.documentElement.classList.remove('dark');
                    localStorage.setItem('color-theme', 'light');
                } else {
                    document.documentElement.classList.add('dark');
                    localStorage.setItem('color-theme', 'dark');
                }
            }
        });

        // --- PAGE-SIDE DEBUG LOGGER ---
        // All lines prefixed [PAGE] so they're easy to filter separately from [SW] logs.
        function pageLog() {
            var args = Array.prototype.slice.call(arguments);
            args.unshift('[PAGE]', new Date().toISOString());
            console.log.apply(console, args);
        }
        function pageWarn() {
            var args = Array.prototype.slice.call(arguments);
            args.unshift('[PAGE]', new Date().toISOString());
            console.warn.apply(console, args);
        }

        // Log key page-load context immediately
        pageLog('Page loaded.',
            'path=' + location.pathname,
            'online=' + navigator.onLine,
            'swController=' + (navigator.serviceWorker && navigator.serviceWorker.controller ? navigator.serviceWorker.controller.scriptURL : 'none'),
            'authBlade={{ auth()->check() ? "YES(id=".auth()->id().")" : "NO" }}'
        );

        // ===== Durable PWA auth state (survives Android Force-Stop) =====
        // Chrome batches its cookie-store writes in process memory and only flushes
        // them to disk on a graceful pause. A system Force-Stop is a SIGKILL, so a
        // just-changed login/logout cookie can be lost — which made logout "leak"
        // and login "not stick" after a force-close. IndexedDB is the one client
        // store reliably committed before a force-stop (a completed transaction has
        // already been handed to the OS, which outlives the killed app), so we keep
        // the authoritative auth intent + a single-use resume token there.
        const AUTH_DB = 'auth-state-db';
        function openAuthDB() {
            return new Promise(function (resolve, reject) {
                var req = indexedDB.open(AUTH_DB, 1);
                req.onupgradeneeded = function (e) {
                    var db = e.target.result;
                    if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv', { keyPath: 'k' });
                };
                req.onsuccess = function () { resolve(req.result); };
                req.onerror = function () { reject(req.error); };
            });
        }
        function authSet(k, v) {
            return openAuthDB().then(function (db) {
                return new Promise(function (resolve, reject) {
                    var tx = db.transaction('kv', 'readwrite');
                    tx.objectStore('kv').put({ k: k, v: v });
                    tx.oncomplete = function () { resolve(); };
                    tx.onerror = function () { reject(tx.error); };
                });
            });
        }
        function authGet(k) {
            return openAuthDB().then(function (db) {
                return new Promise(function (resolve, reject) {
                    var r = db.transaction('kv', 'readonly').objectStore('kv').get(k);
                    r.onsuccess = function () { resolve(r.result ? r.result.v : null); };
                    r.onerror = function () { reject(r.error); };
                });
            });
        }
        function authDel(k) {
            return openAuthDB().then(function (db) {
                return new Promise(function (resolve, reject) {
                    var tx = db.transaction('kv', 'readwrite');
                    tx.objectStore('kv').delete(k);
                    tx.oncomplete = function () { resolve(); };
                    tx.onerror = function () { reject(tx.error); };
                });
            });
        }

        @if(session('pwa_resume_token'))
        // A genuine login/register just completed: persist the durable resume token
        // and mark intent "in". This is the ONLY place the plaintext token appears.
        authSet('resumeToken', @json(session('pwa_resume_token')))
            .then(function () { return authSet('intent', 'in'); })
            .then(function () { pageLog('Durable resume token stored; intent=in.'); })
            .catch(function (e) { pageWarn('Failed to store resume token:', e && e.message); });
        @endif

        @guest
        // Scenario 2: server says logged-out, but if durable intent is "in" the login
        // cookie was lost to a force-stop. Replay the resume token to restore it.
        (function () {
            if (location.pathname === '/') return; // leave the public welcome page alone
            Promise.all([authGet('intent'), authGet('resumeToken')]).then(function (vals) {
                var intent = vals[0], token = vals[1];
                if (intent !== 'in' || !token) return;
                pageLog('Guest page but durable intent=in → attempting PWA resume.');
                fetch('/pwa/resume', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ token: token })
                }).then(function (resp) {
                    if (!resp.ok) throw new Error('status ' + resp.status);
                    return resp.json();
                }).then(function (data) {
                    if (data && data.ok && data.token) {
                        return authSet('resumeToken', data.token).then(function () {
                            pageLog('PWA resume OK → reloading to /dashboard.');
                            location.replace('/dashboard');
                        });
                    }
                    throw new Error('resume rejected');
                }).catch(function (e) {
                    pageWarn('PWA resume failed → clearing durable auth state:', e && e.message);
                    authSet('intent', 'out');
                    authDel('resumeToken');
                });
            });
        })();
        @endguest

        // --- PWA Service Worker & Install Prompt Logic ---
        let deferredPrompt;
        const installBtn = document.getElementById('install-app-btn');

        if ('serviceWorker' in navigator && {{ config('app.env') === 'production' ? 'true' : 'false' }}) {
            pageLog('SW supported + production env. Registering /sw.js on window.load...');
            window.addEventListener('load', function() {
                pageLog('window.load fired. navigator.onLine=' + navigator.onLine);
                navigator.serviceWorker.register('/sw.js').then(function(registration) {
                    pageLog('SW registered. scope=' + registration.scope);
                    pageLog('SW states → installing=' + (registration.installing ? registration.installing.state : 'null')
                        + ' waiting=' + (registration.waiting ? registration.waiting.state : 'null')
                        + ' active=' + (registration.active ? registration.active.state : 'null'));
                    pageLog('navigator.serviceWorker.controller='
                        + (navigator.serviceWorker.controller ? navigator.serviceWorker.controller.scriptURL : 'null'));

                    @auth
                    // Push Notification Subscription
                    if ('PushManager' in window) {
                        Notification.requestPermission().then(function(permission) {
                            if (permission === 'granted') {
                                subscribeUser(registration);
                            }
                        });
                    }
                    @endauth

                    // Update detection
                    if (registration.waiting && navigator.serviceWorker.controller) {
                        pageLog('SW update already waiting on registration. Showing update banner.');
                        showUpdateBanner(registration.waiting);
                    }
                    registration.addEventListener('updatefound', function() {
                        var newWorker = registration.installing;
                        pageLog('SW updatefound. New worker state=' + (newWorker ? newWorker.state : 'null'));
                        if (!newWorker) return;
                        newWorker.addEventListener('statechange', function() {
                            pageLog('SW new worker statechange → ' + newWorker.state);
                            if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                pageLog('SW new worker installed with existing controller → showing update banner.');
                                showUpdateBanner(newWorker);
                            }
                        });
                    });

                    // Periodically check for a new version
                    setInterval(function() {
                        pageLog('SW hourly update check triggered.');
                        registration.update();
                    }, 60 * 60 * 1000);

                    @auth
                    // Send WARM_CACHE so the SW caches key authenticated pages.
                    if (navigator.serviceWorker.controller) {
                        pageLog('Sending WARM_CACHE message to SW controller.');
                        navigator.serviceWorker.controller.postMessage({ type: 'WARM_CACHE' });
                    } else {
                        pageWarn('SW controller not yet available — WARM_CACHE not sent. '
                            + 'Will be sent on next page load once SW is controlling this client.');
                    }
                    @endauth

                }).catch(function(err) {
                    pageWarn('SW registration FAILED:', err);
                });
            });

            // We only reload the page when the USER explicitly taps "Reload" on the
            // update banner. A blanket reload on every controllerchange caused
            // intermittent logged-out states on Android force-close (the SW
            // skipWaiting()'s on install, so controllerchange fires on normal
            // launches too). swUserWantsReload gates that.
            navigator.serviceWorker.addEventListener('controllerchange', function() {
                pageLog('SW controllerchange event fired. New controller='
                    + (navigator.serviceWorker.controller ? navigator.serviceWorker.controller.scriptURL : 'null')
                    + '. userWantsReload=' + swUserWantsReload);
                if (swUserWantsReload) swDoReload();
            });
        } else {
            pageWarn('SW not registered: serviceWorker in navigator=' + ('serviceWorker' in navigator)
                + ', production=' + {{ config('app.env') === 'production' ? 'true' : 'false' }});
        }

        // Reload coordination for the update banner. swUserWantsReload is only set
        // when the user taps "Reload"; swRefreshing guards against a double reload.
        var swUserWantsReload = false;
        var swRefreshing = false;
        function swDoReload() {
            if (swRefreshing) return;
            swRefreshing = true;
            pageLog('SW update: reloading page to load the new version.');
            window.location.reload();
        }

        // Small "update available" banner shown when a new service worker is waiting
        function showUpdateBanner(worker) {
            if (document.getElementById('sw-update-banner')) return;
            var bar = document.createElement('div');
            bar.id = 'sw-update-banner';
            bar.style.cssText = 'position:fixed;left:50%;transform:translateX(-50%);bottom:5rem;z-index:9999;' +
                'background:#10b981;color:#fff;padding:10px 14px;border-radius:14px;display:flex;align-items:center;' +
                'gap:12px;font-size:14px;max-width:92%;box-shadow:0 10px 25px -8px rgba(6,78,59,0.5);';
            var txt = document.createElement('span');
            txt.textContent = 'A new version is available.';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = 'Reload';
            btn.style.cssText = 'background:#fff;color:#059669;font-weight:700;border:none;padding:6px 14px;' +
                'border-radius:10px;cursor:pointer;flex-shrink:0;';
            btn.addEventListener('click', function() {
                btn.textContent = 'Updating…';
                btn.disabled = true;
                swUserWantsReload = true;

                // If the new worker is still waiting, ask it to activate now — the
                // controllerchange handler will then reload. If it has ALREADY taken
                // control (the SW skipWaiting()'s on install, so this is common),
                // controllerchange won't fire again, so reload directly.
                if (worker && worker.state !== 'activated') {
                    pageLog('SW update: posting SKIP_WAITING to waiting worker (state=' + worker.state + ').');
                    worker.postMessage({ type: 'SKIP_WAITING' });
                    // Fallback so the button can never hang if controllerchange
                    // doesn't arrive (e.g. the worker was already controlling).
                    setTimeout(swDoReload, 2000);
                } else {
                    pageLog('SW update: new worker already active — reloading directly.');
                    swDoReload();
                }
            });
            bar.appendChild(txt);
            bar.appendChild(btn);
            document.body.appendChild(bar);
        }

        // Listen for the Chrome specific install prompt event
        window.addEventListener('beforeinstallprompt', (e) => {
            // Prevent the mini-infobar from appearing automatically on mobile
            e.preventDefault();
            // Stash the event so it can be triggered later.
            deferredPrompt = e;
            // Update UI to notify the user they can install the PWA
            if(installBtn) installBtn.classList.remove('hidden');
        });

        // Handle the Install Button Click
        if(installBtn) {
            installBtn.addEventListener('click', async () => {
                // Hide the button
                installBtn.classList.add('hidden');
                if (deferredPrompt) {
                    // Show the native browser install prompt
                    deferredPrompt.prompt();
                    // Wait for the user to respond to the prompt
                    const { outcome } = await deferredPrompt.userChoice;
                    console.log(`User response to the install prompt: ${outcome}`);
                    // Clear the deferred prompt variable, it can only be used once
                    deferredPrompt = null;
                }
            });
        }

        // Hide button if app is successfully installed
        window.addEventListener('appinstalled', (evt) => {
            console.log('App successfully installed!');
            if(installBtn) installBtn.classList.add('hidden');
        });

        @auth
        function subscribeUser(swRegistration) {
            const publicVapidKey = "{{ config('webpush.vapid.public_key') }}";
            if (!publicVapidKey) return; 
            
            // Helper function to format the key
            const urlBase64ToUint8Array = (base64String) => {
                const padding = '='.repeat((4 - base64String.length % 4) % 4);
                const base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
                const rawData = window.atob(base64);
                const outputArray = new Uint8Array(rawData.length);
                for (let i = 0; i < rawData.length; ++i) {
                    outputArray[i] = rawData.charCodeAt(i);
                }
                return outputArray;
            }

            swRegistration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicVapidKey)
            })
            .then(function(subscription) {
                // Send subscription to backend
                fetch('{{ route("push.subscribe") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(subscription)
                });
            })
            .catch(function(err) {
                console.log('Failed to subscribe the user: ', err);
            });
        }
        @endauth

        // --- OFFLINE STATUS INDICATOR LOGIC ---
        const offlineIndicator = document.getElementById('offline-indicator');

        function updateNetworkStatus() {
            if (navigator.onLine) {
                pageLog('Network status: ONLINE');
                offlineIndicator.classList.add('hidden');
            } else {
                pageWarn('Network status: OFFLINE');
                offlineIndicator.classList.remove('hidden');
            }
        }

        window.addEventListener('online', function() {
            pageLog('window "online" event fired.');
            updateNetworkStatus();
        });
        window.addEventListener('offline', function() {
            pageWarn('window "offline" event fired.');
            updateNetworkStatus();
        });

        updateNetworkStatus();

        // --- Prevent duplicate form submissions (the mobile/PWA 419 cause) ---
        // A login/logout POST regenerates the session + CSRF token on success. If the
        // form is submitted twice (a mobile double-tap, or tapping again during the
        // redirect), the second POST carries the now-stale token and fails with a 419
        // "session expired" — even though the first submit already succeeded. We block
        // any re-submit of a form that is already submitting. Forms using an onsubmit
        // confirm handler (SweetAlert delete/regenerate dialogs) are skipped, since
        // they intentionally cancel the first submit and re-submit programmatically.
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            var action = form.getAttribute('action') || location.pathname;
            if (form.hasAttribute('onsubmit') || form.getAttribute('data-allow-resubmit') === '1') {
                pageLog('Form submit ALLOWED (onsubmit/allow-resubmit):', action);
                return;
            }
            if (form.dataset.submitting === '1') {
                pageWarn('Form submit BLOCKED (duplicate):', action);
                e.preventDefault();
                return;
            }
            pageLog('Form submit ALLOWED (first submit):', action, '| online=' + navigator.onLine);
            form.dataset.submitting = '1';
            var btn = form.querySelector('button[type="submit"], input[type="submit"]');
            if (btn) { setTimeout(function () { btn.disabled = true; btn.style.opacity = '0.7'; }, 0); }
        }, true);

    </script>
    <x-modern-select-assets />
</body>
</html>