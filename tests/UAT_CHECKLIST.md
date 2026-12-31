# User Acceptance Testing (UAT) checklist – Phase 15

Use this list to try the LMS the way real users will, before going live. Work through it on a
**test copy** of the site filled with the sample school:

```
php artisan migrate:fresh --seeder=BrowserTestSeeder --force   (on a test database only)
```

Sample sign-ins (password `Browser-Test-123`): super@test.local, admin@test.local,
teacher@test.local, student@test.local, student2@test.local.

For each line write **Pass**, **Fail** or **N/A** in the Result column and add a note for anything
that fails or feels confusing. Try each role on a computer **and** on a phone.

Tester: ____________________  Date: ____________  Browser / device: ____________________

---

## 1. Everyone

| # | Check | How | Expected | Result | Notes |
|---|---|---|---|---|---|
| 1.1 | Sign in | Sign in with each sample account | Each lands on its own dashboard | | |
| 1.2 | Wrong password | Sign in with a wrong password 6 times | Error message; after 5 tries "Too many attempts" | | |
| 1.3 | Forgot password | "Forgot your password?" → enter email | Reset email arrives (or is in the mail log); link sets a new password | | |
| 1.4 | Profile | Profile → change name, photo, language, timezone | Saved; dates show in the chosen timezone | | |
| 1.5 | Change password | Profile → Update password | Old password stops working, new one works | | |
| 1.6 | Two-factor sign-in | Profile menu → Two-factor → turn on with an authenticator app | Next sign-in asks for the 6-digit code; recovery codes work once each | | |
| 1.7 | Notifications | Open the bell; Notification settings | Unread count, mark as read, turn email off per type | | |
| 1.8 | Messages | Messages → New message | Message arrives for the other person with an unread badge | | |
| 1.9 | Privacy | Profile menu → Privacy → Download my data | A file with your own data downloads | | |
| 1.10 | Cookie notice | Open the site in a private window | Notice appears once; OK hides it; it never covers buttons | | |
| 1.11 | Phone use | Repeat a few checks on a phone | Pages fit the screen, menu row scrolls, buttons are easy to tap | | |
| 1.12 | Sign out | Profile menu → Log out | Back to the start page; back button doesn't show private pages | | |

## 2. Super admin

| # | Check | How | Expected | Result | Notes |
|---|---|---|---|---|---|
| 2.1 | Dashboard | Open the dashboard | Organization and user counts are correct | | |
| 2.2 | Create organization | Organizations → Add | Slug and licence key are made; the new admin can sign in | | |
| 2.3 | Edit / suspend organization | Edit an organization, change status | Users of a suspended organization can't use it | | |
| 2.4 | System settings | System Settings → General, Email, Uploads, Date & time, Languages | Saved; "Send test email" works; limits apply on upload pages | | |
| 2.5 | AI settings | System Settings → AI → add key → Test connection | "Connection works" (or a clear error) | | |
| 2.6 | Security & privacy | System Settings → Security & privacy | Activity log days, privacy policy link, "Always use HTTPS" save | | |
| 2.7 | Performance | System Settings → Performance | Status of cache/Redis/OPcache shown; "Clear cache" works | | |
| 2.8 | Backups | Backups → Back up now → Download | Zip downloads; with a password it asks for it when opened | | |
| 2.9 | Activity log | Activity log → filter → Export | Sign-ins and changes are listed; CSV opens in Excel | | |
| 2.10 | Web updater locked | Signed out, open /update | "Not found" | | |

## 3. Organization admin

| # | Check | How | Expected | Result | Notes |
|---|---|---|---|---|---|
| 3.1 | Dashboard | Open the dashboard | Numbers match the school's users, courses and enrollments | | |
| 3.2 | Add users | Users → Add teacher, Add student | They can sign in; they appear in the list | | |
| 3.3 | Import users | Users → Import → use the template CSV | Rows are created; bad rows are listed with the reason | | |
| 3.4 | Deactivate user | Turn a user off | They can no longer sign in | | |
| 3.5 | Staff roles | Settings → Staff roles → make a role without "Grade work"; give it to a teacher | That teacher can't open Grading | | |
| 3.6 | Branding | Settings → logo, colours, font | Shown on every page, the sign-in page and certificates | | |
| 3.7 | Courses | Courses → Create → add chapters, text/video/PDF/link lessons, reorder | Course builds; drag & drop keeps the order; preview shows lessons | | |
| 3.8 | Lesson editor safety | In a text lesson use the code view to add `<script>alert(1)</script>` | Saved text shows no pop-up for anyone | | |
| 3.9 | Publish / duplicate | Publish, archive, copy a course | Students only see published courses; the copy is a draft | | |
| 3.10 | Enroll students | Course → Students → Add | Student sees the course; can be removed again | | |
| 3.11 | Quiz | Add a quiz lesson: questions of each type, time limit, attempts, import CSV | Students can take it; settings are respected | | |
| 3.12 | Assignments | Add an assignment lesson with due date and file types | Students can submit; late work is marked late | | |
| 3.13 | Announcements | Announcements → to everyone / students / one course, with email | The right people see it; "seen by" counts go up | | |
| 3.14 | Analytics | Analytics → each tab, change date range, export CSV/PDF/Excel | Charts and numbers load; exports open correctly | | |
| 3.15 | Reports | Reports → course report, student report → export | Data matches what students did | | |
| 3.16 | Gamification | Settings → Gamification: points, levels, badges, rewards | Students earn points and badges; reward requests can be approved | | |
| 3.17 | Live classes | Live classes → schedule → take attendance → add recording | Students are notified; join marks attendance; recording appears | | |
| 3.18 | Payments | Payments → settings (test keys) → set a course price → plans | Student can pay; invoice PDF; refund removes access | | |
| 3.19 | Deletion requests | Privacy → approve / reject a student's request | Approved: account removed and emailed; rejected: student told why | | |
| 3.20 | Activity log | Activity → filter, export | School's own actions listed only | | |

