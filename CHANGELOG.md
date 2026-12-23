# Changelog

## Unreleased: 2FA branch follow-up (2026-12-11 to 2026-12-12)

Everything below is new since commit `a931355` ("module nd lesson side bar is bigger").

### Added

**Final exam retakes**
- Trainees get 3 final exam attempts per course, shown as "Attempt X of 3" on the exam page, the result page and the course list ("2 of 3 attempts left").
- After the 3rd failed attempt the course resets: every lesson quiz and module is cleared and the trainee redoes the whole course, then gets 3 new attempts.
- The final exam locks once passed. The exam page and its submit action are blocked on the server, not only hidden.
- Each attempt draws a random set of questions from the bank, in shuffled order. The draw is saved, so refreshing the page keeps the same questions, and answers are graded against the questions shown.
- New admin setting "Questions per exam". The bank must hold at least 5 more questions than the exam draws, and a pop-up blocks saving a number that breaks this. A warning shows if the bank later drops below the rule. Leaving it empty uses the whole bank, shuffled.
- Failed attempts before a reset stay in the supervisor's history with a "Course reset" badge and no longer count toward the new 3. Monitoring has a new "Course reset" status and filter.
- Existing trainees start with a clean 3 attempts.

**Reminders**
- Weekly automatic reminders, by in-app bell and email, to enrolled trainees who haven't passed the final exam, including course resets. Run with `php artisan training:send-reminders`, scheduled daily at 8:00 AM Philippine time (needs the Laravel scheduler running). Each course is reminded at most once a week.
- New supervisor **Reminders** page: filter by course, module not done, status and name, then send a reminder now (once per trainee per 24 hours) or export the filtered list to Excel or PDF.

**Analytics**
- Analytics now has two tabs, **Overview** and **Trainee master list**.
- Overview: new course and region filters. Final exam figures (pass rate, results by course) count current attempts only, leaving out archived attempts and those from before a course reset.
- Trainee master list: every trainee's lesson quiz and final exam results in one list. Filter by course, module, lesson, quiz or exam, result, region and name. Shows the latest final exam attempt with attempts used ("2 of 3"), or all attempts with Course reset and Archived badges. 50 rows per page. Export to Excel or PDF with the filters applied (PDF holds up to 1,500 rows; Excel has no limit).

**Supervisor**
- Lesson quiz scores by module and lesson on each trainee's detail page.

### Changed
- Exam time limit is shown and set in hours: presets of 1 hr, 1 hr 30 min and 2 hrs, plus "Others" with a custom value (typed, or arrows in half-hour steps). The server accepts 30 minutes to 8 hours in half-hour steps (previously 15 minutes to 8 hours in any minute).
- The trainee's exam countdown shows as h:mm:ss (for example 2:00:00).
- Wording: "assessment" is now "quiz" or "final exam" on the Terms and Privacy pages. The admin quiz preview label "Module Quiz" is now "Lesson Quiz". The legal version was not bumped, so users aren't asked to accept again.
- "Questions per exam" is no longer auto-set to the bank size when questions are added or deleted. Existing courses reset to empty, meaning the whole bank.
- The demo seeder sets "Questions per exam" to empty.

### Database migrations
- `2026_12_11_000001_add_final_exam_attempt_limits`: `question_ids` and `reset_at` on `exam_attempts`; `exam_question_ids` and `exam_attempts_since` on `enrollments`; `exam_settings.question_count` becomes nullable.
- `2026_12_11_000002_add_last_reminded_at_to_enrollments`: `last_reminded_at` on `enrollments`.

### Tests
- Added tests for lesson quiz scores, final exam attempts, reminders and the analytics master list.
- Removed the 3 password confirmation tests (those routes are commented out on purpose) and updated the profile tests to the current form (the email can't be edited). The full suite passes with 120 tests.

### Deploy notes
- Run `php artisan migrate` and `npm run build`.
- Automatic reminders only send while the scheduler is running: a cron job running `php artisan schedule:run` every minute, or `php artisan schedule:work` for a demo.
- Reminder emails need working `MAIL_` settings and a correct `APP_URL`.

## Unreleased: Gemini lesson chatbot (2026-12-16 to 2026-12-23)

### Added

**Lesson chatbot**
- A floating button on lesson pages opens a right-side chat panel. It answers only from the lessons the trainee has unlocked, using the Gemini API with a server-side key. Anything outside the lessons gets a fixed rejection line.
- It can reword lesson content: summaries, key terms, layman's terms, translation, and analogies in a style the trainee picks (for example gaming). Facts still come only from the lessons.
- Checks that don't rely on the model: an answer is shown only if it is marked covered, is not empty and cites an unlocked lesson. Emails and long numbers are blocked before anything is sent to Gemini.
- Shared unlock rule (`LessonAccess`) now used by both the lesson pages and the chatbot.

**Admin**
- New admin **AI chatbot** tab: today's requests against the daily limit, monthly questions, tokens, estimated cost and problems. A summary card on the admin dashboard links to it. Only counts are stored, never question or answer text.
- New `assistant_usages` table (run `php artisan migrate`).

**For other chatbot providers**
- `LessonChatbot` interface and the `CHATBOT_DRIVER` setting: another provider (for example a local Llama) replaces Gemini by adding one class and one line. Contract and branch guide in `spt-platform/docs/ai-chatbot-contract.md`.

### Changed
- One retry when Gemini returns a server error or drops the connection.
- A "busy, please wait a minute" message when Gemini's own rate limit is reached.
- A reply that quotes the chatbot's rules is replaced with the fixed rejection line and logged as rejected.
- Chat footer now says questions are sent to Google's Gemini service.
- New optional setting `GEMINI_TEMPERATURE` (empty by default).

### Fixed
- Valid answers were rejected when Gemini wrote a lesson title slightly differently. Titles are now matched leniently, and rejected questions are logged (status only, no text).

### Setup
- Env keys: `CHATBOT_DRIVER`, `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_TIER`, `GEMINI_DAILY_LIMIT`, `GEMINI_PRICE_INPUT`, `GEMINI_PRICE_OUTPUT`, and optionally `GEMINI_TEMPERATURE`. The key stays on the server and is never exposed to the browser.
- The free tier is for demos with made-up data only. Paid use needs a billing account and the price settings above.