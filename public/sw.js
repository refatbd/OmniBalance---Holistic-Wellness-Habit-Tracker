const CACHE_NAME = 'omnibalance-v29';
const urlsToCache = [
    '/manifest.json',
    '/assets/vendor/sweetalert2.all.min.js'
];

// ─── DEBUG LOGGER ────────────────────────────────────────────────────────────
// Every log line starts with [SW] and a timestamp so it's easy to filter in
// DevTools → Application → Service Workers console or chrome://serviceworker-internals
function swLog(...args) {
    const ts = new Date().toISOString();
    console.log('[SW]', ts, ...args);
}
function swWarn(...args) {
    const ts = new Date().toISOString();
    console.warn('[SW]', ts, ...args);
}
function swError(...args) {
    const ts = new Date().toISOString();
    console.error('[SW]', ts, ...args);
}
// ─────────────────────────────────────────────────────────────────────────────

// --- INDEXED DB HELPERS FOR OFFLINE SYNC ---
const DB_NAME = 'offline-sync-db';
const STORE_NAME = 'sync-requests';

function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = (event) => {
            const db = event.target.result;
            if (!db.objectStoreNames.contains(STORE_NAME)) {
                db.createObjectStore(STORE_NAME, { keyPath: 'id', autoIncrement: true });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function clearOfflineSyncDb() {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        store.clear();
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error);
    });
}

async function clearAuthenticatedPageCaches() {
    const cache = await caches.open(CACHE_NAME);
    const keys = await cache.keys();
    await Promise.all(
        keys.map(req => {
            const reqPath = new URL(req.url).pathname;
            if (urlsToCache.includes(reqPath)) {
                return Promise.resolve();
            }
            return cache.delete(req);
        })
    );
}

async function clearAllAuthCachesAndSync() {
    await Promise.all([
        clearAuthenticatedPageCaches(),
        clearOfflineSyncDb(),
        authPut('intent', 'out'),
        authDelete('resumeToken'),
    ]);
}

async function saveRequestData(url, method, headers, body) {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        store.add({ url, method, headers, body, timestamp: Date.now() });
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error);
    });
}

async function getRequests() {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE_NAME, 'readonly');
        const store = transaction.objectStore(STORE_NAME);
        const request = store.getAll();
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function deleteRequest(id) {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        store.delete(id);
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error);
    });
}
// -------------------------------------------

// --- DURABLE AUTH STATE (shared with the page; see app.blade.php) ---
// Authoritative record of auth intent + resume token, kept in IndexedDB because
// it is reliably flushed to disk before an Android Force-Stop (unlike the cookie
// store OR Cache Storage). Same DB/store as the page so both sides agree.
const AUTH_DB = 'auth-state-db';

