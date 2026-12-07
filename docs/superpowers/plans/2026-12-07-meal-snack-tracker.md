# 5-Slot Meal & Snack Tracker Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a 5-slot daily Meal & Snack Tracker (`breakfast`, `mid_morning`, `lunch`, `evening_snack`, `dinner`) with saved food presets, instant one-off quick logging, everyday Bangladeshi default foods, macro/goal aggregation, exports, and offline PWA sync without modifying existing daily checklist/stock tracking.

**Architecture:** Introduce two user-owned models (`UserFood` and `MealLog`, mirroring `UserActivity` and `ExerciseLog`) plus `DefaultFoodSeeder` for everyday Bangladeshi staples and snacks. `DashboardController` (or `MealLogController`) handles slot-based logging, one-off optional-macro entries, and combined macro totals, while `FoodController` manages `/foods` CRUD and `sw.js`/`ProfileController`/`AnalyticsController` extend offline sync and exports.

**Tech Stack:** Laravel 11, PHP 8.5, SQLite/MySQL, Blade + prebuilt Tailwind CSS (`build/assets/app-kZaJz0HH.css`), Service Worker (`sw.js`), PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-12-07-meal-snack-tracker-design.md`

## Global Constraints

- Do NOT modify or migrate away existing `items` or `consumption_logs` behavior (`stock`, `low_stock_threshold`, daily progress bar, `unique(user_id, item_id, consumed_date)`).
- Must work identically on SQLite and MySQL (`date:Y-m-d` casting on date columns).
- Strictly scope all `UserFood` and `MealLog` reads/writes/deletes to `Auth::id()` (`404`/`422` on cross-tenant IDs).
- Validate logged `date` against user's local `today` (timezone-aware, never allow future dates).
- All inline `<script>` and `<style>` blocks must include `nonce="{{ $cspNonce }}"`; reuse Tailwind classes already in `build/assets/app-kZaJz0HH.css` (`node_modules` is not present).
- Bilingual (`en` and `bn`) labels in `resources/lang/en/messages.php` and `resources/lang/bn/messages.php`, dark mode support, and offline PWA queuing in `sw.js`.

## Review Focus

- **Future-date logging across user timezones:** Logging a meal with tomorrow's date in user's local timezone must fail with `422`.
- **Deleted/edited preset history preservation:** Deleting a `UserFood` preset must keep historical `MealLog` rows intact (`user_food_id = null`, snapshot `food_name` & macros preserved).
- **One-off food with blank optional fields & "save for later":** Submitting only `food_name` + `meal_slot` + `date` (no portion, no calories) succeeds with zero macro inflation; checking `save_to_presets` creates a `UserFood` entry.
- **Cross-tenant ID rejection:** Passing another user's `user_food_id` on `POST /log-meal` or another user's `meal_log` / `user_food` ID on update/toggle/delete returns `404`/`422` without mutating owner data.
- **Checklist & macro isolation:** Meal logging/deletion never alters `items.stock`, `consumption_logs`, or `completedItems`/`totalItems`, while `macros` & `goalProgress` sum both `ConsumptionLog` and `MealLog` macros.

---

### Task 1: Schema, Models & Bangladeshi Default Foods Seeder

**Files:**
- Create: `database/migrations/2026_12_07_000001_create_user_foods_table.php`
- Create: `database/migrations/2026_12_07_000002_create_meal_logs_table.php`
- Create: `app/Models/UserFood.php`
- Create: `app/Models/MealLog.php`
- Create: `database/seeders/DefaultFoodSeeder.php`
- Modify: `app/Models/User.php` (add `foods()` and `mealLogs()` relationships)
- Modify: `app/Http/Controllers/AuthController.php` (inject `DefaultFoodSeeder` on registration)
- Modify: `app/Http/Controllers/InstallerController.php` (inject `DefaultFoodSeeder` on admin setup)
- Test: `tests/Feature/MealTrackingTest.php`

**Interfaces:**
- Produces:
  - `UserFood` (`$fillable`: `user_id`, `name`, `icon`, `default_slot`, `default_portion`, `calories`, `protein`, `carbs`, `fats`, `is_active`; `$casts`: `is_active => boolean`, macro decimals as floats/decimals)
  - `MealLog::SLOTS` constant = `['breakfast', 'mid_morning', 'lunch', 'evening_snack', 'dinner']`
  - `MealLog` (`$fillable`: `user_id`, `user_food_id`, `date`, `meal_slot`, `food_name`, `portion`, `quantity`, `calories`, `protein`, `carbs`, `fats`, `notes`; `$casts`: `date => date:Y-m-d`)
  - `DefaultFoodSeeder::getDefaultFoods(): array`
  - `User::foods(): HasMany` and `User::mealLogs(): HasMany`

- [ ] **Step 1: Write failing tests for models, relationships, cascade/nullOnDelete, and DefaultFoodSeeder**
  In `tests/Feature/MealTrackingTest.php`, test:
  - `test_default_bangladeshi_foods_are_seeded_on_registration`: registers a user via `POST /register` and asserts `user_foods` has rows including `ভাত`, `মুরগির মাংস`, `গরুর মাংস`, `চা` / `দুধ চা / রঙ চা`.
  - `test_deleting_user_food_preserves_meal_log_history`: creates a `UserFood` and `MealLog` linked via `user_food_id`, deletes `UserFood`, asserts `meal_logs` still exists with `user_food_id === null` and `food_name` intact.
- [ ] **Step 2: Run test to verify it fails**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php`
  Expected: FAIL (classes/tables do not exist).
