# Phase 15 – Testing & Quality Assurance

Copy the files from this zip over your project (same folders), then follow the steps below.
**No database migration in this phase.**

## 1. After copying

```
php artisan optimize:clear
php artisan test
```

All 297 tests should pass. `public/build` is included (built with the updated axios), so
`npm run build` is only needed if you change CSS/JS yourself.

## 2. Recommended package updates (your machine)

```
npm install axios@^1.23.0          # fixes a moderate advisory in axios
npm install -D @playwright/test    # only if you want to run the browser tests
npx playwright install chromium
composer audit                     # check PHP packages (needs internet)
```

`package.json` / `composer.json` are not in the zip, so these commands update them for you.

## 3. Security fixes found by the new tests (no settings needed)

| What was wrong | What changed | Files |
|---|---|---|
| Lesson text from the editor could contain scripts that run for students and admins who open the lesson | Lesson HTML is cleaned on save and again when shown. Formatting, tables, links, images and YouTube/Vimeo/Drive/Loom embeds stay; scripts, `on…` attributes, `javascript:` links, forms and other sites' iframes are removed | `app/Support/SafeHtml.php`, `app/Models/Lesson.php` (`safe_content`), `app/Livewire/CourseContent.php`, `resources/views/partials/lesson-content.blade.php` |
| The installer package's web updater (`/update`) could be opened by anyone; it runs migrations and the database seeder | `/update` is only for a signed-in super admin; everyone else gets 404 | `app/Http/Middleware/ProtectUpdater.php`, `bootstrap/app.php` |
| The database seeder would add demo accounts with the password "password" to a live database | It now does nothing when users already exist | `database/seeders/DatabaseSeeder.php` |
| Turned-off users, and users of an inactive or suspended organization, could still sign in | Refused at sign-in with a clear message; anyone already signed in is signed out on their next click. The super admin is never affected | `app/Support/AccountStatus.php`, `app/Http/Middleware/EnsureAccountIsActive.php`, `app/Http/Requests/Auth/LoginRequest.php` |
| Names starting with `=`, `+`, `-`, `@` in the payments, activity-log and live-class attendance CSV exports could run as Excel formulas | Such cells get a leading `'` (as the report exports already did) | `PaymentController`, `ActivityLogController`, `LiveClassController` |
| A hand-made link such as `?q[]=x`, or an unreadable date in the payments filter, showed an error page on 15 pages | Lists in page filters are ignored; bad dates are ignored | `app/Http/Middleware/NormalizeQueryInput.php`, `PaymentController` |
| On phones the cookie notice covered the buttons at the bottom of long forms (e.g. "Create User") | The page leaves room under the notice until OK is tapped | `resources/views/partials/cookie-notice.blade.php` |

`resources/views/partials/panel-nav.blade.php` only gained a `data-mobile-nav` marker used by the
phone tests.

**Check after updating:** turn a test user off in Users and try to sign in as them – you should see
"This account has been turned off". If you rely on `/update` in the browser, sign in as super admin
first (running `php artisan migrate` works as before).

## 4. New tests

| Folder | What | Run |
|---|---|---|
| `tests/Unit` | 41 unit tests (the old `ExampleTest.php` was removed – delete it if it is still there) | `php artisan test --testsuite=Unit` |
| `tests/Feature/Security` | Walks every route: sign-in, roles, school isolation, hostile text, odd input, sign-up/profile tricks, password guessing, headers, private files, updater, seeder, CSV formulas, turned-off accounts | `php artisan test tests/Feature/Security` |
| `tests/Feature/Performance` | Query and time budget for every page with a busy school | `php artisan test tests/Feature/Performance` |
| `tests/Browser` + `playwright.config.js` | Browser and mobile tests (Playwright) | see `tests/Browser/README.md` |
| `tests/Load/load-test.mjs` | Load test, no extra packages | `node tests/Load/load-test.mjs --users=10 --seconds=30` |
| `tests/UAT_CHECKLIST.md` | Manual acceptance checklist for every role | print or copy it |
| `database/seeders/BrowserTestSeeder.php` | Sample school for browser tests and UAT (refuses production and non-empty databases) | `php artisan migrate:fresh --seeder=BrowserTestSeeder` on a **test** database |

Full guide: `tests/README.md`.

**Delete:** `tests/Unit/ExampleTest.php` (replaced by real unit tests).

## 5. Files in this zip

New:
- app/Support/SafeHtml.php, app/Support/AccountStatus.php
- app/Http/Middleware/ProtectUpdater.php, EnsureAccountIsActive.php, NormalizeQueryInput.php
- database/seeders/BrowserTestSeeder.php
- tests/Unit/SecurityLogicTest.php, TextLogicTest.php, AppLogicTest.php, SafeHtmlTest.php
- tests/Feature/Security/AccessControlTest.php, HardeningTest.php, WalksRoutes.php
- tests/Feature/Performance/PageBudgetTest.php
- tests/Browser/* (5 spec/setup files, support.js, README.md, .gitignore), playwright.config.js
- tests/Load/load-test.mjs, tests/README.md, tests/UAT_CHECKLIST.md

Changed:
- bootstrap/app.php, app/Http/Requests/Auth/LoginRequest.php, app/Models/Lesson.php,
  app/Livewire/CourseContent.php, database/seeders/DatabaseSeeder.php
- app/Http/Controllers/OrgAdmin/PaymentController.php, app/Http/Controllers/ActivityLogController.php,
  app/Http/Controllers/OrgAdmin/LiveClassController.php
- resources/views/partials/lesson-content.blade.php, cookie-notice.blade.php, panel-nav.blade.php
- public/build (rebuilt), lms_docs_updated.txt