function openAuthDB() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(AUTH_DB, 1);
        req.onupgradeneeded = (e) => {
            const db = e.target.result;
            if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv', { keyPath: 'k' });
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

async function authGet(k) {
    try {
        const db = await openAuthDB();
        return await new Promise((resolve, reject) => {
            const r = db.transaction('kv', 'readonly').objectStore('kv').get(k);
            r.onsuccess = () => resolve(r.result ? r.result.v : null);
            r.onerror = () => reject(r.error);
        });
    } catch (e) {
        swWarn('authGet failed for', k, ':', e.message);
        return null;
    }
}

async function authPut(k, v) {
    const db = await openAuthDB();
    return new Promise((resolve, reject) => {
        const tx = db.transaction('kv', 'readwrite');
        tx.objectStore('kv').put({ k, v });
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

async function authDelete(k) {
    const db = await openAuthDB();
    return new Promise((resolve, reject) => {
        const tx = db.transaction('kv', 'readwrite');
        tx.objectStore('kv').delete(k);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}
// -------------------------------------------

// Dynamic/admin/auth URLs must always come from the network. Cloudflare and the
// origin send no-store headers for these paths; the service worker mirrors that
// policy so admin pages, update uploads, CSRF forms, and JSON actions never get
// resurrected from Cache Storage.
function isNeverCachePath(path) {
    return [
        '/admin', '/install', '/login', '/register', '/forgot-password',
        '/reset-password', '/email/verify', '/logout', '/pwa/resume',
        '/push-subscriptions', '/cron/run', '/auth', '/api/webhooks/oneid',
        '/secret-admin-portal'
    ].some(prefix => path === prefix || path.startsWith(prefix + '/'));
}

function responseForbidsCache(response) {
    const cc = (response.headers.get('Cache-Control') || '').toLowerCase();
    const cdn = (response.headers.get('CDN-Cache-Control') || '').toLowerCase();
    const cf = (response.headers.get('Cloudflare-CDN-Cache-Control') || '').toLowerCase();
    return cc.includes('no-store') || cdn.includes('no-store') || cf.includes('no-store');
}

self.addEventListener('install', event => {
    swLog('INSTALL fired. CACHE_NAME=' + CACHE_NAME + '. Calling skipWaiting().');
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => {
            swLog('INSTALL: precaching', urlsToCache);
            return cache.addAll(urlsToCache);
        }).then(() => {
            swLog('INSTALL: precache complete.');
        }).catch(err => {
            swError('INSTALL: precache FAILED:', err);
        })
    );
});

self.addEventListener('message', event => {
    swLog('MESSAGE received:', JSON.stringify(event.data));
    if (event.data && event.data.type === 'SKIP_WAITING') {
        swLog('MESSAGE: SKIP_WAITING → calling skipWaiting()');
        self.skipWaiting();
    }
    if (event.data && event.data.type === 'WARM_CACHE') {
        swLog('MESSAGE: WARM_CACHE → triggering warmAuthCache()');
        warmAuthCache('message');
    }
});

self.addEventListener('activate', event => {
    swLog('ACTIVATE fired. Claiming clients + purging old caches + warming auth cache.');
    event.waitUntil(
        Promise.all([
            self.clients.claim().then(() => swLog('ACTIVATE: clients.claim() done.')),
            caches.keys().then(cacheNames => {
                swLog('ACTIVATE: existing caches:', cacheNames);
                const toDelete = cacheNames.filter(name => name !== CACHE_NAME);
                swLog('ACTIVATE: deleting old caches:', toDelete);
                return Promise.all(toDelete.map(name =>
                    caches.delete(name).then(() => swLog('ACTIVATE: deleted cache', name))
                ));
            }),
            warmAuthCache('activate'),
        ]).then(() => swLog('ACTIVATE: all tasks complete.'))
    );
});

async function warmAuthCache(trigger) {
    swLog('warmAuthCache() called from:', trigger);
    const keyPages = ['/dashboard', '/items', '/analytics', '/profile'];
    let cache;
    try {
        cache = await caches.open(CACHE_NAME);
    } catch (err) {
        swError('warmAuthCache: could not open cache:', err);
        return;
    }
    for (const page of keyPages) {
        try {
            const response = await fetch(page);
            // A redirect means the server bounced us to /login — i.e. we're logged
            // out, so there are no authenticated pages to warm. Stop early instead of
            // probing (and warning about) every page.
            if (response.redirected) {
                swLog('warmAuthCache: not logged in (' + page + ' → ' + new URL(response.url).pathname + ') — nothing to warm.');
                return;
            }
            if (response.ok && response.type === 'basic') {
                await cache.put(page, response);
                swLog('warmAuthCache: cached', page, '✓');
            } else {
                swLog('warmAuthCache: skipped', page, '(status=' + response.status + ', type=' + response.type + ')');
            }
        } catch (err) {
            swWarn('warmAuthCache: fetch failed for', page, '(likely offline):', err.message);
        }
    }
    swLog('warmAuthCache: done.');
}

self.addEventListener('fetch', event => {

    // 0. Ignore anything that isn't an http(s) request. Browser extensions inject
    //    chrome-extension:// (and similar) requests that hit this handler; fetch()
    //    and cache.put() both reject for those schemes, which spammed
    //    "Request scheme 'chrome-extension' is unsupported" and
    //    "Failed to convert value to 'Response'" errors. Letting the request fall
    //    through to the browser (no respondWith) is the correct, side-effect-free
    //    behaviour for them.
    if (!event.request.url.startsWith('http:') && !event.request.url.startsWith('https:')) {
        return;
    }

    // 1. Intercept POST requests
    if (event.request.method === 'POST') {

        // A. Logout → wipe cached authenticated pages
        if (event.request.url.includes('/logout')) {
            swLog('FETCH POST /logout intercepted — will wipe auth page cache before navigating away.');
            event.respondWith(
                fetch(event.request).then(async response => {
                    swLog('FETCH POST /logout: server responded', response.status, response.url);
                    // IMPORTANT: await the deletion so the cache is guaranteed empty
                    // before the browser navigates away. If this is fire-and-forget the
                    // user can force-close before deletion completes, leaving stale
                    // cached pages that the opaqueredirect handler would then serve on
                    // the next launch — making it look like they're still logged in.
                    try {
                        await clearAllAuthCachesAndSync();
                        swLog('FETCH POST /logout: all dynamic caches and offline sync queue cleared, intent=out.');
                    } catch (err) {
                        swError('FETCH POST /logout: cleanup error:', err.message);
                    }
                    return response;
                }).catch(err => {
                    swWarn('FETCH POST /logout: network failed, redirecting to /. Error:', err.message);
                    return Response.redirect('/', 302);
                })
            );
            return;
        }

        // B. Offline-sync-able data routes
        if (event.request.url.includes('/toggle-log') ||
            event.request.url.includes('/toggle-water') ||
            event.request.url.includes('/log-weight') ||
            event.request.url.includes('/toggle-prayer') ||
            event.request.url.includes('/update-metrics') ||
            event.request.url.includes('/log-exercise') ||
            event.request.url.includes('/log-meal')
        ) {
            const shortUrl = new URL(event.request.url).pathname;
            swLog('FETCH POST sync-able route:', shortUrl);
            event.respondWith(
                fetch(event.request.clone()).then(response => {
                    swLog('FETCH POST', shortUrl, '→ online, server responded', response.status);
                    return response;
                }).catch(async (error) => {
                    swWarn('FETCH POST', shortUrl, '→ OFFLINE, queuing for background sync. Error:', error.message);
                    const clonedRequest = event.request.clone();
                    const headers = {};
                    for (const [key, value] of clonedRequest.headers.entries()) {
                        headers[key] = value;
                    }
                    const body = await clonedRequest.text();
                    await saveRequestData(clonedRequest.url, clonedRequest.method, headers, body);
                    swLog('FETCH POST', shortUrl, '→ saved to IndexedDB.');
                    if ('sync' in self.registration) {
                        await self.registration.sync.register('sync-logs');
                        swLog('FETCH POST', shortUrl, '→ background sync registered.');
                    } else {
                        swWarn('FETCH POST', shortUrl, '→ BackgroundSync API not available.');
                    }
                    return new Response(JSON.stringify({
                        success: true,
                        offline: true,
                        message: 'Saved offline. Will sync when connection is restored.'
                    }), {
                        headers: { 'Content-Type': 'application/json' }
                    });
                })
            );
            return;
        }
        return;
    }

    // 2. GET only from here
    if (event.request.method !== 'GET') return;

    const isNavigation = event.request.mode === 'navigate' ||
        ((event.request.headers.get('accept') || '').includes('text/html'));

    if (isNavigation) {
        const reqUrl = event.request.url;
        const path = new URL(reqUrl).pathname;
        swLog('FETCH NAVIGATE:', path, '| mode=' + event.request.mode);

        event.respondWith(
            fetch(event.request).then(async response => {
                swLog('FETCH NAVIGATE', path,
                    '→ NETWORK response:',
                    'status=' + response.status,
                    'ok=' + response.ok,
                    'redirected=' + response.redirected,
                    'type=' + response.type,
                    'finalUrl=' + response.url
                );

                const isAuthPath = ['/login', '/register', '/forgot-password', '/reset-password', '/email/verify', '/verify-email']
                    .some(p => path === p || path.startsWith(p + '/'));
                const mustBypassNavigationCache = isNeverCachePath(path);

                // opaqueredirect (status=0, type=opaqueredirect) means the server
                // redirected — i.e. the cookie says logged-out, so it's sending us to
                // /login. We always follow it and never serve a cached dashboard here
                // (that old behaviour resurrected a stale logged-in page after a
                // force-close logout). If the user *should* still be logged in (login
                // cookie lost to a force-stop), the login page's resume logic replays
                // the durable IndexedDB token to restore the session. Real offline is
                // handled by the .catch branch below — opaqueredirect only ever
                // happens ONLINE.
                if (response.type === 'opaqueredirect') {
                    swWarn('FETCH NAVIGATE', path, '→ opaqueredirect (server redirect to login) — following it, NOT serving cache.');
                    return response;
                }

                if (isAuthPath || mustBypassNavigationCache) {
                    swLog('FETCH NAVIGATE', path, '→ dynamic/auth/admin page, NOT caching.');
                } else if (response.ok && !response.redirected && response.type === 'basic' && path !== '/') {
                    // Reconcile durable auth intent before trusting this logged-in page.
                    if (response.headers.get('X-PWA-Auth') === 'fresh') {
                        // A real login just happened — record intent=IN. Done BEFORE any
                        // page JS runs, so a stale "out" flag can't force-logout the user.
                        await authPut('intent', 'in');
                        swLog('FETCH NAVIGATE', path, '→ X-PWA-Auth:fresh — durable intent set to IN.');
                    } else if ((await authGet('intent')) === 'out') {
                        // Scenario 1: server still serves a logged-in page, but the durable
                        // record says the user logged out. The cookie clear from that logout
                        // never flushed before a Force-Stop. Re-issue logout to clear the
                        // stale cookie for real, then show the login page (no dashboard flash).
                        swWarn('FETCH NAVIGATE', path, '→ logged-in page but durable intent=OUT — forcing clean logout.');
                        await clearAllAuthCachesAndSync().catch(() => {});
                        try {
                            await fetch('/logout', { method: 'POST', headers: { 'X-Requested-With': 'fetch' } });
                            swLog('FETCH NAVIGATE', path, '→ re-issued /logout to clear stale cookie.');
                        } catch (e) {
                            swWarn('FETCH NAVIGATE', path, '→ re-logout fetch failed:', e.message);
                        }
                        return Response.redirect('/login', 302);
                    }

                    const cacheControl = (response.headers.get('cache-control') || '').toLowerCase();
                    if (!cacheControl.includes('no-store')) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then(cache => {
                            cache.put(event.request, copy);
                            swLog('FETCH NAVIGATE', path, '→ cached for offline use ✓');
                        });
                    }
                } else {
                    swLog('FETCH NAVIGATE', path, '→ NOT cached (redirected=' + response.redirected + ', ok=' + response.ok + ', path=/)');
                }
                // Hand the original response to the page. Caching above uses its own
                // clone, so this body stream is untouched and safe to return.
                return response;
            }).catch(async (err) => {
                swWarn('FETCH NAVIGATE', path, '→ NETWORK FAILED (offline?). Error:', err.message, '| navigator.onLine (unreliable in SW):', typeof navigator !== 'undefined' ? navigator.onLine : 'N/A');

                // Try exact URL match first
                const exactMatch = await caches.match(event.request, { ignoreSearch: true });
                if (exactMatch) {
                    swLog('FETCH NAVIGATE', path, '→ serving EXACT cache hit:', exactMatch.url);
                    return exactMatch;
                }
                swLog('FETCH NAVIGATE', path, '→ no exact cache hit, trying /dashboard...');

                const dashboardMatch = await caches.match('/dashboard', { ignoreSearch: true });
                if (dashboardMatch) {
                    swLog('FETCH NAVIGATE', path, '→ serving /dashboard from cache as fallback.');
                    return dashboardMatch;
                }
                swLog('FETCH NAVIGATE', path, '→ /dashboard not in cache, trying /...');

                const rootMatch = await caches.match('/', { ignoreSearch: true });
                if (rootMatch) {
                    swLog('FETCH NAVIGATE', path, '→ serving / from cache as fallback.');
                    return rootMatch;
                }

                swWarn('FETCH NAVIGATE', path, '→ NO cache fallback found. Serving inline offline page.');
                return new Response(
                    '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' +
                    '<h1 style="font-family:sans-serif;text-align:center;margin-top:3rem">You are offline</h1>' +
                    '<p style="font-family:sans-serif;text-align:center;color:#666">Reconnect to load and sync your data.</p>',
                    { headers: { 'Content-Type': 'text/html' } }
                );
            })
        );
        return;
    }

    const requestPath = new URL(event.request.url).pathname;
    if (isNeverCachePath(requestPath)) {
        event.respondWith(fetch(event.request, { cache: 'no-store' }));
        return;
    }

    // Static assets: cache-first, refresh in background. Respect no-store CDN
    // headers so dynamic JSON/HTML accidentally requested as fetch() is not cached.
    event.respondWith(
        caches.match(event.request, { ignoreSearch: true }).then(cached => {
            const networkFetch = fetch(event.request).then(response => {
                if (response && response.status === 200 && response.type === 'basic' && !responseForbidsCache(response)) {
                    const copy = response.clone();
                    caches.open(CACHE_NAME).then(cache => cache.put(event.request, copy));
                }
                return response;
            }).catch(() => {
                // Network failed (offline, or an external/extension request that was
                // aborted). NEVER resolve to undefined — that makes respondWith throw
                // "Failed to convert value to 'Response'". Serve the cached copy if we
                // have one, otherwise a network-error Response so the request fails
                // cleanly, exactly as it would without the service worker.
                return cached || Response.error();
            });
            return cached || networkFetch;
        })
    );
});

// --- Background Sync ---
self.addEventListener('sync', event => {
    swLog('SYNC event tag:', event.tag);
    if (event.tag === 'sync-logs') {
        event.waitUntil(syncOfflineRequests());
    }
});

async function syncOfflineRequests() {
    const requests = await getRequests();
    swLog('syncOfflineRequests: found', requests.length, 'queued requests.');
    for (const req of requests) {
        try {
            swLog('syncOfflineRequests: replaying', req.url);
            const response = await fetch(req.url, {
                method: req.method,
                headers: req.headers,
                body: req.body
            });
            swLog('syncOfflineRequests:', req.url, '→', response.status);
            if (response.ok) {
                await deleteRequest(req.id);
                swLog('syncOfflineRequests: deleted queued request id', req.id);
            } else {
                swWarn('syncOfflineRequests: server returned', response.status, 'for', req.url, '— keeping in queue.');
            }
        } catch (error) {
            swError('syncOfflineRequests: fetch failed for id', req.id, ':', error.message);
        }
    }
}

// --- Web Push ---
self.addEventListener('push', function (e) {
    swLog('PUSH event received.');
    if (!(self.Notification && self.Notification.permission === 'granted')) {
        swWarn('PUSH: notification permission not granted, ignoring.');
        return;
    }
    if (e.data) {
        var msg = e.data.json();
        e.waitUntil(self.registration.showNotification(msg.title, {
            body: msg.body,
            icon: msg.icon || '/assets/icons/icon-192x192.png',
            actions: msg.actions || [],
            vibrate: [200, 100, 200]
        }));
    }
});
