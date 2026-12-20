# NutriHemat REST API v2.1 (*"Cek Sebelum Sendok"* + Standar Integrasi Sistem 04) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use `superpowers:subagent-driven-development` (recommended) or `superpowers:executing-plans` to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build and ship a clean, backwards-compatible Laravel 12 REST API v2.1 in `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` aligned with `01-ide-produk` and Pertemuan 4 (`integrasi04-laravel12`) standards, with full PHPUnit verification, updated API docs & Postman collection, updated `LAPORAN_PROGRES_INTEGRASI.md`, pushed to `https://github.com/Strixx12/nutrihemat-api`, and synced as a new Tab 1-styled tab in Google Doc `17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU`.

**Architecture:** Additive 11-table SQLite schema extending the existing 5 NutriHemat v1 tables (`users`, `foods`, `food_logs`, `daily_nutrition`, `ml_recommendations`) with 6 domain tables (`profiles`, `food_modifiers`, `nutrition_guidelines`, `profile_favorites`, `food_feedbacks`, `meal_check_events`). A single deterministic service (`App\Services\ClinicalGuardService`) serves as the sole clinical source of truth for `meal-check`, `foods/safe`, `logs`, and `ml/recommend`, while Pertemuan 4 authorization (`Policy` + `AuthorizesProfileAccess`, `user_id: missing`, `API Resource`, `DELETE 204`, clean `404`) guards all user-owned resources.

**Architecture Diagram:**

```mermaid
graph TD
    subgraph "Clients & Docs"
        C1["Flutter / Postman / Thunder Client"]
        C2["GitHub Repo + Wiki"]
        C3["Google Doc Tab Baru (v2.1)"]
    end

    subgraph "Laravel 12 REST API (/api/v1 — Sanctum)"
        R["routes/api.php + throttle:api"]
        AUTH["AuthController + ProfileController (Policy 403)"]
        CAT["FoodController + FoodModifierController"]
        MC["MealCheckController"]
        LOG["FoodLogController + ReportController + ProfileFavoriteController"]
        ML["MlRecommendationController"]
        FB["FeedbackController"]
        ADM["AdminCuratorController (role:admin)"]
        GUARD["ClinicalGuardService (1 Pagar Klinis Tunggal)"]
    end

    subgraph "SQLite (11 Tabel Aditif)"
        DB1["users + profiles + profile_favorites"]
        DB2["foods + food_modifiers + nutrition_guidelines"]
        DB3["food_logs + daily_nutrition + ml_recommendations"]
        DB4["food_feedbacks + meal_check_events"]
    end

    C1 -->|Bearer Token| R
    R --> AUTH & CAT & MC & LOG & ML & FB & ADM
    AUTH --> DB1
    CAT --> GUARD
    MC --> GUARD
    LOG --> GUARD
    ML --> GUARD
    GUARD --> DB1 & DB2 & DB3
    MC --> DB4
    FB --> DB4
    ADM --> DB2 & DB4
    R -.->|API Docs + Progress Report| C2 & C3
```

**Tech Stack:** PHP `^8.2` (`8.2.12`), Laravel 12, Laravel Sanctum `^4.0`, SQLite (*zero-config*), PHPUnit 11, Git (`https://github.com/Strixx12/nutrihemat-api`), `gdocs` CLI, Python `3.11` (evidence screenshot generation if needed).

