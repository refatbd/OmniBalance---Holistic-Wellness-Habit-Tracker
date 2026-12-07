# Design Spec: 5-Slot Meal & Snack Tracker (`user_foods` + `meal_logs`)

**Date:** 2026-12-07
**Project:** OmniBalance (Laravel 11, Tailwind CSS, PWA)
**Status:** Draft (Pending User Approval)

---

## 1. Intent & Why

Currently, OmniBalance tracks nutrition through **Food & Supplements** (`items` + `consumption_logs`), which is designed as a daily non-negotiable checklist with stock inventory and a `unique(user_id, item_id, consumed_date)` constraint. While that works well for daily must-have supplements and fixed items (e.g., garlic, dates, egg, honey), it cannot answer:
- *"What did I actually eat for Breakfast, Mid-Morning (~11–12), Lunch, Evening Snack, and Dinner today?"*
- *"How do I tap a regular food I already saved without tracking pantry stock or being blocked from eating it twice in a day?"*
- *"How do I quickly log an occasional/outside food (e.g., সিঙ্গারা, বিরিয়ানি, চা) right now without polluting my permanent list?"*

This feature introduces a dedicated **5-Slot Meal & Snack Tracker** alongside (and without altering) the existing daily routine checklist.

---

## 2. Goals, Non-Goals & Anti-Goals

### Goals
- Track what was eaten across **5 daily meal/snack slots**:
  1. `breakfast` — Morning / Breakfast (সকাল)
  2. `mid_morning` — Mid-Morning Snack / ১১–১২টা (বেলা ১১–১২টা)
  3. `lunch` — Lunch (দুপুর)
  4. `evening_snack` — Evening Snack / সন্ধ্যা (সন্ধ্যা)
  5. `dinner` — Dinner (রাত)
- Support **two effortless logging flows** on the dashboard for the selected date:
  1. **1-Tap Saved Foods (`user_foods`):** Pre-saved regular foods shown as quick-select chips; tapping logs them immediately into the active meal slot.
  2. **Quick One-Off Food (`meal_logs`):** Enter just a food name (with optional portion/quantity text and optional calories) and log it to the active slot in seconds, without adding it to the permanent saved foods list unless the user checks *"Save for later"*.
- Pre-seed new registrations, fresh installs, and existing users with realistic **everyday Bangladeshi foods** (`DefaultFoodSeeder`), including common portions and approximate macros.
- Automatically add any logged meal macros (`calories`, `protein`, `carbs`, `fats`) into the Dashboard's daily **Calories / Protein / Carbs / Fats** card and **Today's Goals** progress bars.
- Support bilingual UI (`en` and `bn`), dark mode, CSP nonces (`$cspNonce`), tenant isolation, and PWA offline queuing (`sw.js`).

### Non-Goals
- Do **not** alter or migrate away existing `items` or `consumption_logs` (daily must-have routine & stock tracking remain 100% untouched).
- Do **not** track pantry stock or low-stock alerts on `user_foods`.
- Do **not** require portion or calorie entry for one-off or saved foods (all nutrition/portion fields beyond food name are optional).
- Do **not** build an external nutrition barcode/API database lookup.

### Anti-Goals
- Forcing users to enter calories/grams before logging a snack (would defeat 2-second quick logging).
- Polluting the saved foods list with one-off foods by default.
- Counting meal logs against the `Food & Supplements` daily completion progress bar or monthly routine streak.

---

## 3. Constraints

- **Database Compatibility:** Must work identically on both **SQLite** and **MySQL** (same date casting `date:Y-m-d` convention used across `ExerciseLog`, `WaterLog`, etc.).
- **Multi-Tenant Isolation:** Every `user_foods` and `meal_logs` read/write/delete must be strictly scoped to `Auth::id()`.
- **Date Guard:** Logging must validate against future dates using the user's configured timezone (never `before_or_equal:today` in server UTC if user timezone differs, or consistent with user's local today).
- **Security & CSP:** All inline `<script>` blocks must carry `nonce="{{ $cspNonce }}"` (avoid inline `onclick="..."` if CSP blocks or match existing dashboard pattern cleanly with event delegation / nonce scripts). All POST/DELETE endpoints require CSRF + `auth` + `verified` middleware + rate limiting.
- **PWA Offline Sync:** `sw.js` must support offline queuing for meal logging (just like `/log-exercise`) and bump `CACHE_NAME`.
- **Root-Directory Hosting:** No Vite rebuild assumption if static Blade/Tailwind CDN or prebuilt assets are used—verify how CSS is served before using new Tailwind classes (if precompiled CSS is used, check `resources/css` / `build/`).

