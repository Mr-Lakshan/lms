# Browser and mobile tests (Phase 15)

These tests open the LMS in a real Chrome browser and click through it like a person would.
They run on a desktop screen, a tablet, a phone (Pixel 5) and a small phone (320 px wide).

What they check:

| File | What it does |
|---|---|
| `sign-in.spec.js` | Wrong password is refused; every role signs in, lands on its own dashboard, is sent back from other roles' areas, and can sign out. |
| `pages.spec.js` | Opens every page in each role's menu plus key inner pages. Each one must load without a server error or JavaScript error. On tablets and phones the page must fit the screen (no sideways scrolling), and the phone menu must be reachable. |
| `student.spec.js` | A student opens a lesson, marks it complete, takes the quiz (and passes), hands in the assignment and replies in the course discussion. |
| `staff.spec.js` | An admin adds a teacher and finds them in the user list; a teacher posts an announcement and opens grading. |

The tests change data (quiz attempts, replies, new users), so **always run them against a test
copy of the site, never the live one.**

## One-time setup (Windows / XAMPP)

1. Install Node 18 or newer (already used for `npm run build`).
2. In the project folder:

   ```
   npm install -D @playwright/test
   npx playwright install chromium
   ```

3. Create an empty test database in phpMyAdmin, for example `lms_browser`.
4. Copy `.env` to `.env.browser` and change in the copy:

   ```
   APP_ENV=browser
   APP_URL=http://127.0.0.1:8010
   DB_DATABASE=lms_browser
   MAIL_MAILER=log
   ```

   Laravel reads `.env.browser` whenever `APP_ENV=browser` is set in the terminal.

## Running the tests

Terminal 1 (PowerShell) – fill the test database and start the test site:

```
$env:APP_ENV="browser"
php artisan config:clear
php artisan migrate:fresh --seeder=BrowserTestSeeder --force
php artisan serve --port=8010
```

`BrowserTestSeeder` makes the sample "Browser Test School". It refuses to run when
`APP_ENV=production` or when the database already has users.

Terminal 2 – run the tests:

```
npx playwright test
```

Useful variations:

```
npx playwright test --project=phone        # phone only
npx playwright test student.spec.js        # one file
npx playwright test --headed               # watch the browser while it runs
npx playwright show-report tests/Browser/report
```

When a test fails, Playwright saves a screenshot and a trace in `tests/Browser/test-results/`.
Open a trace with `npx playwright show-trace <path to trace.zip>` to replay every step.

The tests can be run again and again on the same database. To start clean, run the
`migrate:fresh --seeder=BrowserTestSeeder` line again.

## Settings

| Variable | Default | Meaning |
|---|---|---|
| `LMS_URL` | `http://127.0.0.1:8010` | Address of the test site |
| `LMS_PASSWORD` | `Browser-Test-123` | Password of the sample accounts |
| `PW_CHROME` | (Playwright's Chromium) | Use an installed Chrome instead, e.g. `C:\Program Files\Google\Chrome\Application\chrome.exe` |
| `PW_OFFLINE` | off | `1` blocks every request to other sites (fonts, CDNs) to prove pages work without them |

## Sample accounts (password `Browser-Test-123`)

| Role | Email |
|---|---|
| Super admin | super@test.local |
| Organization admin | admin@test.local |
| Teacher | teacher@test.local |
| Student | student@test.local |
| Second student | student2@test.local |