**Spec:** [design-spec.md](file:///C:/Users/Strixx/.gemini/antigravity/brain/eebe3249-cd44-4962-9c16-13f3d3f59853/design-spec.md) *(copied into repo at `docs/superpowers/specs/2026-12-21-nutrihemat-v2-1-api-design.md` in Task 1)*

---

## Global Constraints

- **Target Repo Folder:** `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` (remote `origin` → `https://github.com/Strixx12/nutrihemat-api.git`, branch `main`).
- **Archive Integrity:** NEVER modify or delete `D:\Kuliah\SEMESTER 5\Integrasi Sistem\Latihan\IS_D`, `D:\Kuliah\SEMESTER 5\Integrasi Sistem\integrasi04-laravel12`, or Tab 1 (`t.0`) of Google Doc `17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU`.
- **v1 Backwards Compatibility:** All 7 existing tests in `tests/Feature/NutriHematApiTest.php` MUST pass 100%, including exact `GET /api/v1/foods?search=Tempe` returning 2 items, `POST /api/v1/logs` without `modifiers` yielding `240 kcal / 14g protein` for `food_id = 12`, `DELETE /api/v1/logs/{id}` returning HTTP `200`, and `POST /api/v1/ml/recommend` on `2026-11-02` matching exact v1 contract.
- **Clinical Safety Invariants:**
  - 2-layer GGL + *Strictest Safe Constraint Wins*: General (`50g` sugar / `2000mg` Na / `67g` fat / `20g` sat fat), DM (`≤25g` sugar), HT (`≤1500mg` Na), Cholesterol (`<7%` kcal sat fat), CKD (`0.8 g/kgBB` protein cap).
  - Tempe & Tahu (`is_plant_purine = true`) MUST NEVER be marked Red for Asam Urat; SKM is `topping_pemanis` (not milk); Gula Aren counts as added sugar for DM.
  - ZERO mention or recommendation of KCl salt substitutes or generic potassium/banana boosts.
  - Anti-Health Halo: `positive_tags` MUST be `[]` whenever `status_color === 'red'`; `tinggi_protein` MUST be omitted whenever `has_ckd === true`; max 2 tags shown.
  - Zero free-text medical complaint inputs in feedback endpoints; `alergen_terlewat` auto-escalates to `priority = 'high'`.
  - Safety-Gated Publishing: new items via `POST /api/v1/foods` default to `draft`; publishing requires `source_reference_checked = true`, `allergen_bpom_checked = true`, valid `source_label`, and `sodium_mg > 0` when `requires_nonzero_sodium = true`.
- **Pertemuan 4 API Contract:** Ownership policies return `403` before mutating DB; `user_id` rejected via `['missing']` (even `null`/`""`/`[]`); `PATCH` supports partial updates and `{}` no-op; new CRUD resource deletes (`profiles`, `favorites`) return `204` with empty body; `404` under `APP_DEBUG=false` contains no `exception`/`trace`; never commit `.env`, real tokens, or `vendor/`.
- **Team Identity:** Muhammad Ade Suliwardana (`021240015`), Natasya Syawalna (`021240033`), Sultan Jamaluddin Aziz (`021240066`) — Kelompok 4 / Kelas IS-D, ITB PalComTech.

## Review Focus

1. **Cross-account `profile_id` injection on non-route-bound endpoints (`meal-check`, `foods/safe`, `logs`, `reports/summary`, `ml/recommend`):** Must return `403 Forbidden` when another user's `profile_id` is passed, and `422` when `profile_id` does not exist — pinned in Task 3 & Task 5 tests.
2. **Deleting a family profile (`DELETE /api/v1/profiles/{profile}`):** Must cascade-delete its `food_logs`/`daily_nutrition`/`profile_favorites`/`meal_check_events` cleanly without leaking orphaned `profile_id = NULL` logs into Primary Profile totals, while preserving anonymized `food_feedbacks` (`profile_id = NULL`) — pinned in Task 3 & Task 6 tests.
3. **v1 Golden Seeder & Legacy Test Compatibility:** Adding 12 new foods (`id 13–24`) must NOT break `GET /api/v1/foods?search=Tempe` (`count === 2`) or `POST /api/v1/ml/recommend` (`food_id` 5 & 8, budget `4500`) — pinned in Task 1 & Task 2 tests.
4. **Safety-Gated Publishing Bypass Prevention:** `PATCH /api/v1/admin/foods/{food}` must reject both direct `curation_status = 'published'` and editing a published `requires_nonzero_sodium` food down to `sodium_mg = 0` with `422` — pinned in Task 6 tests.
5. **CKD Protein Cap Precedence on Legacy `PUT /api/v1/auth/profile`:** Updating `weight_kg` via v1 `PUT /api/v1/auth/profile` when Primary Profile has `has_ckd = true` must keep `daily_protein_target` capped at `round(weight_kg * 0.8)` and sync two-way with `users` — pinned in Task 3 tests.

---

## File Structure (Target Repo: `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api`)

- **Migrations (`database/migrations/`):**
  - Remove legacy lab files: `2026_10_19_000004_create_permintaan_table.php`, `2026_10_26_130055_create_events_table.php`
  - Create 9 additive migrations (`2026_12_21_000001` through `2026_12_21_000009`) for `users`, `profiles`, `foods`, `food_modifiers`, `nutrition_guidelines`, `food_logs`/`daily_nutrition`/`ml_recommendations`, `profile_favorites`, `food_feedbacks`, `meal_check_events`.
- **Models (`app/Models/`):**
  - Remove: `Permintaan.php`
  - Modify: `User.php`, `Food.php`, `FoodLog.php`, `DailyNutrition.php`, `MlRecommendation.php`
  - Create: `Profile.php`, `FoodModifier.php`, `NutritionGuideline.php`, `ProfileFavorite.php`, `FoodFeedback.php`, `MealCheckEvent.php`
- **Services & Concerns (`app/Services/`, `app/Http/Controllers/Api/Concerns/`):**
  - Create: `app/Services/ClinicalGuardService.php`, `app/Http/Controllers/Api/Concerns/AuthorizesProfileAccess.php`
- **Policies (`app/Policies/`):**
  - Remove: `PermintaanPolicy.php`
  - Create: `ProfilePolicy.php`, `FoodLogPolicy.php`, `ProfileFavoritePolicy.php`
- **Resources (`app/Http/Resources/`):**
  - Remove: `PermintaanResource.php`
  - Create: `ProfileResource.php`, `FoodResource.php`, `FoodLogResource.php`, `ProfileFavoriteResource.php`, `FoodFeedbackResource.php`
- **Controllers (`app/Http/Controllers/Api/`):**
  - Remove: `PermintaanController.php`
  - Modify: `AuthController.php`, `FoodController.php`, `FoodLogController.php`, `MlRecommendationController.php`
  - Create: `ProfileController.php`, `FoodModifierController.php`, `MealCheckController.php`, `ReportController.php`, `ProfileFavoriteController.php`, `FeedbackController.php`, `AdminCuratorController.php`
- **Routes & Seeders (`routes/`, `database/seeders/`):**
  - Remove: `routes/integrasi04.php`
  - Modify: `routes/api.php`, `database/seeders/DatabaseSeeder.php`, `bootstrap/app.php` (ensure 404 hides `exception` when `APP_DEBUG=false`)
  - Create: `database/seeders/NutritionGuidelineSeeder.php`, `database/seeders/FoodModifierSeeder.php`
- **Tests (`tests/Feature/`):**
  - Remove: `PermintaanApiTest.php`
  - Modify: `NutriHematApiTest.php`
  - Create: `ProfileApiContractTest.php`, `MealCheckClinicalGuardTest.php`, `LogsReportFavoriteApiTest.php`, `FeedbackAndAdminCuratorTest.php`
- **Docs & Deliverables:**
  - `README.md`, `docs/wiki/API Documentation.md`, `docs/postman/NutriHemat_Postman_Collection.json`, `docs/LAPORAN_PROGRES_INTEGRASI.md` (+ copy to `D:\Kuliah\SEMESTER 5\Integrasi Sistem\LAPORAN_PROGRES_INTEGRASI.md`), `docs/screenshots/bukti-1-pengujian-api.png`, `docs/screenshots/bukti-2-integrasi-ml.png`, `docs/superpowers/specs/2026-12-21-nutrihemat-v2-1-api-design.md`, `docs/superpowers/plans/2026-12-21-nutrihemat-v2-1-api.md`, plus new tab in Google Doc `17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU`.

---

### Task 1: Clean Repo Bootstrap & v1 Baseline Stabilization

**Files:**
- Create folder: `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` (cloned/copied cleanly from `Latihan\IS_D`, preserving `.git` and `origin`)
- Delete inside new folder: `laravel-sanctum/`, `app/Http/Controllers/Api/PermintaanController.php`, `app/Http/Resources/PermintaanResource.php`, `app/Models/Permintaan.php`, `app/Policies/PermintaanPolicy.php`, `routes/integrasi04.php`, `database/migrations/2026_10_19_000004_create_permintaan_table.php`, `database/migrations/2026_10_26_130055_create_events_table.php`, `tests/Feature/PermintaanApiTest.php`
- Modify: `tests/Feature/NutriHematApiTest.php:85-111,168-176`, `bootstrap/app.php:54-61`
- Create: `docs/superpowers/specs/2026-12-21-nutrihemat-v2-1-api-design.md`, `docs/superpowers/plans/2026-12-21-nutrihemat-v2-1-api.md`

**Interfaces:**
- Produces: Clean working Laravel 12 repo at `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` with `vendor/` ready, SQLite `.env`, `git remote origin = https://github.com/Strixx12/nutrihemat-api.git`, and 7/7 passing `NutriHematApiTest`.

- [ ] **Step 1: Copy clean repo from `Latihan\IS_D` to `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` excluding `laravel-sanctum/`**
  Use PowerShell `robocopy` with `/XD laravel-sanctum` so `Latihan\IS_D` stays untouched as an archive, verify `.git` and `git remote -v`, remove the 8 `Permintaan`/`events`/`integrasi04` files, ensure `.env` exists (copied from `.env.example` with SQLite + `APP_KEY`), and copy spec/plan into `docs/superpowers/`.

- [ ] **Step 2: Run baseline `NutriHematApiTest` to reproduce the known `403` vs `422` failure**
  Run: `php artisan test --filter=NutriHematApiTest`
  Expected: 6 passed, 1 failed (`test_food_validation_422_and_role_authorization` receiving `403` instead of `422`).

- [ ] **Step 3: Fix Sanctum guard caching in `tests/Feature/NutriHematApiTest.php` and verify clean 404 in `bootstrap/app.php`**
  Add `$this->app['auth']->forgetGuards();` before switching tokens in `test_food_validation_422_and_role_authorization()` (and a helper `asToken(string $token)` that calls `forgetGuards()`), and add a test assertion checking `GET /api/v1/foods/9999` under `config(['app.debug' => false])` asserts `assertJsonMissingPath('exception')`.

- [ ] **Step 4: Run `php artisan test` and verify 100% pass**
  Run: `php artisan test`
  Expected: All tests PASS (0 failures).

- [ ] **Step 5: Commit baseline cleanup**
  ```powershell
  git add -A
  git commit -m "chore: clean repository structure and fix Sanctum guard reset in NutriHematApiTest"
  ```

---

### Task 2: Additive Database Schema (11 Tables), Models & Curated Golden Seeder

**Files:**
- Create migrations:
  - `database/migrations/2026_12_21_000001_add_v2_1_consent_columns_to_users_table.php`
  - `database/migrations/2026_12_21_000002_create_profiles_table.php`
  - `database/migrations/2026_12_21_000003_add_v2_1_clinical_columns_to_foods_table.php`
  - `database/migrations/2026_12_21_000004_create_food_modifiers_table.php`
  - `database/migrations/2026_12_21_000005_create_nutrition_guidelines_table.php`
  - `database/migrations/2026_12_21_000006_add_v2_1_columns_to_food_logs_daily_nutrition_and_ml_tables.php`
  - `database/migrations/2026_12_21_000007_create_profile_favorites_table.php`
  - `database/migrations/2026_12_21_000008_create_food_feedbacks_table.php`
  - `database/migrations/2026_12_21_000009_create_meal_check_events_table.php`
- Create models: `app/Models/Profile.php`, `app/Models/FoodModifier.php`, `app/Models/NutritionGuideline.php`, `app/Models/ProfileFavorite.php`, `app/Models/FoodFeedback.php`, `app/Models/MealCheckEvent.php`
- Modify models: `app/Models/User.php`, `app/Models/Food.php`, `app/Models/FoodLog.php`, `app/Models/DailyNutrition.php`, `app/Models/MlRecommendation.php`
- Create seeders: `database/seeders/NutritionGuidelineSeeder.php`, `database/seeders/FoodModifierSeeder.php`
- Modify seeder: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/SchemaAndSeederTest.php`

**Interfaces:**
- Produces:
  - `User::profiles(): HasMany`, `User::primaryProfile(): Profile` (auto-creates synced Primary Profile if absent), `User::ensurePrimaryProfile(): Profile`
  - `Profile::calculateTargetsAndLimits(array $attributes, ?array $guidelineOverrides = null): array` returning `daily_calorie_target`, `daily_protein_target`, `daily_sugar_limit_g`, `daily_sodium_limit_mg`, `daily_fat_limit_g`, `daily_sat_fat_limit_g`
  - `Food::scopePublished($query)`, exact 24 seeded foods (IDs 1–12 preserved, ONLY IDs 7 & 12 contain `"Tempe"` in `food_name`; IDs 13–24 from audit), 15 `FoodModifier` rows, 9 `NutritionGuideline` rows.
  - `FoodLog`, `DailyNutrition`, `MlRecommendation`, `ProfileFavorite`, `MealCheckEvent` all cascade-delete on `profile_id`; `FoodFeedback` uses `nullOnDelete` on `profile_id`.

- [ ] **Step 1: Write failing test `tests/Feature/SchemaAndSeederTest.php`**
  Assert:
  - `DatabaseSeeder` seeds 24 `published` foods, `Food::where('food_name', 'like', '%Tempe%')->count() === 2`, 15 `food_modifiers` (including `kecap_manis` with `sugar_g = 11` & `sodium_mg = 320`, `saus_sambal_sachet` with `sodium_mg = 270`, `cuko_pempek` with `krustasea_udang_ebi`, `level_manis_minuman` with 3 levels, `emping_melinjo` with `triggers_gout = true`, `skm_topping` with `sugar_g = 19`), and 9 `nutrition_guidelines` (with `ckd_kdigo_2024`, `insulin_3j`, `allergen_perbpom` marked `is_locked = true`).
  - Each seeded user has a Primary Profile (`is_primary = true`), and `ade.suliwardana@palcomtech.ac.id` has sample `food_logs` on `2026-11-02` attached to `ade->primaryProfile()->id`.

- [ ] **Step 2: Run test to verify it fails**
  Run: `php artisan test --filter=SchemaAndSeederTest`
  Expected: FAIL (missing tables/models).

- [ ] **Step 3: Implement the 9 additive migrations, 6 new models, 5 updated models, and 3 seeders**
  - Ensure `2026_12_21_000006` safely recreates/alters `daily_nutrition` unique index from `(user_id, date)` to `(user_id, profile_id, date)` and makes `food_logs.food_id` nullable (SQLite-safe in Laravel 12).
  - Ensure `DatabaseSeeder` also updates `sultan.jamaluddin@palcomtech.ac.id` name to `Sultan Jamaluddin Aziz` and attaches seeded `food_logs` & `daily_nutrition` on `2026-11-02` to `$ade->primaryProfile()->id`.
  - Keep `foods` IDs 1–12 base `calorie_kcal`/`protein_g`/`estimated_price_idr` untouched; enrich with audit-verified `sugar_g`, `sodium_mg`, `saturated_fat_g`, `is_plant_purine` (`true` for IDs 7, 8, 12!), `allergen_tags`, `positive_tags`, `preparations`, `source_label`, `curation_status = 'published'`, `source_reference_checked = true`, `allergen_bpom_checked = true`.
  - Seed IDs 13–24 (`Soto Ayam Lamongan`, `Pempek Kapal Selam`, `Paket Nasi Padang (Rendang)`, `Gado-Gado Sayur`, `Bakso Sapi Kuah`, `Dada Ayam Panggang / Rebus`, `Dada Ayam Goreng Tepung`, `Es Kopi Susu Gula Aren`, `Es Teh Manis Warung`, `Oatmeal Polos Hangat`, `Jeroan Hati Ampela Goreng`, `Makan Acara / Prasmanan`) using bare-dish nutrient accounting (drinks at `0g` base sugar with `default_modifier_codes: ['level_manis_minuman']`).

- [ ] **Step 4: Run `php artisan migrate:fresh --seed` and PHPUnit tests**
  Run: `php artisan migrate:fresh --seed; php artisan test`
  Expected: `SchemaAndSeederTest` and `NutriHematApiTest` (7/7) ALL PASS.

- [ ] **Step 5: Commit Task 2**
  ```powershell
  git add database app/Models tests/Feature/SchemaAndSeederTest.php
  git commit -m "feat: add v2.1 additive 11-table schema, models, and curated 24-food golden seeder"
  ```

---

### Task 3: Multi-Profile Family API, Auth Two-Way Sync & Pertemuan 4 Contract

**Files:**
- Create: `app/Http/Controllers/Api/Concerns/AuthorizesProfileAccess.php`
- Create: `app/Policies/ProfilePolicy.php`, `app/Policies/FoodLogPolicy.php`, `app/Policies/ProfileFavoritePolicy.php`
- Create: `app/Http/Resources/ProfileResource.php`, `app/Http/Resources/FoodResource.php`, `app/Http/Resources/FoodLogResource.php`, `app/Http/Resources/ProfileFavoriteResource.php`, `app/Http/Resources/FoodFeedbackResource.php`
- Create: `app/Http/Controllers/Api/ProfileController.php`
- Modify: `app/Http/Controllers/Api/AuthController.php`, `routes/api.php`
- Test: `tests/Feature/ProfileApiContractTest.php`

**Interfaces:**
- Consumes: `User`, `Profile`, `NutritionGuideline` from Task 2.
- Produces:
  - `AuthorizesProfileAccess::resolveAuthorizedProfile(Request $request, mixed $profileId = null): Profile` — returns Primary Profile when `$profileId` is null; if `$profileId` exists and belongs to another user aborts `403`; if `$profileId` does not exist throws `ValidationException` (`422` on `profile_id`).
  - Routes: `PUT|PATCH /api/v1/auth/profile`, `GET /api/v1/profiles`, `POST /api/v1/profiles`, `GET /api/v1/profiles/{profile}`, `PATCH /api/v1/profiles/{profile}`, `DELETE /api/v1/profiles/{profile}`.
  - Policies registered (auto-discovered by Laravel 12): `ProfilePolicy`, `FoodLogPolicy`, `ProfileFavoritePolicy`.

- [ ] **Step 1: Write failing test `tests/Feature/ProfileApiContractTest.php`**
  Cover 18 Pertemuan-4 & domain scenarios (using real Sanctum Bearer tokens + `$this->app['auth']->forgetGuards()`):
  1. `GET /api/v1/profiles` without token → `401`.
  2. `POST /api/v1/profiles` valid family profile (`relationship: 'parent'`, `family_pdp_consent: true`, `conditions: ['diabetes', 'hipertensi']`) → `201`, server assigns `user_id`, response omits `user_id`, limits apply Strictest Safe Wins (`daily_sugar_limit_g = 25`, `daily_sodium_limit_mg = 1500`).
  3. `POST /api/v1/profiles` without `family_pdp_consent: true` → `422`.
  4. `POST /api/v1/profiles` with `user_id` present (`$other->id`, `null`, `''`, `[]`) → `422` (`missing` rule), DB count unchanged.
  5. Max 4 profiles per account (1 primary + 3 family): 5th profile → `422`.
  6. `GET /api/v1/profiles` as Account B excludes Account A's profiles; `GET /api/v1/profiles/{aProfile}` as B → `403`.
  7. `PATCH /api/v1/profiles/{aProfile}` partial update keeps omitted fields; `PATCH {}` returns `200` no-op; `PATCH` with `name: null` or `user_id: null` → `422`; `PATCH` by B → `403` and DB untouched.
  8. `GET /api/v1/profiles/999999` under `app.debug = false` → `404` and `assertJsonMissingPath('exception')`.
  9. `DELETE /api/v1/profiles/{family}` by B → `403` and row remains; by owner → `204` with empty body `''`, then `GET` → `404`, and its `food_logs` & `daily_nutrition` cascade-deleted while `food_feedbacks` keeps row with `profile_id = null`.
  10. `DELETE /api/v1/profiles/{primary}` → `422` (cannot delete Primary Profile).
  11. Two-way sync & CKD cap precedence: enabling `has_ckd = true` on Primary Profile caps `daily_protein_target` at `round(weight_kg * 0.8)` and syncs to `users`; calling legacy `PUT /api/v1/auth/profile` with `weight_kg = 70` keeps CKD cap (`56g`, NOT `70g`).
  12. Gym mode manual targets: `manual_calorie_target = 6000` or `manual_protein_target = 100` when `has_ckd = true` → `422`; valid `gym_goal = 'surplus'` calculates `TDEE + 300` & `1.8×BB`.

- [ ] **Step 2: Run test to verify it fails**
  Run: `php artisan test --filter=ProfileApiContractTest`
  Expected: FAIL (404 / routes not registered).

- [ ] **Step 3: Implement `AuthorizesProfileAccess`, 3 Policies, 5 API Resources, `ProfileController`, updated `AuthController`, and routes**
  - Update `AuthController::register()` to accept optional onboarding fields (`view_mode`, `gym_goal`, `conditions`, `allergens`, `uses_insulin`, `has_ckd`, `fluid_restriction`, `fasting_mode`, `non_samd_consent`, `pdp_consent`) and create synced Primary Profile.
  - Update `AuthController::login()` & `me()` to include `primary_profile_id` and `profiles_count` while keeping all v1 keys intact.
  - Update `AuthController::updateProfile()` (mapped to both `PUT` and `PATCH`) to sync with Primary Profile while respecting `has_ckd` cap & manual targets.
  - Implement `ProfileController` enforcing `Gate::authorize(...)` before validation/mutation, `user_id => ['missing']`, `sometimes|required` on `PATCH`, `204` on `DELETE`, and two-way sync to `users` when `is_primary === true`.

- [ ] **Step 4: Run tests and verify all pass**
  Run: `php artisan test`
  Expected: `NutriHematApiTest`, `SchemaAndSeederTest`, and `ProfileApiContractTest` ALL PASS.

- [ ] **Step 5: Commit Task 3**
  ```powershell
  git add app routes tests/Feature/ProfileApiContractTest.php
  git commit -m "feat: add multi-profile CRUD with Pertemuan 4 policies, resources, and two-way auth sync"
  ```

---

### Task 4: Deterministic Clinical Engine (`ClinicalGuardService`), Modifiers, Safe Explore & `POST /api/v1/meal-check`

**Files:**
- Create: `app/Services/ClinicalGuardService.php`
- Create: `app/Http/Controllers/Api/FoodModifierController.php`, `app/Http/Controllers/Api/MealCheckController.php`
- Modify: `app/Http/Controllers/Api/FoodController.php`, `routes/api.php`
- Test: `tests/Feature/MealCheckClinicalGuardTest.php`

**Interfaces:**
- Consumes: `Profile`, `Food`, `FoodModifier`, `NutritionGuideline`, `DailyNutrition`, `MealCheckEvent`, `AuthorizesProfileAccess`.
- Produces:
  - `ClinicalGuardService::resolveLimits(Profile $profile): array`
  - `ClinicalGuardService::evaluatePlate(Profile $profile, array $items, array $consumedTotals): array` returning `status_color`, `plate_totals`, `projected_totals`, `remaining_after`, `trigger_codes`, `clinical_warnings`, `micro_preview`, `modifier_safe_limits`, `positive_tags`, `escalation` (`tier_1_micro_swaps`, `tier_2_safe_twins`, `allow_honest_valve`), `food_sequencing_note`
  - `ClinicalGuardService::evaluateSingleFood(Profile $profile, Food $food, array $consumedTotals): array` returning `intrinsic_status`, `remaining_balance_status`, `positive_tags`, `trigger_codes`
  - Routes: `GET /api/v1/modifiers`, `GET /api/v1/foods/safe` (registered BEFORE `/foods/{id}`!), `POST /api/v1/meal-check`.

- [ ] **Step 1: Write failing test `tests/Feature/MealCheckClinicalGuardTest.php`**
  Pin every locked clinical rule from `01-ide-produk` & `02-laporan-audit-besar`:
  1. **2-Layer GGL & Strictest Safe Wins:** Kecap Manis `2` sdm (`22g` gula) + Nasi on DM (`≤25g` limit) vs General (`≤50g` limit) yields `red` on DM and `safe_max_steps_today` hint; multi-morbid DM+HT applies `25g` sugar + `1500mg` Na simultaneously.
  2. **Zero-Tolerance Allergens (PerBPOM):** Pempek Kapal Selam with default `cuko_pempek` on profile with `allergens: ['krustasea_udang_ebi']` → `red`, `allow_honest_valve: false`, `positive_tags: []`; un-tapping modifiers (`"modifiers": []`) removes `ebi` trigger (only `ikan` remains if allergic to `ikan`). Zero-tolerance modifier rejecting `qty > 1` (`422`).
  3. **Anti-Myth Gout:** Tempe Orek (`id: 7`, `is_plant_purine: true`) on `conditions: ['asam_urat']` → NOT `red` (`green`); Jeroan Hati Ampela (`id: 23`) or modifier `emping_melinjo` → `red`!
  4. **Anti-Health Halo & CKD:** When status is `red`, `positive_tags` MUST be `[]`; on `has_ckd = true`, Dada Ayam (`id: 18`) omits `tinggi_protein` from `positive_tags` and never recommends KCl/kalium.
  5. **Sweetness Switch (`Es Kopi Susu Gula Aren`, `id: 20`):** `normal` (`28g` gula) → `red` for DM (`25g` limit), `less_sugar` (`14g`) → `yellow`, `tanpa_gula` (`0g`) → `green` with live `micro_preview`.
  6. **Fluid Restriction, Fasting + Insulin, Food Sequencing & Tampilan Simpel:** Soto Ayam (`is_soupy_fluid: true`) on `fluid_restriction = true` emits kuah-fluid warning; `fasting_mode = true` + `uses_insulin = true` emits IDF-DAR 2021 doctor notice and relaxes non-sugar single-meal thresholds (`55%/75%`) while keeping sugar strict; DM plate with Nasi + Sayur Sop Bening (`is_protective_veg = true`) emits Food Sequencing positive note; `tampilan_simpel` formats `micro_preview` with visual icons (`🧂`/`🍬`, zero jargon).
  7. **Gym Surplus Green:** High-calorie bulking plate on `view_mode = 'gym', gym_goal = 'surplus'` with safe GGL → `green`.
  8. **2-Tier Escalation:** Red plate returns concrete `tier_1_micro_swaps` and up to 2 `green` same-category `tier_2_safe_twins`; zero text anywhere contains `KCl` or `kalium klorida`.
  9. **Safe Explore (`GET /api/v1/foods/safe`):** Separates `intrinsic_status` vs `remaining_balance_status` after today's balance is nearly spent; `?only_green=1` filters cleanly; cross-account `profile_id` → `403`.
  10. **`POST /api/v1/foods` Safety-Gated Default:** Creating a valid food via `POST /api/v1/foods` defaults to `curation_status = 'draft'` (hidden from user `GET /api/v1/foods`), and sending `curation_status: 'published'` without checklists or with `requires_nonzero_sodium: true, sodium_mg: 0` → `422`.

- [ ] **Step 2: Run test to verify it fails**
  Run: `php artisan test --filter=MealCheckClinicalGuardTest`
  Expected: FAIL (missing service/routes).

- [ ] **Step 3: Implement `ClinicalGuardService`, `FoodModifierController`, `MealCheckController`, updated `FoodController`, and routes**
  - In `FoodController::show()`, return `404` for non-admin users if food is `draft` or `hidden`, include contextual `available_modifiers` (excluding `hidden_modifier_codes`), `preparations`, `allergen_tags`, `positive_tags`, `source_label`.
  - In `FoodController::index()`, scope to `published()` by default (keeping `?search=Tempe` exact 2 items), plus additive `?food_type=` and `?positive_tag=`.
  - In `MealCheckController::check()`, accept `items` (array of `{food_id, serving_count, preparation_code?, modifiers?}`) or single-item shorthand (`food_id`, `serving_count`, `preparation_code?`, `modifiers?`), resolve `profile_id` via `resolveAuthorizedProfile()`, compute current `DailyNutrition`, call `ClinicalGuardService::evaluatePlate()`, record `MealCheckEvent` unless `dry_run = true`, and return full structured JSON.

- [ ] **Step 4: Run all tests and verify pass**
  Run: `php artisan test`
  Expected: All tests PASS.

- [ ] **Step 5: Commit Task 4**
  ```powershell
  git add app routes tests/Feature/MealCheckClinicalGuardTest.php
  git commit -m "feat: add ClinicalGuardService, modifiers, Safe Explore, and flagship meal-check endpoint"
  ```

---

### Task 5: Logs v2.1 (`PATCH`, Quick Add Anti-Hijau Palsu, Water, `micro_swap_adopted`), Rapor 7/30 Hari, Favorites CRUD & Clinically-Aware `ml/recommend`

**Files:**
- Modify: `app/Http/Controllers/Api/FoodLogController.php`, `app/Http/Controllers/Api/MlRecommendationController.php`, `routes/api.php`
- Create: `app/Http/Controllers/Api/ReportController.php`, `app/Http/Controllers/Api/ProfileFavoriteController.php`
- Test: `tests/Feature/LogsReportFavoriteApiTest.php`

**Interfaces:**
- Consumes: `ClinicalGuardService`, `AuthorizesProfileAccess`, `FoodLogPolicy`, `ProfileFavoritePolicy`, `FoodLogResource`, `ProfileFavoriteResource`.
- Produces:
  - `GET /api/v1/logs` (with `profile_id`, `daily_nutrition` GGL totals, `cards`: `needs_fresh_start_card`, `balancing_card`, `water_tracker_visible`)
  - `POST /api/v1/logs` (v1-compatible + `profile_id`, `preparation_code`, `modifiers`, `meal_check_event_id`, `micro_swap_adopted`, `is_quick_add`, `quick_add_*`; computes & stores `total_sugar_g`, `total_sodium_mg`, `total_saturated_fat_g`, `status_color`, `trigger_codes`)
  - `PATCH /api/v1/logs/{log}` (`FoodLogPolicy@update`, `user_id => missing`, supports moving `profile_id` within own account and resyncing both old & new `DailyNutrition`)
  - `DELETE /api/v1/logs/{id}` (`FoodLogPolicy@delete`, `200` for v1 compat)
  - `PATCH /api/v1/daily-nutrition/water` (rejects `422` when `fluid_restriction = true`)
  - `GET /api/v1/reports/summary` (`?profile_id=&days=7|30`, Top 3 recurring triggers from `food_logs.trigger_codes`)
  - `GET/POST/PATCH/DELETE /api/v1/favorites` (`/{favorite}` with `ProfileFavoritePolicy`, `user_id => missing`, `DELETE 204`)
  - `POST /api/v1/ml/recommend` (v1-compatible + `profile_id`, `profile_context`, `ggl_remaining`, clinical allergen/CKD/anti-KCl filtering).

- [ ] **Step 1: Write failing test `tests/Feature/LogsReportFavoriteApiTest.php`**
  Assert:
  1. `PATCH /api/v1/logs/{log}` updates `serving_count`, moves to own family profile, recalculates `daily_nutrition`; rejects `user_id` (`422`) and cross-account update (`403` without DB mutation).
  2. `POST /api/v1/logs` with `meal_check_event_id` & `micro_swap_adopted: true` updates `meal_check_events.micro_swap_adopted = true` (rejects another user's `meal_check_event_id` with `403`).
  3. Quick Add Anti-Hijau Palsu: `is_quick_add: true` rejected (`422`) on `simpel_harian`; allowed on `gym`; on comorbid Gym (`conditions: ['hipertensi']`) with `quick_add_type: 'makanan_biasa'` and no GGL numbers → `status_color === 'yellow'` (never `green`!).
  4. `PATCH /api/v1/daily-nutrition/water` increments `water_glasses` normally, returns `422` when `fluid_restriction = true`, and `GET /api/v1/logs` sets `water_tracker_visible: false`.
  5. `GET /api/v1/logs` sets `needs_fresh_start_card: true` when last log was ≥2 days ago and `balancing_card` when today has a `yellow`/`red` log.
  6. `GET /api/v1/reports/summary?days=7` returns title `"Ringkasan Catatan Pola Makan Mandiri (Estimasi)"`, completion ratio, green days count + range, Top 3 recurring triggers strictly from logged `food_logs.trigger_codes`, active conditions, and non-medical disclaimer; cross-account `profile_id` → `403`.
  7. `favorites` CRUD: `POST` `201`, `GET` list filtered to own account, `PATCH` partial `200`, `user_id => missing` `422`, cross-account `403`, `DELETE` `204` with empty body.
  8. `POST /api/v1/ml/recommend` filters out `Telur` when profile has `allergens: ['telur']`, respects `has_ckd = true` (no high-protein push), never mentions `KCl`, while still passing `NutriHematApiTest` for `ade` on `2026-11-02`.

- [ ] **Step 2: Run test to verify it fails**
  Run: `php artisan test --filter=LogsReportFavoriteApiTest`
  Expected: FAIL.

- [ ] **Step 3: Implement updated `FoodLogController`, `MlRecommendationController`, new `ReportController`, `ProfileFavoriteController`, and routes**
  - Update `FoodLogController::syncDailyNutrition(User $user, string $date, ?Profile $profile = null)` to scope strictly by `profile_id` (defaulting to `$user->primaryProfile()`), summing `total_sugar_g`, `total_sodium_mg`, `total_saturated_fat_g` and deriving `overall_status`.
  - Keep `POST /api/v1/logs` response fields backwards-compatible with v1 while adding additive fields (`profile_id`, `total_sugar_g`, `total_sodium_mg`, `total_saturated_fat_g`, `status_color`, `trigger_codes`, `clinical_notes`).

- [ ] **Step 4: Run full test suite**
  Run: `php artisan test`
  Expected: All tests PASS (including `NutriHematApiTest` 7/7!).

- [ ] **Step 5: Commit Task 5**
  ```powershell
  git add app routes tests/Feature/LogsReportFavoriteApiTest.php
  git commit -m "feat: add v2.1 logs PATCH, Quick Add anti-hijau-palsu, reports, favorites, and clinical ML filtering"
  ```

---

### Task 6: 3-Point Micro-Feedback & 4-Menu Admin Curator (`Safety-Gated Publishing`)

**Files:**
- Create: `app/Http/Controllers/Api/FeedbackController.php`, `app/Http/Controllers/Api/AdminCuratorController.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/FeedbackAndAdminCuratorTest.php`

**Interfaces:**
- Consumes: `Food`, `FoodFeedback`, `NutritionGuideline`, `MealCheckEvent`, `Profile`, `ClinicalGuardService`, `AuthorizesProfileAccess`, `FoodFeedbackResource`, `FoodResource`.
- Produces:
  - `POST /api/v1/feedback/menu-suggestions` (`201`)
  - `POST /api/v1/feedback/reports` (`201`)
  - `POST /api/v1/feedback/swap-reactions` (`201`)
  - `GET /api/v1/admin/dashboard` (`200`)
  - `GET /api/v1/admin/foods` (`200`), `PATCH /api/v1/admin/foods/{food}` (`200`), `POST /api/v1/admin/foods/{food}/publish` (`200`), `PATCH /api/v1/admin/foods/{food}/hide` (`200`)
  - `GET /api/v1/admin/guidelines` (`200`), `PATCH /api/v1/admin/guidelines/{guideline}` (`200` / `403` if `is_locked`)
  - `GET /api/v1/admin/feedbacks` (`200`), `PATCH /api/v1/admin/feedbacks/{feedback}` (`200`).

- [ ] **Step 1: Write failing test `tests/Feature/FeedbackAndAdminCuratorTest.php`**
  Assert:
  1. `POST /api/v1/feedback/menu-suggestions`: valid ≤40 chars → `201`; >40 chars → `422`.
  2. `POST /api/v1/feedback/reports`: `alergen_terlewat` → `201` with `priority === 'high'`; `takaran_janggal` → `priority === 'normal'`; rejects unknown chip or extra free-text `notes`/`message` keys (`prohibited`/`missing` → `422`).
  3. `POST /api/v1/feedback/swap-reactions`: `down` without `downvote_reason` → `422`; `down` with `tidak_cocok_kondisi` → `201`.
  4. All `/api/v1/admin/*` endpoints reject normal user (`natasya`) with `403`.
  5. **Safety-Gated Publishing & Bypass Prevention:**
     - Draft food with `requires_nonzero_sodium: true, sodium_mg: 0` fails `POST /api/v1/admin/foods/{id}/publish` (`422`).
     - Draft food missing `allergen_bpom_checked: true` fails `/publish` (`422`).
     - `PATCH /api/v1/admin/foods/{id}` attempting `curation_status: 'published'` → `422`.
     - After setting `sodium_mg: 450` and passing both checklists + `source_label: 'tkpi_kemenkes'`, `/publish` → `200`, food appears in user `GET /api/v1/foods`.
     - Subsequent `PATCH /api/v1/admin/foods/{id}` lowering `sodium_mg` to `0` on that published food → `422` (no silent corruption).
     - `PATCH /api/v1/admin/foods/{id}/hide` → `200`, food disappears from user `GET /api/v1/foods`, still visible in `GET /api/v1/admin/foods?curation_status=hidden`.
  6. **Guidelines:** `PATCH /api/v1/admin/guidelines/{locked}` (`ckd_kdigo_2024`) → `403`; updating non-locked `hipertensi_dash` `sodium_limit_mg` to `1400` → `200` and refreshes hypertensive profiles' `daily_sodium_limit_mg` to `1400`.
  7. **Feedback Queue & Actions:** `GET /api/v1/admin/feedbacks` returns `high` priority allergen reports first; `admin_action: 'hide_food'` sets target food `hidden`; `admin_action: 'create_draft'` creates a `draft` row in `foods` and sets `resolved_food_id`; `admin_action: 'add_alias'` appends `suggested_menu_name` into target food's `aliases` array.
  8. **Dashboard (`GET /api/v1/admin/dashboard`):** returns `profiles_by_mode`, `meal_check_ratios` (`green`/`yellow`/`red`), `micro_swap_adoption_rate`, `top_hidden_triggers`, and `pending_feedback_badges` (`high_priority_allergen_reports`, `open_menu_suggestions`).

- [ ] **Step 2: Run test to verify it fails**
  Run: `php artisan test --filter=FeedbackAndAdminCuratorTest`
  Expected: FAIL.

- [ ] **Step 3: Implement `FeedbackController`, `AdminCuratorController`, and routes**
  Enforce `role:admin` middleware group for all `/api/v1/admin/*` routes, transactional DB updates for `create_draft`/`add_alias`/`hide_food`, and profile limit recalculation hook when non-locked guidelines change.

- [ ] **Step 4: Run full test suite**
  Run: `php artisan test`
  Expected: 100% PASS across ALL Feature & Unit tests.

- [ ] **Step 5: Commit Task 6**
  ```powershell
  git add app routes tests/Feature/FeedbackAndAdminCuratorTest.php
  git commit -m "feat: add 3-point micro-feedback and 4-menu admin curator with safety-gated publishing"
  ```

---

### Task 7: Verification, Docs, Postman, Progress Report, GitHub Push & Google Docs Tab Baru

**Files:**
- Modify: `README.md`, `docs/wiki/API Documentation.md`, `docs/postman/NutriHemat_Postman_Collection.json`, `docs/LAPORAN_PROGRES_INTEGRASI.md`
- Update: `docs/screenshots/bukti-1-pengujian-api.png`, `docs/screenshots/bukti-2-integrasi-ml.png`
- Create copy: `D:\Kuliah\SEMESTER 5\Integrasi Sistem\LAPORAN_PROGRES_INTEGRASI.md`
- Update remote: `https://github.com/Strixx12/nutrihemat-api` (`main`, plus `.wiki.git` if enabled)
- Update Google Doc: create new tab **`Update v2.1 — Cek Sebelum Sendok`** in `17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU` styled like Tab 1 (`t.0`), leaving Tab 1 completely untouched.

- [ ] **Step 1: Fresh DB, full test suite, route list, and live local HTTP probe**
  Run `php artisan migrate:fresh --seed`, `php artisan test`, `php artisan route:list --path=api`, and a single-command local server + `Invoke-RestMethod` probe (`POST /auth/login`, `GET /foods`, `GET /foods/safe`, `POST /profiles`, `POST /meal-check`, `POST /logs`, `GET /reports/summary`, `POST /ml/recommend`, `GET /admin/dashboard`, plus `401`/`403`/`404`/`422` verification) and capture exact outputs.

- [ ] **Step 2: Generate updated evidence PNGs (`docs/screenshots/bukti-1-pengujian-api.png` & `bukti-2-integrasi-ml.png`)**
  Use Python (`PIL`/Pillow or `matplotlib`) to render clean, high-contrast terminal/API verification screenshots showing the actual v2.1 PHPUnit 100% pass output + live endpoint JSON responses (`bukti-1`) and the Clinical Guard / `meal-check` + ML integration status (`bukti-2`).

- [ ] **Step 3: Update `README.md`, `docs/wiki/API Documentation.md`, `docs/postman/NutriHemat_Postman_Collection.json`, and `LAPORAN_PROGRES_INTEGRASI.md`**
  - Keep `API Documentation.md` beginner-friendly for VS Code & Thunder Client with all v1 + v2.1 endpoints, real captured JSON responses, and error matrices (`401/403/404/422`).
  - Update `NutriHemat_Postman_Collection.json` with auto-saved `{{token}}` and `{{token_b}}` variables covering Auth, Multi-Profil Pertemuan 4 cross-account checks, Katalog & Safe Explore, Meal-Check, Logs/Rapor, ML Recommend, Feedback Mikro, Admin Kurator, and Failure Scenarios.
  - Write `docs/LAPORAN_PROGRES_INTEGRASI.md` (and copy to `D:\Kuliah\SEMESTER 5\Integrasi Sistem\LAPORAN_PROGRES_INTEGRASI.md`) strictly matching the user's `01 / 04` – `04 / 04` template with 100% verified counts/outputs and honest status of ML non-circular adaptation & Flutter integration.

- [ ] **Step 4: Verify clean `git status` (no `.env`, no `vendor/`, no tokens), commit, and push to `https://github.com/Strixx12/nutrihemat-api`**
  Run `git status`, `git diff --stat`, commit cleanly, `git push origin main` (outside sandbox if network needed), and check/sync `https://github.com/Strixx12/nutrihemat-api.wiki.git` if active.

- [ ] **Step 5: Create new Google Docs tab matching Tab 1's 5-section PalComTech layout**
  - Request `gdocs.write({"id":"*"})` via `ask_custom_permission` when prompted by the sandbox policy.
  - Create new tab **`Update v2.1 — Cek Sebelum Sendok`** via `gdocs mutate create-tab 17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU --title "Update v2.1 — Cek Sebelum Sendok"`.
  - Populate it via styled `gdocs mutate batch --tab <NEW_TAB_ID>` (or `mutate import-md` + `auto-fit-tables` + styled headers/tables matching Tab 1: Header PalComTech, `1. IDENTITAS DAN KONSEP PROYEK`, `2. IDENTIFIKASI KEBUTUHAN DATA` [11 tabel], `3. PERANCANGAN REST API` [endpoint v1 + v2.1], `4. CONTOH REQUEST DAN RESPONSE JSON` [verified actual outputs including `login`, `profiles` 403/PATCH, `meal-check`, `logs`, `ml/recommend`, & `422`], `5. PERENCANAAN KEAMANAN API DAN HAK AKSES` [Sanctum, Policy Pertemuan 4, UU PDP, Non-SaMD, Safety-Gated Publishing]).
  - Verify with `gdocs readonly list-tabs`, `gdocs readonly read --tab <NEW_TAB_ID>`, and generate verified clickable URL with `gdocs readonly get-url 17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU --tab <NEW_TAB_ID>`.