---

## 4. Approaches Considered

1. **Approach 1 (Selected): Dedicated `user_foods` + `meal_logs` tables (mirroring `user_activities` + `exercise_logs`)**
   - Clean separation between daily must-have checklist (`items`/`consumption_logs`) and multi-slot meal tracking (`user_foods`/`meal_logs`).
   - Allows logging the same food in multiple slots on the same day, preserves historical log names/macros if a preset is edited/deleted, and keeps `AnalyticsController` routine streaks & `SendLowStockAlerts` completely safe.
   - Trade-off: Adds 2 new tables and a `Saved Foods` management CRUD page (`/foods`).

2. **Approach 2 (Rejected): Extend `items` + `consumption_logs` with `item_type` & `meal_slot`**
   - Rejected because dropping `unique(user_id, item_id, consumed_date)` and mixing casual meals into `items` threatens stock logic, daily completion percentages, low-stock alerts, and calendar completion calculations across controllers and tests.

3. **Approach 3 (Rejected): `meal_logs` only with recent auto-suggestions (no `user_foods` table)**
   - Rejected because users explicitly want curated pre-saved regular foods (including default Bangladeshi staples with optional macros) that remain available even when not recently eaten.

---

## 5. Architecture & Design Details

### 5.1 Database Schema

#### Table: `user_foods` (`App\Models\UserFood`)
- `id` (PK)
- `user_id` (FK -> `users.id`, cascade delete)
- `name` (`string`) — e.g., `ভাত`, `মুরগির মাংস`, `গরুর মাংস`, `রুটি`, `চা`
- `icon` (`string`, nullable) — e.g., `🍚`, `🍗`, `🥩`
- `default_slot` (`string(32)`, nullable) — optional hint (`breakfast`, `mid_morning`, `lunch`, `evening_snack`, `dinner`, or `null` for any slot)
- `default_portion` (`string(100)`, nullable) — e.g., `১ প্লেট`, `২ পিস`, `১ কাপ`
- `calories` (`decimal(8,2)`, nullable)
- `protein` (`decimal(8,2)`, nullable)
- `carbs` (`decimal(8,2)`, nullable)
- `fats` (`decimal(8,2)`, nullable)
- `is_active` (`boolean`, default `true`)
- `timestamps`

#### Table: `meal_logs` (`App\Models\MealLog`)
- `id` (PK)
- `user_id` (FK -> `users.id`, cascade delete)
- `user_food_id` (nullable FK -> `user_foods.id`, `nullOnDelete`)
- `date` (`date`, indexed with `user_id`)
- `meal_slot` (`string(32)`) — enum-validated: `breakfast`, `mid_morning`, `lunch`, `evening_snack`, `dinner`
- `food_name` (`string`) — snapshot name (so history stays intact if `user_foods` row changes/deletes)
- `portion` (`string(100)`, nullable)
- `quantity` (`decimal(6,2)`, default `1`) — multiplier (e.g., `1`, `1.5`, `2`) when multiplying preset macros or quick servings
- `calories` (`decimal(8,2)`, nullable) — snapshot total calories for this log entry
- `protein` (`decimal(8,2)`, nullable)
- `carbs` (`decimal(8,2)`, nullable)
- `fats` (`decimal(8,2)`, nullable)
- `notes` (`string(255)`, nullable)
- `timestamps`

Index: `['user_id', 'date']` on `meal_logs`, and `['user_id', 'is_active']` on `user_foods`.

