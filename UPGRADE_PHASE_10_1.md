# LMS – Phase 10.1 update (Admin analytics)

Install this **on top of the Phase 9 update**. The zip contains only new and changed files, in your project's folder layout. Copy them over your project root and let them overwrite.

## Install steps

```bash
# 1. Back up your database

# 2. Copy the files from this zip into your project (overwrite when asked)

# 3. Install the new JS package (Chart.js) — only needed if you rebuild assets
npm install

# 4. Refresh autoload + caches
composer dump-autoload
php artisan optimize:clear

# 5. Run the new migration (adds "amount paid" to enrollments and fills it for existing ones)
php artisan migrate

# 6. Rebuild CSS/JS (public/build is included in the zip, so this is optional)
npm run build
```

### New `.env` setting
| Setting | Default | What it does |
|---|---|---|
| `LMS_CURRENCY_SYMBOL` | `$` | Symbol shown with prices and revenue, e.g. `₹`. Used on course forms, the catalog, and analytics. |

## What's new

### Admin → Analytics (new menu item, also linked from the dashboard)
Org admins only. Every section has a **date range** (last 7 / 30 / 90 days, last 12 months, this year, or custom dates) and an **Export CSV** button. Charts switch between days, weeks and months depending on the range, and each chart has a **Show table** view with the exact numbers.

1. **Overview**: new students, enrollments, completions, active learners, revenue and average quiz score, each compared with the previous period of the same length. Also an enrollments vs completions chart, top courses for the period, and all-time totals.
2. **Users**: users by role (active / deactivated / new), new users chart, active learners chart, students learning in the last 30 days vs quiet for 30+ days, students never enrolled, average courses per student, and the most engaged students by time spent.
3. **Courses**: every course with period enrollments and completions, students, completion rate, average progress, quiz and assignment averages, drop-outs and revenue. Sortable.
4. **Enrollments**: trend of new enrollments vs completions, self-enrolled vs added by staff, average days to complete, enrollments by course, status mix (active / completed / dropped) and the latest enrollments.
5. **Revenue**: revenue for the period (vs previous), paid enrollments, average per enrollment, all-time revenue, a revenue chart and revenue by course.

### How revenue is counted
There's no online payment gateway yet, so each enrollment now stores the **amount paid**:
- New enrollments copy the course price at that moment. A later price change doesn't rewrite past revenue, and a student who drops and comes back isn't counted twice.
- The migration fills this in for **existing enrollments** using each course's current price.
- On a paid course's **Students** page, admins see a **Paid** column and can change the amount per student (discount, scholarship = 0). Teachers can't.
- When online payments are added later, they'll write to the same field, so the reports keep working.

### Other changes
- Prices now use the currency symbol from `.env` (course create/edit, course list, student catalog and course page).
- The admin menu now has 9 links. It switches to the scrollable menu row below 1280px wide, so it no longer runs into the profile menu on laptops.

## Notes
- PDF export, print layouts and the teacher/student report pages are the remaining parts of Phase 10 (10.2–10.4).
- CSV files open directly in Excel. Currency symbols display correctly, and course names starting with `=`, `+`, `-` or `@` are escaped so Excel won't treat them as formulas.

## Tests
`php artisan test` → 123 tests passing on SQLite and MySQL (11 new in `tests/Feature/Lms/AnalyticsPhase10Test.php`).
