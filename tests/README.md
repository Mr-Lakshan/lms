# Testing guide (Phase 15)

The LMS has six kinds of tests. The first four run with one command and need nothing extra.

| Kind | Where | What it proves | How to run |
|---|---|---|---|
| Unit tests | `tests/Unit` | Single pieces of logic: two-factor codes (checked against the official RFC 6238 examples), plagiarism similarity, AI reply reading, money, levels, payment signatures (Razorpay, Stripe), staff permissions, activity log helpers, lesson HTML cleaning, backup file names | `php artisan test --testsuite=Unit` |
| Feature tests | `tests/Feature/Lms`, `tests/Feature/Auth` | Every module end to end through real HTTP requests: courses, quizzes, assignments, reports, messages, payments, AI, security, backups… | `php artisan test --testsuite=Feature` |
| Security tests | `tests/Feature/Security` | Walk **every route**: sign-in needed, roles kept apart, one school can never open or change another school's records, hostile text never runs on any page, odd input never breaks a page, no self-promotion to admin, password guessing slowed, headers, signed private files, web updater locked, demo accounts never added to a live site, spreadsheet exports safe, turned-off accounts signed out | `php artisan test tests/Feature/Security` |
| Performance tests | `tests/Feature/Performance`, `PerformancePhase14Test` | Every page for every role, with a busy school (120 students), stays under 60 database queries and 1.5 s; query counts don't grow with more data | `php artisan test tests/Feature/Performance` (add `LMS_PERF_REPORT=1` to list the busiest pages) |
| Browser & mobile tests | `tests/Browser` | Real Chrome on desktop, tablet, phone and small phone: sign-in, every menu page, a student's full day, staff tasks, pages fit the screen | see `tests/Browser/README.md` |
| Load test | `tests/Load/load-test.mjs` | Many people using the site at the same time; reports speed per page | `node tests/Load/load-test.mjs --users=10 --seconds=30` |

Plus the manual **UAT checklist**: `tests/UAT_CHECKLIST.md`.

## Running everything (PHP tests)

```
php artisan test
```

The tests use an in-memory SQLite database, so they never touch your real data. To run them on
MySQL/MariaDB too (recommended before a release), create an empty database such as `lms_phpunit`
and run (PowerShell):

```
$env:DB_CONNECTION="mysql"; $env:DB_DATABASE="lms_phpunit"; php artisan test
```

## Load test

Start a test copy of the site (see `tests/Browser/README.md`: `.env.browser`, `BrowserTestSeeder`,
`php artisan serve --port=8010`), then:

```
node tests/Load/load-test.mjs --url=http://127.0.0.1:8010 --users=10 --seconds=30
```

Options: `--role=student|teacher|org_admin|mix`, `--p95=1500` (fail if 95% of pages are not faster
than this many ms). The result ends with `PASS` or `FAIL`.

Note: `php artisan serve` is a small development server. Real numbers come from running the
script against the staging server (Apache/Nginx with OPcache and Redis), from another computer.

Baseline measured during Phase 15 (development server with 4 workers, SQLite, 8 people at once
for 20 s, mixed roles): 421 pages, 0 errors, median 304 ms, 95% under 537 ms, about 21 pages per second.

## Dependency checks

Run these from time to time and before every release:

```
composer audit     # known security problems in PHP packages
npm audit          # known security problems in JavaScript packages
```

At Phase 15: `npm audit` reported one moderate issue in `axios` (fixed in 1.23). Update it with
`npm install axios@^1.23.0`, then `npm run build`.

## Writing new tests

* Feature tests: copy one from `tests/Feature/Lms` and use the `CreatesLmsData` helpers
  (`setUpOrganization()`, `makeUser()`, `makeCourse()`, `makeLesson()`, `makeQuiz()`).
* New pages are picked up automatically by the security and performance tests (they read the
  route list). If a page needs a new kind of record in its address, add it to `seedSchool()` in
  `tests/Feature/Security/WalksRoutes.php`.
* Public pages (no sign-in) must be added to `$publicRoutes` in the same file, on purpose.