- [ ] **Step 3: Create migrations, `UserFood`, `MealLog`, `DefaultFoodSeeder`, and wire `User`, `AuthController`, `InstallerController`**
  - In `create_user_foods_table.php`: create `user_foods` with `['user_id', 'is_active']` index, and backfill `DefaultFoodSeeder::getDefaultFoods()` for existing users who have `0` rows in `user_foods` (safe for fresh/empty DBs where `users` is empty too).
  - In `create_meal_logs_table.php`: create `meal_logs` with `user_food_id` nullable FK `nullOnDelete()`, `['user_id', 'date']` index.
  - Define `MealLog::SLOTS` and `MealLog::slotLabels()` helper for clean EN/BN lookup.
- [ ] **Step 4: Run test to verify it passes**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php`
  Expected: PASS.

---

### Task 2: Meal Logging & Deletion Endpoints + Macro Aggregation

**Files:**
- Modify: `routes/web.php` (add `/log-meal` and `/delete-meal/{id}` inside verified auth group)
- Modify: `app/Http/Controllers/DashboardController.php` (aggregate `meal_logs` macros into `$macros` & `$goalProgress`, pass `$mealLogs`, `$savedFoods`, `$mealSlots`, `$activeMealSlot`; add `logMeal()` and `deleteMeal()`)
- Test: `tests/Feature/MealTrackingTest.php` and `tests/Feature/TenantIsolationTest.php`

**Interfaces:**
- Consumes: `UserFood`, `MealLog::SLOTS`, `User::foods()`, `User::mealLogs()`
- Produces:
  - Route `meal.log` (`POST /log-meal`, `throttle:60,1`)
  - Route `meal.delete` (`POST /delete-meal/{id}`, `throttle:30,1`)
  - `DashboardController::index()` view variables: `$mealLogs` (collection for `$currentDate`), `$savedFoods` (active `user_foods`), `$defaultMealSlot` (string based on user's local hour), `$macros` (sum of `ConsumptionLog` + `MealLog`)

- [ ] **Step 1: Write failing tests covering logging, optional fields, macros, timezone date guard, and tenant isolation**
  - `test_user_can_log_saved_food_into_multiple_slots_same_day` (e.g. `রুটি` in `breakfast` and `dinner`, `quantity` multiplier scales macros, `items.stock` & `consumption_logs` untouched)
  - `test_user_can_quick_log_one_off_food_with_only_name_and_optional_save_to_presets` (null portion & calories -> succeeds, `save_to_presets = true` creates `UserFood`, `save_to_presets = false` does not)
  - `test_meal_macros_add_to_dashboard_daily_macros_and_goal_progress` (creates both a `ConsumptionLog` and a `MealLog` with calories/protein, asserts dashboard view displays combined totals)
  - `test_meal_logging_rejects_future_date_in_user_timezone` (returns 422)
  - `test_user_cannot_log_another_users_food_or_delete_another_users_meal_log` (returns 404/422, owner data intact)
- [ ] **Step 2: Run tests to verify they fail**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php`
  Expected: FAIL (routes/methods undefined).
- [ ] **Step 3: Implement routes, `DashboardController::logMeal()`, `DashboardController::deleteMeal()`, and macro aggregation in `DashboardController::index()`**
  - Validate `date` against `Carbon::today($userTimezone)->toDateString()` so timezone edge cases are exact.
  - Validate `meal_slot` in `MealLog::SLOTS`.
  - Support both JSON (`expectsJson()`) and standard redirect responses so AJAX UI and non-JS form posts both work cleanly.
  - Extract a small private helper `computeDailyMacros(User $user, string $dateString, $items, $logQuantities): array` to keep `index()` and JSON responses DRY.
- [ ] **Step 4: Run tests to verify they pass**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php tests/Feature/TenantIsolationTest.php`
  Expected: PASS.

---

### Task 3: Saved Foods CRUD Controller & Management View (`/foods`)

**Files:**
- Create: `app/Http/Controllers/FoodController.php`
- Create: `resources/views/foods/index.blade.php`
- Modify: `routes/web.php` (add `foods` resource + `foods/{id}/toggle-active`)
- Test: `tests/Feature/MealTrackingTest.php` and `tests/Feature/PageRenderTest.php`

**Interfaces:**
- Consumes: `UserFood`, `MealLog::SLOTS`
- Produces:
  - Routes: `foods.index`, `foods.store`, `foods.update`, `foods.destroy`, `foods.toggle`

- [ ] **Step 1: Write failing tests for Saved Foods CRUD, toggle-active, and tenant isolation**
  - `test_user_can_create_update_toggle_and_delete_saved_food`
  - `test_user_cannot_modify_or_delete_another_users_saved_food` (asserts 404)
  - Update `PageRenderTest` (or add test in `MealTrackingTest`) asserting `GET /foods` renders HTTP 200.
- [ ] **Step 2: Run tests to verify they fail**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php`
  Expected: FAIL.
