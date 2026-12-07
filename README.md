# OmniBalance - Holistic Wellness & Habit Tracker
*(Formerly Multi-User SaaS Nutrition & Supplement Tracker)*

A multi-tenant progressive web application (PWA) built with Laravel and Tailwind CSS. This system acts like a native mobile app to help users track daily nutrition, supplements, spiritual habits, mental wellness, and automatically manage inventory stock. It features a complete Super Admin panel for platform management and is specially configured to run seamlessly on shared hosting root directories without relying on a `public` folder.

## ✨ Features

* 🏢 **Multi-User Architecture (SaaS):** Complete user authentication. Every user gets their own private, isolated dashboard, inventory, and analytics.
* 🧘‍♀️ **Quick-Add Habit & Activity System:** Users have a customizable list of default exercises (like Kegels, Walking, Yoga) that they can log with a single click. Default holistic activities are automatically injected upon registration.
* 🕌 **Spiritual & Prayer Tracker:** Built-in daily tracking for the 5 Muslim prayers plus Tahajjud, visually integrated into the dashboard.
* 🏃‍♂️ **Exercise & Activity Logging:** Quickly log daily workouts and active minutes, complete with monthly activity analytics and CRUD management for default routines.
* 🌙 **Daily Wellness Metrics:** Track daily fasting status, hours of sleep, and overall mood to find correlations between habits and well-being.
* 📶 **Advanced Offline Syncing:** Log water, weight, supplements, prayers, and exercises even without an internet connection. The PWA uses IndexedDB and Background Sync to optimistically update the UI and automatically syncs data once the connection is restored.
* ⚠️ **Smart Low-Stock Alerts:** Set custom low-stock thresholds. The system automatically sends a web push notification when you are running out (intelligently limited to one alert per item every 24 hours).
* 💧 **Quick Water Intake Tracker:** Visual 8-glass widget on the dashboard to log daily hydration instantly.
* 🔔 **Custom Reminders & Bedtime Control:** Users can set personalized hydration intervals and toggle whether they want to receive push notifications during sleeping hours (10 PM - 8 AM).
* ⚖️ **Body Weight Tracking:** Log your daily weight and view your progress history directly from the analytics dashboard.
* 🗂️ **Item Categorization:** Group inventory into Supplements, Meals, Hydration, Medication, or General.
* 📄 **Advanced Analytics & Export:** Visual monthly calendar showing perfect vs. partial completion days. Export monthly logs, including exercise and wellness metrics, to CSV or beautifully formatted PDF reports for dietitians.
* 🎯 **Goals & Targets:** Set personal targets (weight, daily calories/protein, water glasses, prayers, weekly exercise minutes, sleep hours). A "Today's Goals" progress card on the dashboard and progress bars on Analytics track how you measure up. The water widget is goal-driven.
* 💡 **Personalised Insights & Charts:** Analytics surfaces plain-English insights (weight trend, "your mood is better on days you exercise", sleep/hydration nudges) plus Chart.js trend graphs for weight, active minutes, and hydration.
* 😴 **Detailed Sleep Tracking:** Log bed/wake times (sleep hours are auto-calculated, including overnight wrap) and rate sleep quality.
* 📓 **Journal:** A reverse-chronological timeline of your daily moods and reflections.
* 🔥 **Auto Calorie-Burn Estimation:** Exercise logs estimate calories burned from a MET model using your latest weight (or a manual override).
* ⏰ **Medication / Item Reminders:** Give any item a daily reminder time to get a push notification (if it isn't logged yet that day) — ideal for medication and supplements.
* 🔁 **Habit Frequency Goals:** Give saved activities a weekly target (e.g. 3×/week) and track progress on Analytics.
* 🔑 **Password Reset:** Self-service "forgot password" flow via emailed reset link.
* 🔒 **Account Self-Service & Privacy:** Export a full JSON copy of your data, or permanently delete your account (password-confirmed; the last admin is protected from lockout).
* 🌍 **Global Timezone Support:** The daily tracker, streaks, scheduling logic, and date-slider automatically adjust to the user's local midnight. Blocks future date logging for accurate tracking.
* 📊 **Dynamic Progress & Macros Visualization:** Real-time animated progress bar and daily calculated summaries for Calories, Protein, Carbs, and Fats.
* 🛡️ **Super Admin Panel:** Dedicated dashboard to view system stats, manage users, configure global settings, and access Cron Job instructions.
* 📱 **Mobile-First PWA:** Feels and acts like a native mobile app. Can be installed to the home screen via the browser.
* 🌓 **Dark & Light Mode:** Built-in theme switcher that remembers user preference.
* 🌐 **Bilingual Support (EN/BN):** Switch between English and Bengali seamlessly. 
* ⚡ **Automated Web Installer (3-Steps):** Zero manual server terminal commands required. Connects to the database and seeds starter items directly from the browser.
* 📁 **Root Directory Ready:** Custom `index.php` and advanced `.htaccess` ensure the app runs securely from the root folder without needing a `public` directory symlink.

---

## 🚀 Step 1: Local Preparation & Build

Before uploading to your hosting, you need to generate the base framework, apply the custom code, and prepare the build on your local machine.

1. **Generate Laravel Skeleton:**
   Open your terminal and run the following command to create a fresh Laravel framework foundation:
   `composer create-project laravel/laravel omnibalance`
   Once it finishes downloading, navigate into the new directory:
   `cd omnibalance`

2. **Replace & Add Custom Files:**
   Copy all the custom files you gathered (Controllers, Models, Blade views, Migrations, Seeders, Service Worker `sw.js`, etc.) and paste them into this newly created folder. Overwrite any existing files when prompted.
   *Important:* Ensure the custom `index.php`, `.htaccess`, `composer.json`, and `.env.example` files are placed directly in the root directory.

3. **Install & Optimize PHP Dependencies:**
   Since you updated the `composer.json` to include PDF generation and Web Push packages, refresh and optimize your dependencies:
   `composer update`
   `composer install --optimize-autoloader --no-dev`

4. **Generate Push Notification VAPID Keys (CRITICAL FOR PUSH):**
   Generate the VAPID keys for Web Push Notifications locally, then copy them into `.env.example` so they ship with the zip.
   * `cp .env.example .env`
   * Publish the migration: `php artisan vendor:publish --provider="NotificationChannels\WebPush\WebPushServiceProvider" --tag="migrations"`
   * Generate the keys: `php artisan webpush:vapid`
   *(This adds `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` to your local `.env`.)*
   * **Copy those two key values into `.env.example`** so they are included in the zip.
   * **Do NOT include `.env` in the zip** — `APP_KEY` and database credentials are generated fresh by the Web Installer for each client installation.

5. **Install Node Modules & Build Assets (Optional but Recommended):**
   `npm install`
   `npm run build`

---

## 📦 Step 2: Zipping the Project

You must compress the files into a `.zip` archive to upload to your shared hosting. 

**CRITICAL:** Include **hidden files** (files starting with a dot, especially `.env.example` and `.htaccess`) when zipping. **Do NOT include `.env`** — it contains your personal app key and must never be shipped to clients.

* **Windows:** Select all files/folders inside the project directory, right-click -> Compress to ZIP file. Make sure hidden items are visible. Confirm `.env.example` and `.htaccess` are included, but `.env` is excluded.
* **Mac/Linux:** Open terminal in the project folder and run:
  `zip -r omnibalance.zip . -x "*.git*" -x "node_modules/*" -x ".env"`

> **Security note:** The Web Installer generates a fresh `APP_KEY` automatically for each installation. No sensitive credentials from your development machine are ever shipped to clients.

---

## ☁️ Step 3: Hybrid Deployment Layouts (Mode A, Mode C, or Legacy A+B)

Choose the layout that matches your web server:

1. **Mode A — `public/` DocumentRoot (Preferred & Recommended):**
   Point your domain's web-server `DocumentRoot` directly to `<project>/public`. Only `public/` files (`index.php`, `.htaccess`, `build/`, `assets/`, `manifest.json`, `robots.txt`, `sw.js`) are web-addressable; `.env`, `vendor/`, `app/`, `storage/`, and `database/` stay strictly outside the web root.
2. **Mode C — Separate `public_html` Sibling Layout (Preferred Shared-Hosting Fallback):**
   When your host forces `public_html` as DocumentRoot, extract the Mode C archive so `omnibalance_private/` sits **outside** `public_html/` (e.g., `/home/account/omnibalance_private/` and `/home/account/public_html/`). `public_html/index.php` loads Composer and Laravel from `../omnibalance_private/`.
3. **Mode B — Direct Project Root (Legacy Apache Compatibility Only — Residual Risk):**
   If you extract the A+B archive directly into an Apache project root with verified `AllowOverride All` and `mod_rewrite`, the root `.htaccess` and `index.php` route traffic while denying private paths. **Residual risk:** `.htaccess` files do not apply to Nginx and private directories remain physically inside the DocumentRoot, so Mode A or Mode C is always preferred.

> ### Mode C Release Reminder (Matched Private + `public_html` Upgrades & Rollbacks)
> Whenever upgrading or rolling back a **Mode C** deployment (`omnibalance_private/` + `public_html/`), **always publish both halves as a matched pair** before reopening traffic:
> 1. **Why matched-pair publishing matters:** A new Blade view rendered from `omnibalance_private/resources/views/` can emit UI markup or asset references whose JS handlers or Vite manifest/build hashes live inside `public_html/build/` and `public_html/assets/`. Updating only one half leaves mismatched HTML and browser scripts.
> 2. **Upgrade / Rollback checklist:** Preserve existing `omnibalance_private/.env`, `APP_KEY`, database, and `omnibalance_private/storage/` untouched; check database migration compatibility (`php artisan migrate:status`) before rolling back; replace code in `omnibalance_private/` and stage the matching `public_html/` (`index.php`, `.htaccess`, `build/`, `assets/`, `manifest.json`, `sw.js`) atomically; run `php artisan optimize:clear`; and verify CSS/JS assets plus login/dashboard interactions afterward. See [deployment/checks/security-probes.md](deployment/checks/security-probes.md).
> 3. **In-app ZIP Updater disabled in Mode C:** Because `SystemZipUpdater` can only write inside `omnibalance_private/`, it automatically refuses single-half updates when Mode C is active.

## ⚙️ Step 4: Web Installation & Token Gate

You will not need to touch any code or run Composer/Artisan on the server:

1. Create an empty MySQL Database and Database User from your hosting control panel (or choose SQLite during setup).
2. Open your domain in the browser — OmniBalance redirects automatically to `/install` and creates a one-time cryptographically random access code inside `omnibalance_private/storage/app/private/installer-token` (or `<project>/storage/app/private/installer-token`).
3. **Step 0 (Server Code Check):** Open that file from your hosting **File Manager** (never exposed via HTTP), copy the code, and submit it in the `/install` unlock form.
4. **Step 1–3 (Requirements, Database, Admin Setup):** Verify PHP checks, test/save database credentials, and create the Super Administrator. Upon completion, `.env`, `APP_KEY`, and `CRON_SECRET` are finalized, `storage/installed` is written, `installer-token` is deleted, and all `/install*` routes lock permanently.
5. **Step 4 (Cron & Queue Setup):** In **Admin → Global Settings → Cron Job Setup**, pick **one** method (Direct PHP CLI recommended, or cURL/Wget Bearer URL cron) and verify the **Scheduler Health** card turns **Running**.

---

## 🧪 Testing (For Developers)

The project ships with a PHPUnit suite (Feature + Unit) that runs against an in-memory SQLite database — no configuration or `.env` required.

```bash
composer install            # make sure dev dependencies are present
vendor/bin/phpunit          # run the full suite
```

Coverage includes: tenant isolation (a user cannot touch another user's items, stock, logs, or consumption), authentication (register/login/suspension/admin routing), password reset, goals & water-cap behaviour, sleep-hour derivation, calorie estimation, account export/deletion (incl. last-admin protection), the cron token guard, and a smoke test that renders every page.

> Dates are cast as `date:Y-m-d` so they store identically on MySQL and SQLite, which keeps `firstOrCreate`-by-date behaviour consistent across both engines.

---

## 🔐 PHP-FPM-safe URL cron

The `/cron/run` endpoint is protected by `CRON_SECRET`. The admin panel generates complete cURL and Wget commands that send the token using an **`Authorization: Bearer`** header, include network timeouts, and require no manual editing.

The endpoint does **not** run `schedule:run` inside the web request. It authenticates the request, applies a short duplicate-launch gate, starts `php artisan cron:run` in a detached PHP CLI process, and immediately returns **HTTP 202**. The CLI command applies a second lock around the complete scheduler tick.

The previous `X-Cron-Token` header and `?token=` query parameter remain accepted temporarily for migration, but new cron commands do not expose the secret in the URL. Use only one cron method: direct PHP CLI, cURL, or Wget. URL cron requires at least one available process-launch function: `exec`, `proc_open`, or `shell_exec`; otherwise it returns HTTP 503 instead of fake success.

Background output is written to `storage/logs/background-artisan.log`. For Webuzo, set `PHP_CLI_BINARY=/usr/local/apps/php84/bin/php` only when automatic detection does not select the correct PHP CLI version.

---

---

## ⬆️ System Updates from Admin ZIP

Admins can now install trusted application updates without FTP/manual file replacement:

1. Log in as an administrator.
2. Go to **Admin → Global Settings → System Update (.zip)**.
3. Upload the trusted update ZIP.
4. Keep **Create backup first** enabled unless you already created a full server backup.
5. Keep **Run database migrations** enabled when the update includes new migrations.
6. Click **Install Update ZIP**.

The updater validates the ZIP, strips one wrapping folder when present, skips protected runtime data (`.env`, `storage/`, generated cache files), creates a pre-update backup in `storage/app/private/system-backups/`, copies the update files, runs `php artisan optimize:clear`, and optionally runs `php artisan migrate --force`.

> Security note: ZIP updates can replace PHP code. Only upload update packages you created yourself or received from a trusted developer.

---

## ☁️ Cloudflare Cache Bypass

Dynamic pages/actions now send Cloudflare-aware no-store headers from both `.htaccess` and Laravel middleware:

```http
Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private
CDN-Cache-Control: no-store
Cloudflare-CDN-Cache-Control: no-store
Surrogate-Control: no-store
```

Protected paths include admin, installer, auth pages, dashboard/user pages, AJAX actions, PWA resume, push subscriptions, and cron. Static `/build` and `/assets` files remain long-cacheable for performance, while `sw.js` and `manifest.json` are forced to revalidate so users receive app updates quickly.

If Cloudflare previously cached an old admin/login/dashboard response, purge that old cache once after deploying this version. New responses will carry the bypass headers automatically.


## 🛠 Troubleshooting

### PWA / Service Worker

* **The installed PWA shows the wrong login state:**
    The app keeps its authoritative auth state in IndexedDB and reconciles it against the server on every launch, so login and logout persist reliably even if the OS force-stops the app. If a device ever gets stuck on an old version, open the app **online** and reload once so the latest service worker can take over, or reinstall the PWA. As a last resort, use *Clear site data* in the browser and log in again.
* **Buttons / toggles (water, prayer, fasting, delete, copy, etc.) do nothing:**
    The app relies on inline `onclick`/`onchange` handlers, which are governed by the CSP `script-src-attr 'unsafe-inline'` directive. **Do not remove it** — tightening that directive blocks every inline handler and the buttons silently stop working.
* **Offline Syncing isn't working:**
    Background sync requires a modern browser that supports the `ServiceWorkerRegistration.sync` API (like Chrome/Edge for Android). On iOS, offline logs are queued optimistically but may require the app to be reopened while online to fully flush the IndexedDB queue.
* **Push Notifications aren't prompting/working:**
    Web Push Notifications *strictly* require an active SSL certificate. Ensure your site is loaded via `https://` and not `http://`. Also, ensure `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` exist in your `.env` file.

### Styling / Build

* **New Tailwind utility classes or custom styles aren't applying:**
    The CSS is **prebuilt and purged** at build time — classes that don't exist in the source when `npm run build` runs are stripped out. Either rebuild (`npm run build`) after adding markup that uses them, or use inline `style="…"` for one-off styles.

### Server / Install

* **Automated Reminders or Low-Stock Alerts not sending:**
    Ensure the Cron Job (Step 4 above) is active. The system uses this to check user preferences and inventory thresholds every minute. Also, check if the user has opted out via the "Bedtime Notification" toggle.
* **500 Internal Server Error immediately after extraction:**
    Check your `.htaccess` file. Make sure your server supports `mod_rewrite`. Ensure the PHP version assigned to the subdomain is at least 8.2.
* **Installer cannot write to `.env`:**
    If your server has strict permissions, the script might fail to modify `.env`. In this case, ensure the `.env` file you extracted has `644` or `775` permissions via your File Manager.
* **Database Error 150 (Foreign Key Constraint):**
    Ensure the default Laravel `0001_01_01_000000_create_users_table.php` migration exists in your `database/migrations` folder so it runs before the Items and Logs migrations.
* **Edits to Blade views or code aren't taking effect on the live site:**
    Laravel compiles and caches views, config, and routes. After replacing files on the server, clear the caches:
    ```
    php artisan view:clear
    php artisan optimize:clear
    ```
    If a change *still* doesn't appear (the served HTML keeps showing old markup), **PHP OPcache** is holding the previously compiled files — reload PHP to flush it (restart PHP-FPM, or switch the subdomain's PHP version off and back in your hosting panel). To confirm what the server is actually serving, request the page directly (`curl -s https://yourdomain/ | grep something-you-changed`) — this bypasses the browser and service-worker caches so you can tell a server-side cache from a client-side one. Remember the service worker (`sw.js`) and the page HTML are deployed separately: bumping the SW does not ship Blade changes, and vice-versa.