### 5.2 Default Bangladeshi Foods Seeder (`Database\Seeders\DefaultFoodSeeder`)
Static `getDefaultFoods()` method (matching `DefaultItemSeeder` & `DefaultActivitySeeder`):
- **Staples / Main Meals:**
  - `🍚 ভাত` (`১ প্লেট`, default_slot: `lunch`, ~260 kcal, P: 5g, C: 56g, F: 0.5g)
  - `🫓 রুটি` (`২ পিস`, default_slot: `breakfast`, ~210 kcal, P: 6g, C: 42g, F: 1.5g)
  - `🍲 খিচুড়ি` (`১ বাটি`, default_slot: `lunch`, ~320 kcal, P: 10g, C: 52g, F: 7g)
  - `🍛 ডাল` (`১ বাটি`, default_slot: `lunch`, ~120 kcal, P: 7g, C: 18g, F: 2g)
  - `🍗 মুরগির মাংস` (`১ বাটি / ২ পিস`, default_slot: `lunch`, ~240 kcal, P: 26g, C: 4g, F: 13g)
  - `🥩 গরুর মাংস` (`১ বাটি / ২ পিস`, default_slot: `dinner`, ~290 kcal, P: 25g, C: 3g, F: 19g)
  - `🐟 মাছ` (`১ পিস`, default_slot: `lunch`, ~190 kcal, P: 22g, C: 2g, F: 10g)
  - `🍳 ডিম ভাজা / অমলেট` (`১ পিস`, default_slot: `breakfast`, ~110 kcal, P: 7g, C: 1g, F: 8g)
  - `🥗 সবজি / ভাজি` (`১ বাটি`, default_slot: `lunch`, ~110 kcal, P: 3g, C: 14g, F: 5g)
  - `🥔 আলু ভর্তা` (`১ চামচ/সার্ভিং`, default_slot: `breakfast`, ~115 kcal, P: 2g, C: 20g, F: 3g)
- **Mid-Morning & Evening Snacks (১১–১২টা / সন্ধ্যা):**
  - `☕ দুধ চা / রঙ চা` (`১ কাপ`, default_slot: `evening_snack`, ~70 kcal, P: 2g, C: 10g, F: 2g)
  - `🍪 বিস্কুট` (`২–৩ পিস`, default_slot: `mid_morning`, ~90 kcal, P: 1.5g, C: 14g, F: 3.5g)
  - `🥣 মুড়ি / চিড়া` (`১ বাটি`, default_slot: `evening_snack`, ~130 kcal, P: 3g, C: 28g, F: 0.5g)
  - `🍌 ফলমূল (মৌসুমি)` (`১ সার্ভিং`, default_slot: `mid_morning`, ~90 kcal, P: 1g, C: 22g, F: 0.3g)
  - `🥟 সিঙ্গারা / নাস্তা` (`১ পিস`, default_slot: `evening_snack`, ~180 kcal, P: 3g, C: 22g, F: 9g)
  - `🥛 দুধ` (`১ গ্লাস`, default_slot: `dinner`, ~150 kcal, P: 8g, C: 12g, F: 8g)

**Injection points:**
- `AuthController::register()` -> inject `DefaultFoodSeeder::getDefaultFoods()` for new users.
- `InstallerController::processAdminSetup()` -> inject for initial admin.
- Migration backfill: in the `create_user_foods_table` migration (or a dedicated idempotent backfill step in it), seed `DefaultFoodSeeder::getDefaultFoods()` for any existing users who have zero `user_foods` rows, so existing accounts get the Bangladeshi foods immediately upon upgrading.

### 5.3 Routes & Controllers

#### `DashboardController` (add meal logging endpoints, or dedicated `MealLogController` — builder choice, keep routes clean):
- `POST /log-meal` (`meal.log`, throttled `60,1`)
  - Accepts: `date`, `meal_slot` (required, in 5 slots), either `user_food_id` (existing saved food owned by user) OR `food_name` (one-off string), optional `portion`, optional `quantity` (default 1), optional `calories`, `protein`, `carbs`, `fats`, optional `notes`, optional `save_to_presets` (`boolean`).
  - If `user_food_id` is passed: loads user's `UserFood`, computes snapshot `food_name`, `portion` (override or `default_portion`), and multiplies macros by `quantity` (if macros are set).
  - If one-off `food_name` is passed: saves `meal_logs` directly with nullable `portion` and nullable `calories`/macros. If `save_to_presets` is true, also creates a `UserFood` entry (`default_slot = meal_slot`, `default_portion = portion`, `calories` = given calories).
  - Returns JSON (`{ success, log, macros, goalProgress }`) for AJAX fetch requests (so dashboard updates smoothly & works offline with `sw.js`), or redirects back with flash for standard form submissions.
