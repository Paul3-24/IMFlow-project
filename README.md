# IMFlow – Instructional Materials Workflow System

**Bohol Island State University – Candijay Campus · Instructional Materials Development Center (IMDC)**

IMFlow gives faculty, reviewers and IMDC staff one clear path for submitting, checking, reviewing, revising, approving and archiving instructional materials. Version 2 adds the **IMFlow AI Assistant**: document analysis, a writing assistant, AI-assisted preliminary evaluation, a revision assistant, a chatbot and workflow insights. AI output is always labelled as a suggestion, and a person makes every official decision.

Stack: PHP 8.1+ (PDO + pdo_pgsql, curl), PostgreSQL 13+, Bootstrap 5.3, Bootstrap Icons, Chart.js 4. There is no Composer and no build step.

| Guide | What it covers |
|---|---|
| This README | Installation on XAMPP, roles, workflow, security, troubleshooting |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Creating the database, pgAdmin 4, the schema, sample records, backup and restore |
| [`docs/AI.md`](docs/AI.md) | Configuring the AI provider, privacy safeguards, each AI feature, limits and logs |

---

## 1. Requirements

| Component | Version | Notes |
|---|---|---|
| XAMPP (Apache + PHP) | PHP **8.1 or newer** | XAMPP 8.2.x recommended |
| PostgreSQL Server | 13 – 17 | Comes with **pgAdmin 4** in the EnterpriseDB installer |
| PHP extensions | `pdo_pgsql`, `pgsql`, `fileinfo`, `mbstring`, `zip`, `curl` | `zip` reads DOCX files; `curl` talks to the AI provider |
| Browser | Any current Chrome / Edge / Firefox | Needs internet for Bootstrap, Icons, Chart.js and the font CDNs |
| *(optional)* Poppler `pdftotext` | any | Better text extraction from unusual PDFs. IMFlow has a built-in PDF reader, so this is optional |

## 2. Installation (Windows + XAMPP)

### Step 1 – Copy the project
Extract the folder to `C:\xampp\htdocs\imflow` so that `C:\xampp\htdocs\imflow\index.php` exists.

### Step 2 – Enable the PHP extensions
Open `C:\xampp\php\php.ini` (XAMPP Control Panel → Apache → Config → PHP (php.ini)) and make sure these lines have **no** leading `;`:

```ini
extension=pdo_pgsql
extension=pgsql
extension=fileinfo
extension=mbstring
extension=zip
extension=curl

upload_max_filesize = 25M
post_max_size = 120M
max_execution_time = 180
```

On some Windows setups `pdo_pgsql` also needs `libpq.dll`. If you get *"could not find driver"*, copy `C:\xampp\php\libpq.dll` into `C:\xampp\apache\bin\`, then restart Apache.

If you will use an online AI provider, PHP also needs a CA certificate bundle for HTTPS. Download `cacert.pem` from https://curl.se/docs/caextract.html into `C:\xampp\php\extras\ssl\` and set:
```ini
curl.cainfo = "C:\xampp\php\extras\ssl\cacert.pem"
openssl.cafile = "C:\xampp\php\extras\ssl\cacert.pem"
```

Restart Apache from the XAMPP Control Panel.

### Step 3 – Create the database
In pgAdmin 4: right-click **Databases → Create → Database…**, name it `imflow`, Save. Select it, open **Tools → Query Tool**, open `database/imflow.sql` and press **Execute (F5)**. *(Optional)* Do the same with `database/sample_data.sql` to load five sample materials with AI results.

Command-line equivalent:
```bash
psql -U postgres -c "CREATE DATABASE imflow ENCODING 'UTF8'"
psql -U postgres -d imflow -f database/imflow.sql
psql -U postgres -d imflow -f database/sample_data.sql   # optional
```
> Re-running `imflow.sql` **drops and recreates** every IMFlow table. Don't run it against live data.
> A dedicated database user (instead of `postgres`), pgAdmin connection settings, and backups are explained in [`docs/DATABASE.md`](docs/DATABASE.md).

### Step 4 – Configure the environment (.env)
Credentials are **not** stored in the source code. Copy `.env.example` to `.env` in the project folder and fill it in:

```ini
DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=imflow
DB_USER=postgres
DB_PASSWORD=your-postgres-password

