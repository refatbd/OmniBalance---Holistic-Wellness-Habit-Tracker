# OneID Universal Relying Party Integration Plan (OmniBalance)

> **For agentic workers:** Implementing via Native inline execution with TDD and full verification.

**Goal:** Integrate OneID OpenID Connect (OAuth 2.1 + PKCE S256), Tri-Mode Authentication (`local_only`, `hybrid`, `oneid_only`), strict Native Admin Isolation with configurable secret login URL, Universal Mandatory Phone Gate (`EnsurePhoneProvided`), 250-Country Searchable Picker + Cloudflare GeoIP, Cloudflare Turnstile, Disposable Email Blocker, Bidirectional Provisioning Sync, and HMAC Webhook Kill-Switch into OmniBalance.

**Architecture:** All OneID & security parameters live in `settings` (with `Crypt` encryption for secrets) and default safely to `local_only` + disabled OneID until configured in Admin Settings. Customer auth (`/login`, `/register`, `/auth/oneid/*`, `/auth/complete-phone`) respects Tri-Mode & Phone Gate, while Admin auth is completely isolated via `AdminLoginController` on a configurable secret path (default `/secret-admin-portal`, returning `404` on `/admin/login`).

**Spec:** `M:\Codenew\DD\OneID-v2.1.3-production\ONEID_CLIENT_INTEGRATION_GUIDE.md`

---

### Task 1: Schema, Encrypted Settings Helpers, Geo (`CountryData`), & Disposable Email Blocker
- Migration `2026_12_07_100001_add_oneid_fields_to_users_table.php`
- `User` `$fillable` updates (`oneid_sub`, `phone_country_code`, `phone`, `country`)
- `Setting` helpers (`getValue`, `setValue`, `getSecret`, `setSecret`)
- `App\Services\Geo\CountryData` (all 250 ISO entries + `detectVisitorCountry`)
- `App\Services\DisposableEmailService` (all 400+ domains + custom blacklist) + `App\Rules\NotDisposableEmail`
- Tests in `tests/Feature/OneIdIntegrationTest.php`

### Task 2: `OneIdService`, `OneIdProvisioningService`, `TurnstileRule`, `x-turnstile`, `SecurityHeaders` & `CacheBypassSettings`
- `App\Services\OneId\OneIdService` (Discovery caching + stale fallback + `idp_hint_providers_supported` / details)
- `App\Services\OneId\OneIdProvisioningService` (`syncLocalUserToOneId`, `provisionWithPassword`, `updatePassword`, `updateProfile`, `sendPasswordReset`, `suspend`, `unsuspend`, `delete`)
- `App\Rules\TurnstileRule` & `resources/views/components/turnstile.blade.php`
- `SecurityHeaders` (dynamic Turnstile CSP `script-src` / `frame-src`), `CacheBypassSettings` (OIDC/webhook/phone paths), `sw.js` (`isNeverCachePath` + cache bump)

### Task 3: Admin Settings (`OneIdSettingsController`), `⚡ Test Connection`, Secret Admin Login (`AdminLoginController`), & Admin User Sync
- `Admin\OneIdSettingsController` (`update`, `testConnection`)
- `Admin\AdminLoginController` + `resources/views/admin/auth/login.blade.php`
- Configurable secret admin login route (`admin_login_path`, default `secret-admin-portal`), `/admin/login` returns `404`
- `Admin\UserController` user creation/update/suspend/delete synced with `OneIdProvisioningService`
- Admin Settings UI card (`resources/views/admin/settings.blade.php`)

### Task 4: Tri-Mode Customer Auth, OIDC PKCE Callback, Dynamic Social Buttons, Searchable Country Picker & Mandatory Phone Gate
- `resources/views/components/social-button.blade.php` (WCAG light/dark)
- `resources/views/components/country-phone-picker.blade.php` (vanilla JS + `$cspNonce`)
- `Auth\OneIdCallbackController` (PKCE S256 + `state` + JIT user + starter seeders + phone gate)
- `AuthController` Tri-Mode login/register, shadow sync, Turnstile, Disposable Email check, zero admin links
- `EnsurePhoneProvided` middleware + `Auth\PhoneCompletionController` + `resources/views/auth/complete-phone.blade.php`
- Reverse mobile & password sync in `ProfileController` & `ResetPasswordController`

### Task 5: Central Revocation Webhook (`/api/webhooks/oneid`), Global Kill-Switch (`CheckAccountRevocation`) & Localization
- `Api\OneIdWebhookController` (HMAC-SHA256 verification, purge `sessions` + `pwa_resume_tokens`, set revocation cache key)
- `CheckAccountRevocation` middleware + `PwaSessionController` revocation check
- Exempt `api/webhooks/oneid` in `bootstrap/app.php`
- EN & BN translations in `resources/lang/{en,bn}/messages.php`

### Task 6: Migration, Full Test Verification & Live Browser Verification
- Migrate local SQLite DB, run `OneIdIntegrationTest` & `MealTrackingTest` & full PHPUnit suite, verify live pages in browser.
