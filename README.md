# Milind-AI

**A demo, developer-first AI project** — Laravel 12 application that integrates a local Ollama model for simple AI interactions. This repository is built for demo / portfolio purposes: it runs locally, demonstrates features, and is easy for other developers to extend.

---

## 🚀 Quick overview

* **Framework:** Laravel 12
* **Frontend:** Blade + Bootstrap (Metronic theme used where required). Many UI libs are loaded via CDN so a full frontend build is optional.
* **Database:** MySQL
* **AI Engine:** Ollama (local) — configured via `.env`
* **Purpose:** Demo project with an AI assistant endpoint, session + localStorage history, DB-backed "AI mode", and safe, read-only SQL querying when DB-mode is enabled.
* **Access:** Free for everyone — registration requires email verification before access (if auth is enabled in your fork)

---

## ⭐ What’s already included

* Controller(s) for AI interaction (`AiController`) with both non-streaming and streaming endpoints
* Services: `OllamaService`, `AiDatabaseService` (used for DB schema introspection and read-only query execution)
* Migrations & seeders for demo data (users, roles, sample tables)
* Blade view for AI UI (`resources/views/ai/index.blade.php`) with CDN-based Prism highlighting and simple JS streaming client
* Environment toggles for Ollama and DB-mode

---

## 🔧 Prerequisites (local development)

* PHP 8.2+ (compatible with Laravel 12)
* Composer
* MySQL (or compatible DB)
* Ollama installed locally and at least one model pulled (optional: `mistral` if you use the same model name)
* (Optional) Node.js & npm — **only required if you want to compile frontend assets locally** (Metronic builds or custom asset pipelines)

> **Important:** The provided UI loads Prism and some UI assets from CDNs. If you do not plan to modify the frontend assets or compile Metronic locally, you can skip running `npm install` / `npm run dev`.

---

## ⚙️ Environment variables

Copy `.env.example` → `.env` and set the following keys (minimum):

```env
APP_NAME=Milind-AI
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=milind_ai
DB_USERNAME=root
DB_PASSWORD=

# Local Ollama (AI)
OLLAMA_ENDPOINT=http://127.0.0.1:11434
OLLAMA_MODEL=mistral

# Demo toggle: store AI prompts/responses in DB when true
MILIND_AI_DB_MODE=true

# Broadcasting (for realtime features, optional)
BROADCAST_DRIVER=log
CACHE_DRIVER=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
```

* `OLLAMA_ENDPOINT`/`OLLAMA_MODEL` must match your local Ollama installation. If Ollama is not running, AI features gracefully degrade to helpful error messages and the app continues functioning.
* `MILIND_AI_DB_MODE=true` enables DB-mode behavior (stores/uses AI interactions in DB). Toggleable at runtime via `/db:on` and `/db:off` commands in the chat UI (controller handles these commands).

---

## 💾 Install & run (minimal — no npm required)

If you only want to run the demo UI (CDN assets):

```bash
# 1) clone
git clone <your-repo-url>
cd repo

# 2) php deps
composer install
cp .env.example .env
php artisan key:generate
# update .env for DB and OLLAMA

# 3) run migrations + seeders
php artisan migrate --seed

# 4) storage permissions
sudo chown -R $USER:www-data storage bootstrap/cache || true
chmod -R 775 storage bootstrap/cache || true

# 5) start local server
php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000` in your browser.

**Notes:**

* If you *do* want to compile frontend assets (Metronic/custom SASS, local JS) then run:

  ```bash
  npm install
  npm run dev
  ```

  This step is optional for the provided demo because the Blade views reference CDN assets (Prism, Bootstrap, Font Awesome). Only run npm when you modify or build local assets.

---

## 🧠 Ollama setup (local AI)

This project expects a local Ollama server accessible at `OLLAMA_ENDPOINT`.

High-level steps:

1. Install Ollama on your machine following Ollama docs.
2. Pull a model (example: `mistral`) if required: `ollama pull mistral` (or use `ollama` commands appropriate for your version).
3. Start the Ollama daemon/agent so it listens on `127.0.0.1:11434` (or set `OLLAMA_ENDPOINT` to your endpoint).

If Ollama is down, the controller logs the error and returns a helpful message — the rest of the application remains functional.

---

## 🧪 Demo & AI usage

* Visit the AI page (the route implemented by `AiController@index`) to open the assistant.
* The UI keeps history in session and also merges localStorage history for offline continuity.
* Supported commands (typed into the chat box):

  * `/db:on` → enable DB mode for read-only data queries
  * `/db:off` → disable DB mode
  * Regular natural-language questions → forwarded to Ollama

**DB-mode behavior:** when enabled the controller will detect database-related queries (keywords like `driver`, `load`, `vehicle`, `count`, `how many`) and will:

1. Ask the AI to generate a `SELECT`-only SQL query based on a schema prompt
2. Validate the SQL to ensure it is read-only
3. Execute the query via `AiDatabaseService` and summarize the results back through the AI (or a fallback summarizer)

---

## 🛡️ Error handling & troubleshooting

* **Ollama not reachable**: check `OLLAMA_ENDPOINT`, ensure Ollama is running.
* **Migrations fail**: ensure DB credentials in `.env` are correct and DB user has privileges.
* **Storage permission errors**: ensure `storage` and `bootstrap/cache` are writable by the web server user.
* Logs: `storage/logs/laravel.log`

If streaming fails, the JS client will show an error and fallback to a non-streamed response (controller handles stream read exceptions and logs them).

---

## 🧭 Project structure (high-level)

* `app/Http/Controllers/AiController.php` — AI endpoints (ask + streamAsk + clearHistory)
* `app/Services/OllamaService.php` — wrapper for Ollama API calls
* `app/Services/AiDatabaseService.php` — DB introspection + safe query runner
* `database/migrations` & `database/seeders` — DB schema + demo data
* `resources/views/ai/index.blade.php` — AI UI (uses CDN Prism & inline JS for streaming)
* `routes/web.php` — web routes (AI endpoints)

---

## ✅ What changed from previous README

* **Laravel 12** specified
* Clarified: **npm is optional** — only required to compile local frontend assets (Metronic build). CDN-based demo does not need npm.
* `.env`/Ollama notes updated to match your existing setup (`OLLAMA_ENDPOINT`, `OLLAMA_MODEL`, `MILIND_AI_DB_MODE`).

---

## 🤝 Next steps I can help with

* Add a demo accounts section (list seeded credentials) to README
* Add CI / GitHub Actions to run tests and static analysis
* Add explicit Ollama start commands for your OS (if you tell me which OS)
* Review `AiController` for small Laravel-12 improvements (types, return types)

If you want the README to include a short **seeded credentials** block and a small **quick-start script**, tell me and I’ll add them.

---

*Happy hacking — Milind!*