- `DELETE /delete-meal/{id}` or `POST /delete-meal/{id}` (`meal.delete`, throttled `30,1`)
  - Verifies ownership (`user_id === Auth::id()`), deletes the `MealLog`, returns JSON or redirects back.

#### `FoodController` (CRUD for Saved Foods, parallel to `ActivityController`):
- `GET /foods` (`foods.index`) — list/search/filter user's saved foods, toggle active, add/edit/delete.
- `POST /foods` (`foods.store`)
- `PUT /foods/{food}` (`foods.update`)
- `DELETE /foods/{food}` (`foods.destroy`)
- `PATCH /foods/{food}/toggle-active` (`foods.toggle`)

### 5.4 Dashboard UI & Interaction (`resources/views/dashboard/index.blade.php`)
Positioned cleanly as a **Daily Meals & Snacks** card (above `Food & Supplements` or right after the Daily Macros card so users immediately see what they ate across the day):
- **5-Slot Pill Selector:**
  - `🌅 সকাল` (`breakfast`), `🕚 ১১–১২টা` (`mid_morning`), `☀️ দুপুর` (`lunch`), `🌇 সন্ধ্যা` (`evening_snack`), `🌙 রাত` (`dinner`)
  - Each pill shows a subtle badge count of items logged in that slot today (e.g., `সকাল (2)`).
  - Default active slot on page load is automatically chosen from the user's current local hour (e.g., <10:30 -> `breakfast`, 10:30–12:45 -> `mid_morning`, 12:45–16:30 -> `lunch`, 16:30–19:30 -> `evening_snack`, >=19:30 -> `dinner`), while clicking any slot switches immediately.
- **Quick-Select Saved Foods Strip:**
  - Horizontal scrollable chips (matching `savedActivities` UX) showing foods matching the active slot first (or all active foods via a quick `সব দেখুন` / `Slot` filter toggle), plus a `⚙️ Manage` link to `foods.index`.
  - Clicking a saved food chip immediately logs it to the currently selected slot via AJAX (updating the slot list, badge count, and top Macro summary live without full page reload; falls back to offline toast when offline).
- **One-Off Quick Add Inline Form:**
  - Compact single-row form: `[খাবারের নাম...]` (required) + `[পরিমাণ (ঐচ্ছিক)]` + `[kcal (ঐচ্ছিক)]` + `[+ Add]`, plus a small optional checkbox `"সেভড লিস্টে রাখুন"` (Save for later).
- **Today's Logged Meals List:**
  - Grouped by slot (or showing active slot + expandable/all slots summary for the day) with food name, optional portion, optional kcal badge, and delete button.

### 5.5 Macro Summary, Goals, Exports & Offline Sync
- **Dashboard Macros & Goal Progress (`DashboardController::index`):**
  - Sum `calories`, `protein`, `carbs`, `fats` from **both** `consumption_logs` (daily routine items) **and** `meal_logs` (5-slot meals/snacks, treating `null` macros as `0`).
  - Both the 4-column **Calories / Protein / Carbs / Fats** summary card and **Today's Goals** (`calories`, `protein`) automatically reflect total intake.
- **PWA Offline Sync (`sw.js`):**
  - Add `/log-meal` to the offline-sync-able POST routes in `sw.js` and increment `CACHE_NAME`.
- **Exports (`ProfileController::exportData`, `AnalyticsController`):**
  - Include `user_foods` and `meal_logs` in `ProfileController::exportData()` JSON export.
  - `AnalyticsController::exportCsv()`: keep a valid single rectangular CSV table with the existing first 6 columns intact (`Date, Item Name, Category, Quantity, Calories, Protein (g)`) and append `Source, Meal Slot, Portion` (`Routine` for `ConsumptionLog` rows, `Meal` for `MealLog` rows sorted by date descending).
  - `AnalyticsController::exportPdf()` (`resources/views/exports/monthly_report.blade.php`): add a dedicated `Meals & Snacks` table section for the month (showing Date, Meal Slot, Food, Portion, and Calories when present).

### 5.6 Left to the Builder
- Exact Blade partial organization, controller method extraction, exact calorie estimates for the default Bangladeshi foods, CSS styling details consistent with existing Tailwind theme & dark mode, and comprehensive PHPUnit tests covering multi-slot logging, one-off logging, optional fields, macro aggregation, tenant isolation, and backward compatibility.
