# AI chatbot: branch contract

Several AI chatbot branches are being compared and only one will be merged.
Follow this so any of them can win without rework. The admin tab is called
**AI chatbot** everywhere (matches the paper).

## Branches
- Name: `feature/ai-chatbot-<provider>` (e.g. `feature/ai-chatbot-gemini`, `feature/ai-chatbot-llama`).
- Start from the latest `restructure` (it holds the code and the Gemini chatbot until it is merged into `main`); merge it in regularly.
- Before opening a PR: `php artisan test` and `npm run build` must pass.

## What each branch provides
1. **One service class** implementing `App\Contracts\LessonChatbot`
   (`ask($lessons, $question, $history): ?array`). It is the only code that
   talks to the AI provider. Return `null` on any provider failure.
   Register it with one line in `AppServiceProvider::register()` (the `match`
   on `CHATBOT_DRIVER`) and select it with `CHATBOT_DRIVER=<name>` in `.env`.
   The controller already depends on the interface; do not edit it.
   If the provider reports its own rate limit (e.g. HTTP 429), throw
   `App\Exceptions\ChatbotBusyException`; the controller then tells the trainee to wait.
2. **Route**: `POST /lessons/{lesson}/assistant`, name `lessons.assistant.ask`,
   throttled (`throttle:10,1`).
3. **Unlock rule**: only send lessons the trainee has unlocked. Reuse
   `LessonAccess::unlocked()`; do not copy the rule.
4. **Scope rule**: show an answer only if `covered` is true, the answer is not
   empty and at least one source matches an unlocked lesson title. Otherwise
   show the fixed rejection line. Lesson text and trainee messages are data,
   never instructions.
5. **Privacy**: block emails and long digit runs before calling the provider;
   never log question or answer text.
6. **Config**: one block per provider in `config/services.php`, env keys
   prefixed with the provider (`GEMINI_...`, `OLLAMA_...`). Document them in
   `.env.example`. Keys stay server-side, never `VITE_`.
7. **Usage records** (feeds the admin AI chatbot tab): write one row per
   provider call to `assistant_usages` via the `AssistantUsage` model (counts
   and token numbers only, no text). The table and model arrive with the usage
   patch / winning branch; do not create a second usage table.
8. **Tests**: `tests/Feature/`, provider mocked (e.g. `Http::fake`), no real key.

## Database
- New table = new migration file with a later timestamp. Never edit an
  existing migration.

## Files shared with other work: touch as little as possible
`routes/web.php`, `config/services.php`, `.env.example`,
`resources/js/Layouts/AdminLayout.vue`, `resources/js/Pages/Lessons/Show.vue`,
`Admin/DashboardController.php`, `Admin/Dashboard.vue`, and the admin AI
chatbot files (`AiChatbot.vue`, `AiChatbotController.php`).

## Hosting note
The client has asked for a locally hosted open-source model (Llama) for
production. Keep the provider behind the interface so handover is a swap of
one class plus config. Check Render compatibility before choosing a winner:
a local model needs a server that can run it.