AI_PROVIDER=mock          # offline demo; see docs/AI.md to connect a real AI provider
```

`config/config.php` and `config/ai.php` read these values with `getenv()`. Real environment variables always win over `.env`, so on a server you can set them in Apache (`SetEnv DB_PASSWORD ...` in the virtual host), in the Windows system environment, or in your host's control panel, and leave `.env` out entirely. The bundled `.htaccess` blocks web access to `.env`. Never commit `.env` or send it to anyone.

### Step 5 – Open it
Go to **http://localhost/imflow/**.

### Demo accounts (password `Imflow@2026`)
| Role | Username | Email |
|---|---|---|
| Administrator | `admin` | admin@bisu.edu.ph |
| IMDC Staff | `staff` | staff@bisu.edu.ph |
| Reviewer | `reviewer` | reviewer@bisu.edu.ph |
| Faculty | `faculty` | faculty@bisu.edu.ph |

**Before going live:** change these passwords (or deactivate the accounts), turn **Demo mode** off in *System Settings*, set `APP_ENV=production`, and review the AI privacy settings in *System Settings → IMFlow AI*.

## 3. Roles and permissions

| Capability | Faculty | Reviewer | IMDC Staff | Admin |
|---|:-:|:-:|:-:|:-:|
| Submit, revise, track own materials | ✓ | | | |
| AI Document Analyzer, Writing Assistant, Chatbot | ✓ | ✓ | ✓ | ✓ |
| AI Revision Assistant (check own draft before resubmitting) | ✓ | | | |
| Evaluate assigned materials | | ✓ | | |
| AI Preliminary Evaluation and feedback suggestions | | ✓ (assigned) | | ✓ |
| AI Revision Comparison (compare versions, verify) | | ✓ (assigned) | ✓ | ✓ |
| Verify faculty registrations | | | ✓ | ✓ |
| Completeness check, assign reviewers | | | ✓ | ✓ |
| **Final approval decision** | | | | ✓ |
| Archive approved materials | | | ✓ | ✓ |
| Reports, exports, AI Workflow Insights | | | ✓ | ✓ |
| Users, settings, criteria, AI configuration, audit logs | | | | ✓ |

Permissions are enforced on the server in every page, action and API call (`includes/auth.php` → `ROLE_PERMISSIONS`, `services/AIService.php` → `FEATURES`). The sidebar only hides links; it is not what protects a page.

## 4. Workflow

```
Draft → Submitted → Under Initial Checking → Awaiting Reviewer Assignment → Under Review
      ↘ (incomplete) Revision Required ← (reviewer requests revisions / admin decision)
        Revision Required → Resubmitted → (re-check / re-assign / decide)
Under Review | Resubmitted → Approved → Archived
                           ↘ Rejected
