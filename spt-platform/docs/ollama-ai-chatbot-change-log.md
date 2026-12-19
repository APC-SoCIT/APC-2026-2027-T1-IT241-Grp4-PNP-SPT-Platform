# Ollama Lesson Assistant Change Log

## 2026-12-19 — Port to the restructure repository

### Changes

- Added `CHATBOT_BACKEND` selection, defaulting to Gemini; Ollama is selected only when explicitly set to `ollama`.
- Added a separate, Ollama-prefixed lesson assistant, usage analytics page, routes, models, tables, middleware, service provider, and console commands. Existing Gemini routes, UI, controllers, and usage table remain unchanged.
- Switched only the lesson page's assistant mount based on the selected backend.
- Appended Ollama security-testing guidance to the repository README.

### Added files

- `app/Console/Commands/EvaluateOllamaLessonAssistant.php`
- `app/Console/Commands/SeedOllamaDemoAiUsage.php`
- `app/Console/Commands/TestOllamaLessonAssistantLimits.php`
- `app/Contracts/OllamaLessonChunkRetriever.php`
- `app/Http/Controllers/Admin/OllamaAiChatbotAnalyticsController.php`
- `app/Http/Controllers/OllamaLessonAssistantController.php`
- `app/Http/Middleware/LimitOllamaLessonAssistantRequests.php`
- `app/Models/OllamaAiUsageLog.php`
- `app/Models/OllamaAiUsageSettingAudit.php`
- `app/Providers/OllamaAssistantServiceProvider.php`
- `app/Services/OllamaAiUsageLogger.php`
- `app/Services/OllamaKeywordLessonChunkRetriever.php`
- `app/Services/OllamaLessonAssistantRateLimiter.php`
- `config/ollama_lesson_assistant.php`
- `database/migrations/2026_12_19_000001_create_ollama_ai_usage_logs_table.php`
- `database/migrations/2026_12_19_000002_create_ollama_ai_usage_setting_audits_table.php`
- `resources/js/Components/OllamaLessonAssistant.vue`
- `resources/js/Pages/Admin/OllamaAiChatbot/Index.vue`
- `tests/Evaluation/ollama_injection_corpus.json`
- `tests/Evaluation/ollama_lesson_assistant_cases.json`
- `tests/Feature/OllamaLessonAssistantPenTestRegressionTest.php`
- `tests/Unit/OllamaLessonAssistantBridgeGuardTest.php`
- `tests/Unit/OllamaLessonAssistantGuardTest.php`

### Additive shared-file changes

- `.env.example`, `app/Http/Controllers/LessonViewController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `bootstrap/providers.php`, `config/logging.php`, `config/services.php`, `resources/js/Layouts/AdminLayout.vue`, `resources/js/Pages/Lessons/Show.vue`, `routes/web.php`, and the repository-root `README.md`.

### Validation run

- `php artisan test tests/Feature/OllamaLessonAssistantPenTestRegressionTest.php tests/Unit/OllamaLessonAssistantBridgeGuardTest.php tests/Unit/OllamaLessonAssistantGuardTest.php`: 64 passed (1,572 assertions).
- Existing Gemini coverage, `php artisan test tests/Feature/AssistantUsageTest.php tests/Feature/LessonAssistantTest.php`: 16 passed (97 assertions).
- PHP syntax checks for the new Ollama PHP files: passed.
- `npm run build`: passed.
- Ollama routes and commands were listed successfully with `php artisan route:list --path=ollama --except-vendor` and `php artisan list --raw`.
- `php artisan migrate:status` was attempted with a disposable in-memory SQLite database and reported `Migration table not found`; no migrations were applied. The destination has no `.env` or database file, so the configured project database status could not be checked.
- No live Ollama evaluation, capacity test, or server start/restart was performed.