- [ ] **Step 3: Implement `FoodController` and `resources/views/foods/index.blade.php`**
  - Mirror `ActivityController` & `resources/views/activities/index.blade.php` UX: clean card list, modal for Add/Edit (`icon`, `name`, `default_slot`, `default_portion`, optional `calories`/`protein`/`carbs`/`fats`), toggle active/inactive button, delete confirmation with SweetAlert2, CSP `$cspNonce`, dark mode compatibility.
- [ ] **Step 4: Run tests to verify they pass**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php tests/Feature/PageRenderTest.php`
  Expected: PASS.

---

### Task 4: Dashboard 5-Slot Meal & Snack UI, Bilingual Translations & Offline Sync

**Files:**
- Modify: `resources/views/dashboard/index.blade.php` (add **Daily Meals & Snacks** card + JS handlers with `$cspNonce`)
- Modify: `resources/lang/en/messages.php` and `resources/lang/bn/messages.php` (add meal tracker & slot keys)
- Modify: `sw.js` (add `/log-meal` to offline sync POST routes and bump `CACHE_NAME` to `'omnibalance-v27'`)
- Test: `tests/Feature/MealTrackingTest.php`

**Interfaces:**
- Consumes: `route('meal.log')`, `route('meal.delete', ...)`, `route('foods.index')`, `$mealLogs`, `$savedFoods`, `$defaultMealSlot`
- Produces: Interactive 5-slot dashboard card supporting 1-tap saved food chips, quick one-off form (`food_name` required, `portion` & `calories` optional, `save_to_presets` checkbox), live slot badge counts & macro summary updates, and offline toast fallback.

- [ ] **Step 1: Write failing feature tests for dashboard meal card rendering and bilingual labels**
  - `test_dashboard_renders_five_meal_slots_saved_foods_and_logged_meals`: verifies all 5 slots, saved food chips, quick-add form, and logged meal rows appear on `/dashboard` in both `en` and `bn` locales.
- [ ] **Step 2: Run test to verify it fails**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php`
  Expected: FAIL.
- [ ] **Step 3: Implement translations, `dashboard/index.blade.php` card & JS, and `sw.js` update**
  - Use only Tailwind classes already present in `build/assets/app-kZaJz0HH.css` (and small `$cspNonce` `<style>` helper if needed for active slot pills) so no Vite rebuild is required.
  - Attach JS listeners cleanly inside `<script nonce="{{ $cspNonce }}">` (no broken inline handlers, handles offline JSON `{ offline: true }` response via `showOfflineToast()` and optimistic UI update).
- [ ] **Step 4: Run tests to verify they pass**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php`
  Expected: PASS.

---

### Task 5: Data Exports (`ProfileController::exportData`, CSV & PDF) & Full Suite Verification

**Files:**
- Modify: `app/Http/Controllers/ProfileController.php` (include `foods` and `mealLogs` in `$exportRelations` and `exportData()` payload)
- Modify: `app/Http/Controllers/AnalyticsController.php` (include `meal_logs` in `exportCsv()` rectangular output and `exportPdf()`)
- Modify: `resources/views/exports/monthly_report.blade.php` (add `Meals & Snacks` section table)
- Test: `tests/Feature/MealTrackingTest.php` and `tests/Feature/ProfileTest.php`

**Interfaces:**
- Consumes: `User::foods()`, `User::mealLogs()`, `MealLog::slotLabels()`
- Produces: Updated JSON export, rectangular CSV export (`Date, Item Name, Category, Quantity, Calories, Protein (g), Source, Meal Slot, Portion`), and monthly PDF `Meals & Snacks` section.

- [ ] **Step 1: Write failing tests for JSON, CSV, and PDF exports including meal logs**
  - `test_profile_export_includes_saved_foods_and_meal_logs`
  - `test_analytics_csv_and_pdf_exports_include_meal_logs`: asserts CSV has header `Source`, `Meal Slot`, `Portion` and meal row data, and PDF endpoint returns 200 OK.
- [ ] **Step 2: Run tests to verify they fail**
  Run: `php vendor/bin/phpunit tests/Feature/MealTrackingTest.php tests/Feature/ProfileTest.php`
  Expected: FAIL.
- [ ] **Step 3: Implement export updates in `ProfileController`, `AnalyticsController`, and `monthly_report.blade.php`**
- [ ] **Step 4: Run full PHPUnit test suite and verify everything passes**
  Run: `php vendor/bin/phpunit`
  Expected: All existing and new tests PASS.