```

* **Faculty** saves a draft and then submits it with a main file. Before submitting, they can run the **AI Document Analyzer** and **AI Writing Assistant** on it.
* **IMDC staff** run the completeness check, then **staff or admin** assign reviewers.
* **Reviewer** scores the material against the configurable evaluation criteria. They may first run an **AI Preliminary Evaluation**, accept, edit or reject each suggested comment, and copy the accepted text into their review draft. Scores are never filled in by the AI; the reviewer enters and submits every score.
* When every reviewer has submitted, revisions go back to the faculty member automatically, or the admin is asked for a decision.
* **Faculty** revise. The **AI Revision Assistant** checks a draft against the reviewer comments before they resubmit; after resubmission the reviewer can run an **AI Revision Comparison** and must verify or dispute it.
* **Admin** records the final decision. **Staff or admin** archive approved materials.

No AI feature changes a submission's status, a score or a decision. Every status change is stored in `submission_status_history`.

## 5. Features at a glance
* Landing, login, registration with verification, forgot/reset password.
* Role dashboards with stat cards, progress trackers, charts and an **IMFlow AI** panel listing each role's AI tools.
* Submissions, review forms with weighted criteria, version comparison, notifications, archive, nine exportable reports and audit logs.
* **IMFlow AI** (sidebar item and floating chat button):
  * *Faculty*: AI Document Analyzer, AI Writing Assistant (downloadable edited copy; the original file is never changed), AI Revision Assistant, IMFlow AI Chatbot.
  * *Reviewers*: AI Preliminary Evaluation, AI Feedback Suggestions, AI Document Summary, AI Revision Comparison.
  * *Administrators*: AI Workflow Insights, AI Submission Analytics, Common Document Issues, AI Configuration Settings (switches, limits, privacy, knowledge base, usage log).

## 6. Security
* Passwords use `password_hash()` / `password_verify()`; every query is a prepared PDO statement; every POST (including the JSON APIs) needs a CSRF token.
* Database and AI credentials live in environment variables / `.env`, never in source files or in the browser. AI requests are made by the PHP server; `assets/js/ai.js` only calls IMFlow's own `api/ai.php`.
* Sessions use HttpOnly, SameSite cookies, ID regeneration and idle timeouts. A Content-Security-Policy blocks inline scripts.
* Uploads are checked for extension, size, real MIME type and file structure, stored under random names in `storage/uploads/`, and served only after a permission check.
* AI safeguards: per-feature switches, role checks, per-user hourly/daily limits, input size caps, redaction of e-mails/phone numbers/ID numbers, an institutional-authorization switch plus a per-request confirmation before content goes to an external provider, and a log of every AI request. Details in [`docs/AI.md`](docs/AI.md).
* `.htaccess` blocks `/config`, `/includes`, `/services`, `/controllers`, `/database`, `/docs`, `/storage` and `.env`.

## 7. Folder structure
```
imflow/
├── index.php, login.php, register.php, forgot-password.php, reset-password.php, logout.php
├── .env.example            copy to .env (DB and AI credentials)
├── app/                    authenticated pages
│   ├── dashboard.php, submissions.php, submission.php, submission-new.php, revise.php, review.php, …
│   ├── ai/                 IMFlow AI pages: index, analyze, writing, result, edited-copy,
│   │                       evaluate, revision, chat, insights
│   └── admin/              users, reviewers, reports, settings, ai-settings, audit-logs, …
├── api/                    notifications.php, ai.php (JSON endpoints)
├── config/                 config.php (app + DB), ai.php (AI provider)
├── controllers/            AIController.php
├── services/               AIService (provider gateway + guardrails), DocumentAnalysisService,
│                           RevisionAnalysisService, ChatbotService, InsightsService,
│                           TextExtractor (PDF/DOCX), DocxWriter, MockAI (offline demo)
├── includes/               bootstrap, env loader, db, auth, workflow engine, uploads, ai_ui, layout/
├── assets/                 css/app.css, js/app.js, js/ai.js, img/
├── database/               imflow.sql (schema + seed), sample_data.sql (optional samples)
├── docs/                   DATABASE.md, AI.md
└── storage/                uploads/ (incl. samples/) and logs/ – writable, not web-accessible
```

## 8. Email
XAMPP usually has no mail server, so outgoing messages are written to `storage/logs/mail.log`. In **Demo mode** the password-reset link is also shown on screen. To send real email, configure SMTP in `php.ini` / `sendmail.ini` and turn on *Send e-mail via PHP mail()* in System Settings.

## 9. Deploying to a server
1. Use HTTPS. Cookies become `Secure` automatically.
2. Set `APP_ENV=production`, turn off demo mode, change the demo passwords.
3. Put credentials in the server environment (or a `.env` readable only by the web server user).
4. Make `storage/` writable by the web server and keep it non-public. On Nginx, deny `/config`, `/includes`, `/services`, `/controllers`, `/storage`, `/database`, `/docs` and `/.env`.
5. Back up the database and `storage/uploads/` regularly – see [`docs/DATABASE.md`](docs/DATABASE.md#5-backup-and-restore).

## 10. Troubleshooting
| Symptom | Fix |
|---|---|
| "could not find driver" | Enable `pdo_pgsql` and `pgsql` in php.ini, copy `libpq.dll` (Step 2), restart Apache |
| "password authentication failed" | Check `DB_USER` / `DB_PASSWORD` in `.env` |
| Links point to the wrong path | Set `APP_BASE_URL=/imflow` in `.env` |
| Upload fails or "larger than the server allows" | Raise `upload_max_filesize` and `post_max_size` in php.ini |
| AI: "The PHP curl extension is not enabled" | Enable `extension=curl`, restart Apache |
| AI: "certificate problem" | Set `curl.cainfo` (Step 2) |
| AI: "has not been authorized by the institution" | An admin must record the authorization in *System Settings → IMFlow AI* (see `docs/AI.md`) |
| AI: "rejected the API key" | Check the key in `.env` / the server environment |
| AI: "No readable text" on a PDF | The PDF is scanned images. Upload the DOCX or a text-based PDF |
| Errors | See `storage/logs/php-error.log` |