## 4. Teacher

| # | Check | How | Expected | Result | Notes |
|---|---|---|---|---|---|
| 4.1 | Dashboard | Open the dashboard | Own courses, pending grading, students needing a nudge | | |
| 4.2 | Own courses only | Courses | Only courses they teach (unless given "Manage all courses") | | |
| 4.3 | Build content | Add a lesson and a quiz to an own course | Saved; students see it | | |
| 4.4 | Grade quiz essays | Grading → open an attempt → marks + feedback | Student sees the grade and feedback | | |
| 4.5 | AI grade suggestion | On an essay answer → "Suggest a grade with AI" | Suggestion shown; nothing saved until the teacher accepts | | |
| 4.6 | Grade assignments | Assignments → grade, return for changes, regrade | Student is notified each time; similarity % shown | | |
| 4.7 | Student progress | Course → Students → a student | Lesson status, time spent, quiz attempts | | |
| 4.8 | Announcement | Announcements → new for own course | Only that course's students get it | | |
| 4.9 | Message a course | Messages → message whole course | Every enrolled student receives it | | |
| 4.10 | Moderate discussion | Discussions → pin, lock, hide a post | Students see the change; hidden posts disappear for them | | |
| 4.11 | Live class | Live Classes → schedule for own course | Appears for students with a Join button | | |

## 5. Student

| # | Check | How | Expected | Result | Notes |
|---|---|---|---|---|---|
| 5.1 | Dashboard | Open the dashboard | Courses with progress, deadlines, latest announcements, points | | |
| 5.2 | Browse and enroll | Courses → open a free course → Enroll | Course opens at the first lesson | | |
| 5.3 | Learn | Open lessons, use Previous/Next, Mark complete | Progress bar goes up; "Resume" returns to the last lesson | | |
| 5.4 | Video / PDF | Open a video and a PDF lesson | Both play/show inside the page | | |
| 5.5 | Take a quiz | Start quiz → answer → leave → come back → submit | Answers are kept; result and review shown; retake if allowed | | |
| 5.6 | Timed quiz | Take a quiz with a time limit, let it run out | Quiz submits by itself | | |
| 5.7 | Submit assignment | Assignment lesson → write / upload → submit | "Submitted"; wrong file types are refused | | |
| 5.8 | Certificate | Finish all lessons of a course | Certificate appears; PDF downloads; verify link works | | |
| 5.9 | Discussion | Course discussion → new topic → reply | Teacher is notified; answer can be marked | | |
| 5.10 | Progress report | My Progress → export PDF | Courses, quiz scores, time spent | | |
| 5.11 | Achievements | Achievements, Leaderboard, Rewards → redeem | Points, badges and level shown; redeem reserves points | | |
| 5.12 | Live class | Live Classes → Join (15 min before) | Opens the meeting; attendance marked | | |
| 5.13 | Buy a course | Paid course → Buy (test card) | Enrolled at once; invoice under Billing | | |
| 5.14 | Ask AI | "Ask AI" button → ask about a lesson | Helpful answer about own courses | | |
| 5.15 | Delete my account | Privacy → Request deletion | Admin gets the request; student sees its status | | |
| 5.16 | Other students' data | Change a number in the address bar (e.g. another result id) | "Not found" or "Forbidden", never someone else's data | | |

## 6. Sign-off

| | Name | Date | Signature |
|---|---|---|---|
| Tested by | | | |
| Approved by | | | |

Open issues found during UAT:

| # | Page / step | What happened | Severity (high / medium / low) | Fixed? |
|---|---|---|---|---|
| 1 | | | | |
| 2 | | | | |
| 3 | | | | |
