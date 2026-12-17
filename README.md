# IMFlow – Instructional Materials Workflow System

**Bohol Island State University – Candijay Campus · Instructional Materials Development Center (IMDC)**

IMFlow is a web system for the instructional materials (IM) process at BISU Candijay. Faculty submit materials, IMDC staff check them and assign reviewers, reviewers evaluate them, faculty revise, and the administrator records the final decision and archives approved materials.

IMFlow also includes **IMFlow AI**, a set of assistive tools. They can analyze a document, compare it with a BISU template, check whether Intended Learning Outcomes (ILOs) match the content and assessments (using TF-IDF and Sentence-BERT), suggest review comments, and answer questions. **AI output is always labelled as a suggestion. People make every official decision:** the AI never approves, rejects, scores or changes the status of a material.

This guide is written so that an adviser or panel member can install the system on a Windows laptop, sign in with ready-made accounts, and try the whole workflow in about 30 minutes.

| Part | For |
|---|---|
| [A. Quick start (install and open)](#a-quick-start-windows--xampp) | Anyone running the system for the first time |
| [B. Demo accounts](#b-demo-accounts) | Signing in as each role |
| [C. Guided tour: try the whole workflow](#c-guided-tour-try-the-whole-workflow) | Seeing what each role does, step by step |
| [D. Trying the AI features](#d-trying-the-ai-features) | ILO alignment, template check, AI assistant |
| [E. Troubleshooting](#e-troubleshooting) | Common errors and fixes |
| [F. Technical reference](#f-technical-reference) | Roles, workflow states, security, folders, deployment |

More detail: [`docs/DATABASE.md`](docs/DATABASE.md) (database, pgAdmin, backups) and [`docs/AI.md`](docs/AI.md) (AI providers, privacy, every AI feature).

---

## A. Quick start (Windows + XAMPP)

### What you need

| Software | Where to get it | Notes |
|---|---|---|
| **XAMPP** with PHP 8.1 or newer | apachefriends.org | Only Apache is used. MySQL is **not** needed |
| **PostgreSQL** 13–17 | postgresql.org → Download → Windows (EDB installer) | Includes **pgAdmin 4**. Remember the password you set for the `postgres` user |
| A browser | Chrome, Edge or Firefox | Needs internet the first time (Bootstrap and icons load from a CDN) |
| *(optional)* **Python 3.10+** | python.org | Only for the Sentence-BERT method of the ILO alignment check. Everything else works without it |

### Step 1 – Copy IMFlow into XAMPP
Unzip `IMFlow-v4-ILO-Alignment.zip` and move the `imflow` folder to `C:\xampp\htdocs\`.
Check that this file exists: `C:\xampp\htdocs\imflow\index.php`.

### Step 2 – Turn on the PHP extensions
1. Open the **XAMPP Control Panel** → Apache row → **Config** → **PHP (php.ini)**.
2. Find these lines and remove the `;` at the start of each one (add any line that is missing):
   ```ini
   extension=pdo_pgsql
   extension=pgsql
   extension=fileinfo
   extension=mbstring
   extension=zip
   extension=curl
   ```
3. In the same file, set these values so larger documents can be uploaded:
   ```ini
   upload_max_filesize = 25M
   post_max_size = 120M
   max_execution_time = 180
   ```
4. Save, then **Stop** and **Start** Apache.

> If you later see *"could not find driver"*, copy `C:\xampp\php\libpq.dll` into `C:\xampp\apache\bin\` and restart Apache.

### Step 3 – Create the database and load the sample data
Open **pgAdmin 4** and sign in with your PostgreSQL password.

1. Right-click **Databases** → **Create** → **Database…**. Name it `imflow` and click **Save**.
2. Click the new `imflow` database, then **Tools** → **Query Tool**.
3. Click the **Open File** icon, choose `C:\xampp\htdocs\imflow\database\imflow.sql`, and press **F5** (Execute). This creates all 36 tables and the demo accounts.
4. Do the same for these two files, in this order. They add realistic sample materials so every screen has something to show:
   - `database\sample_data.sql`: 5 materials at different stages (approved, revision required, resubmitted, submitted, draft) with AI results
   - `database\sample_reviewer_assignments.sql`: 2 extra reviewers, 2 extra faculty, and 2 materials assigned for review (one completed review, one draft review, several pending)

Prefer the command line? Open *Command Prompt* in `C:\xampp\htdocs\imflow` and run (adjust the PostgreSQL version in the path):
```bat
set PATH=%PATH%;C:\Program Files\PostgreSQL\16\bin
psql -U postgres -c "CREATE DATABASE imflow ENCODING 'UTF8'"
psql -U postgres -d imflow -f database\imflow.sql
psql -U postgres -d imflow -f database\sample_data.sql
psql -U postgres -d imflow -f database\sample_reviewer_assignments.sql
```

> ⚠ Running `imflow.sql` again **erases all IMFlow data** and starts fresh. That is useful for resetting the demo, but don't do it on real data.

### Step 4 – Tell IMFlow your database password
1. In `C:\xampp\htdocs\imflow`, copy `.env.example` and rename the copy to `.env`.
   (In File Explorer, turn on *View → File name extensions* so the name is exactly `.env`, not `.env.txt`.)
2. Open `.env` in Notepad and set your PostgreSQL password:
   ```ini
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_NAME=imflow
   DB_USER=postgres
   DB_PASSWORD=the-password-you-chose-when-installing-PostgreSQL

   AI_PROVIDER=mock
   ```
   `AI_PROVIDER=mock` runs every AI feature **offline** with a built-in demo engine. No API key is needed, and no document leaves the computer. To use a real AI model (for example Google Gemini), see [D.4](#d4-using-a-real-ai-provider-optional).

### Step 5 – Open IMFlow
Go to **http://localhost/imflow/** in your browser. You should see the IMFlow landing page. Click **Log in**.

### Step 6 *(optional)* – Turn on the Sentence-BERT method
The ILO alignment check compares two NLP methods. **TF-IDF works right away.** Sentence-BERT needs Python and a small model (about 90 MB):

```bat
cd C:\xampp\htdocs\imflow
pip install -r nlp\requirements.txt
python nlp\download_model.py
```
No internet for the download? Unzip `IMFlow-v4-SBERT-model.zip` into `C:\xampp\htdocs\imflow\nlp\models\` instead.
If Windows says `python` is not found, add `NLP_PYTHON=C:\path\to\python.exe` to `.env`.
If Sentence-BERT isn't set up, its checkbox is simply greyed out and TF-IDF still runs.

---

## B. Demo accounts

Every account uses the password **`Imflow@2026`**. You can sign in with the email or the username. While **Demo mode** is on, the login page also lists these accounts.

| Role | Name | Email | What to look at |
|---|---|---|---|
| **Administrator** | IMDC Administrator | `admin@bisu.edu.ph` | Everything, plus final approval, settings, AI settings, ILO Alignment Lab, audit logs |
| **IMDC Personnel** | Maria Dela Cruz | `staff@bisu.edu.ph` | Completeness checks, reviewer assignment, BISU templates, reports, archive |
| **Reviewer** | Jose Reyes | `reviewer@bisu.edu.ph` | 3 completed reviews and 2 pending ones |
| **Reviewer** | Liza M. Gonzaga | `reviewer.gonzaga@bisu.edu.ph` | 1 completed review (major revisions) and 1 re-review of version 2 waiting |
| **Reviewer** | Ramon T. Villanueva | `reviewer.villanueva@bisu.edu.ph` | 1 review in progress with a saved draft |
| **Faculty** | Ana Santos | `faculty@bisu.edu.ph` | 5 materials at different stages |
| **Faculty** | Rhea Mae B. Salvador | `faculty.salvador@bisu.edu.ph` | A module that was revised and resubmitted |
| **Faculty** | Joel P. Amora | `faculty.amora@bisu.edu.ph` | A textbook under review |

The accounts from `sample_reviewer_assignments.sql` exist only if you loaded that file in Step 3. All people and materials are fictitious demo data.

---

## C. Guided tour: try the whole workflow

Use a second browser (or a private window) to stay signed in as two roles at the same time.

### C.1 Faculty: submit a material
Sign in as **faculty@bisu.edu.ph**.
1. **Dashboard** shows your materials, their status and a progress tracker.
2. **New Submission**: fill in the title, course, material type, academic year and semester, then attach a DOCX or PDF. Any file in `C:\xampp\htdocs\imflow\storage\uploads\samples\` works. Click **Submit**.
3. **My Submissions** → open the material to see its status timeline, version history and files.
4. Open **Laboratory Manual in Data Structures** (status *Revision Required*) to see reviewer comments and the **Revise** button.

### C.2 IMDC Personnel: check and assign
Sign in as **staff@bisu.edu.ph**.
1. **Submissions** → open the material you just submitted.
2. Run the **completeness check**, then **assign a reviewer** with a due date.
3. **Review Management** lists every assignment with its status (Assigned, In Progress, Completed) and its due date.
4. **Reviewer Management** shows each reviewer's expertise and workload.

### C.3 Reviewer: evaluate
Sign in as **reviewer.gonzaga@bisu.edu.ph**.
1. **Pending Reviews** → **Computer Programming 1: Introduction to Python (v2)** → **Start review**.
2. Mark completeness, score each criterion from 1 to 5, add remarks and a recommendation, then submit.
3. **Completed Reviews** shows the earlier version 1 review (48.57%, major revisions) with per-criterion remarks.
4. *(Optional)* Click **Run a preliminary evaluation** at the top of the review form. The AI proposes feedback for each criterion, and you accept, edit or reject each suggestion. **The AI never fills in the scores.**

Sign in as **reviewer.villanueva@bisu.edu.ph** to see a review that is **in progress** with a saved draft.

### C.4 Faculty: revise and resubmit
Sign in as **faculty@bisu.edu.ph** again and open a material marked *Revision Required*.
1. Read the reviewer comments, then click **Revise** and upload the new version.
2. *(Optional)* Before resubmitting, run the **AI Revision Assistant** to see which comments your draft appears to address.
3. Each version is kept. **Compare versions** shows what changed.

### C.5 Administrator: decide and archive
Sign in as **admin@bisu.edu.ph**.
1. **Approvals** lists materials whose reviews are complete. Open one and record **Approve** or **Reject** with remarks. Only the administrator can do this.
2. **Archived Materials** holds approved materials. Staff or the admin archive them.
3. **Reports**: nine reports (by status, department, reviewer, turnaround and more) that can be exported.
4. **Audit Logs** record every important action, including every AI request.
5. **System Settings** lets you turn off Demo mode, change email settings and edit the evaluation criteria.

---

## D. Trying the AI features

All AI pages are under **IMFlow AI** in the sidebar. Every result is labelled, and each one says what produced it.

### D.1 ILO Alignment Check (TF-IDF vs Sentence-BERT)
Any role can use it. Go to **IMFlow AI → ILO Alignment Check**.
1. Choose **From a submission**, or choose **Upload a file** and pick a module. `Module_CC102_Python_Salvador.docx` from `BISU-Sample-IMs.zip` is a good test; any file in `storage\uploads\samples\` also works.
2. Leave both methods ticked and click **Evaluate alignment**. A four-step progress bar appears (reading → finding ILOs, content and assessments → computing similarity → saving).
3. The **Alignment Report** separates three kinds of information, each with its own coloured label:
   - **Extracted**: the ILOs, lesson content and assessments found in the document. Nothing is added.
   - **NLP model result**: TF-IDF and Sentence-BERT labels (*Aligned / Partially aligned / Not aligned*) and similarity scores, side by side, with a filter for where the two methods disagree.
   - **AI explanation**: an optional plain-language summary with recommendations. It is checked against the results, and any statement that refers to an ILO or activity not in the document is removed.
4. **Alignment across versions** shows whether a revision improved alignment.

**Administrators** use **IMFlow AI → ILO Alignment Lab** to import and approve an expert-labelled dataset, run the TF-IDF vs Sentence-BERT experiment (accuracy, F1, Cohen's kappa, confusion matrices) and save versioned thresholds. IMFlow never picks the "better" method automatically. The current thresholds are **provisional** until an expert-labelled dataset is approved. The included demo dataset is only for trying the screen, so it can't be approved.

### D.2 BISU template check
**IMFlow AI → AI Document Analyzer** compares a document with the active BISU template published by the IMDC (structure, formatting such as Arial 12, single spacing and A4, content and writing). Each requirement is marked *Passed, Missing, Needs Improvement* or *Unable to Verify*. Anything the system can't check is never marked as passed. Administrators manage the templates under **BISU Templates**.

### D.3 Other AI tools
- **AI Writing Assistant**: suggestions you accept or reject, then a downloadable edited copy. The original file is never changed.
- **AI Preliminary Evaluation** (reviewers): draft feedback for each criterion.
- **AI Revision Comparison**: what changed between versions. The reviewer verifies it.
- **Ask IMFlow AI** (the floating button): answers questions from IMDC-approved help articles only.
- **AI Workflow Insights** (staff and admin): bottlenecks and pending work.

Administrators can turn each tool on or off in **IMFlow AI → AI Configuration Settings**. If a tile shows *"Turned off"*, its switch is off there.

### D.4 Using a real AI provider (optional)
With `AI_PROVIDER=mock`, the AI text is produced by a rule-based demo engine. The NLP scores (TF-IDF and Sentence-BERT) are real either way, because they always run on your computer. To use Google Gemini:
1. Create an API key in Google AI Studio.
2. In `.env`, set `AI_PROVIDER=gemini` and `GEMINI_API_KEY=your-key`, then restart Apache.
3. Sign in as admin → **AI Configuration Settings**, and record the **institutional authorization** to send document text to an external provider. Each request also asks the user to confirm.

The API key stays on the server in `.env`. It is never sent to the browser. Other providers (Anthropic, OpenAI, any OpenAI-compatible server) are covered in [`docs/AI.md`](docs/AI.md).

---

## E. Troubleshooting

| What you see | What to do |
|---|---|
| *"could not find driver"* | Turn on `pdo_pgsql` and `pgsql` in php.ini (Step 2), copy `libpq.dll` into `C:\xampp\apache\bin\`, restart Apache |
| *"password authentication failed"* | `DB_PASSWORD` in `.env` doesn't match your PostgreSQL password |
| *"database "imflow" does not exist"* | Do Step 3 |
| Page has no styling (plain text) | The computer is offline. Bootstrap loads from the internet |
| Links go to the wrong address | Add `APP_BASE_URL=/imflow` to `.env` |
| Can't sign in with a demo account | Check that `imflow.sql` ran without errors. The password is `Imflow@2026` (capital I) |
| Sample reviewers are missing | Run `database\sample_reviewer_assignments.sql` (Step 3) |
| Upload fails or the file is "larger than the server allows" | Raise `upload_max_filesize` and `post_max_size` in php.ini |
| An AI tile says *"Turned off"* | Admin → AI Configuration Settings → turn the feature on |
| Sentence-BERT checkbox is greyed out | Do Step 6, or use TF-IDF only |
| *"No readable text"* on a PDF | It is a scanned PDF. Upload the DOCX or a text-based PDF |
| AI: *"has not been authorized by the institution"* | Admin records the authorization in AI Configuration Settings (only needed for real providers) |
| Anything else | Check `C:\xampp\htdocs\imflow\storage\logs\php-error.log` |

**Reset the demo** at any time by running `imflow.sql`, `sample_data.sql` and `sample_reviewer_assignments.sql` again (Step 3).

---

## F. Technical reference

**Stack:** PHP 8.1+ (PDO, pdo_pgsql, curl, zip), PostgreSQL 13+, Bootstrap 5.3, Bootstrap Icons, Chart.js 4, and Python 3 with ONNX Runtime for Sentence-BERT (optional). There is no Composer and no build step.

### F.1 Roles and permissions

| Capability | Faculty | Reviewer | IMDC Personnel | Admin |
|---|:-:|:-:|:-:|:-:|
| Submit, revise, track own materials | ✓ | | | |
| AI Document Analyzer, Writing Assistant, Chatbot, ILO Alignment Check | ✓ | ✓ | ✓ | ✓ |
| AI Revision Assistant (own draft before resubmitting) | ✓ | | | |
| Evaluate assigned materials | | ✓ | | |
| AI Preliminary Evaluation and feedback suggestions | | ✓ (assigned) | | ✓ |
| AI Revision Comparison (compare versions, verify) | | ✓ (assigned) | ✓ | ✓ |
| Verify faculty registrations | | | ✓ | ✓ |
| Completeness check, assign reviewers | | | ✓ | ✓ |
| **Final approval decision** | | | | ✓ |
| Archive approved materials | | | ✓ | ✓ |
| Reports, exports, AI Workflow Insights | | | ✓ | ✓ |
| Users, settings, criteria, AI configuration, ILO Alignment Lab, audit logs | | | | ✓ |

Permissions are checked on the server for every page, action and API call (`includes/auth.php` → `ROLE_PERMISSIONS`, `services/AIService.php` → `FEATURES`). Hiding a sidebar link is not what protects a page.

### F.2 Workflow states
```
Draft → Submitted → Under Initial Checking → Awaiting Reviewer Assignment → Under Review
      ↘ (incomplete) Revision Required ← (reviewer requests revisions / admin decision)
        Revision Required → Resubmitted → (re-check / re-assign / decide)
Under Review | Resubmitted → Approved → Archived
                           ↘ Rejected
```
Every status change is stored in `submission_status_history`. No AI feature changes a status, a score or a decision.

### F.3 Configuration (`.env`)
`config/config.php` and `config/ai.php` read these values with `getenv()`. Real environment variables (Apache `SetEnv`, Windows system variables) override `.env`.

| Setting | Purpose |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | PostgreSQL connection |
| `APP_ENV` | `development` or `production` |
| `APP_BASE_URL` | Only if links point to the wrong path |
| `AI_PROVIDER` | `mock` (offline), `gemini`, `anthropic`, `openai`, `openai_compatible` |
| `GEMINI_API_KEY` / `ANTHROPIC_API_KEY` / `OPENAI_API_KEY` | Provider key, kept on the server only |
| `NLP_PYTHON`, `SBERT_MODEL_DIR`, `NLP_TIMEOUT` | Sentence-BERT (optional) |
| `PDFTOTEXT_PATH` | Optional Poppler `pdftotext` for unusual PDFs |

Never share or commit `.env`. The bundled `.htaccess` blocks web access to it.

### F.4 Upgrading an existing database (keeps data)
Already have an older IMFlow database with real data? Don't run `imflow.sql`. Run only the migrations you haven't applied yet. Both are safe to run more than once:
```bat
psql -U postgres -d imflow -f database\migrations\002_bisu_templates.sql
psql -U postgres -d imflow -f database\migrations\003_alignment.sql
```

### F.5 Security
- Passwords are hashed with `password_hash()`. Every query is a prepared PDO statement, and every POST (including the JSON APIs) needs a CSRF token.
- Database and AI credentials live in environment variables or `.env`, never in the source code or the browser. All AI calls are made by the PHP server.
- Session cookies are HttpOnly and SameSite, with ID regeneration and idle timeouts. A Content-Security-Policy blocks inline scripts.
- Each upload's extension, size, real MIME type and structure are checked. Files are stored under random names in `storage/uploads/` and served only after a permission check.
- AI safeguards: per-feature switches, role checks, hourly and daily limits per user, input size caps, and redaction of emails, phone numbers and ID numbers. Content goes to an external provider only after institutional authorization plus confirmation on each request. Every AI request is logged.
- `.htaccess` blocks `/config`, `/includes`, `/services`, `/controllers`, `/database`, `/docs`, `/storage`, `/nlp` and `.env`.

### F.6 Folder structure
```
imflow/
├── index.php, login.php, register.php, forgot-password.php, reset-password.php, logout.php
├── .env.example            copy to .env (DB and AI settings)
├── app/                    signed-in pages (dashboard, submissions, review, revise, approvals, archive…)
│   ├── ai/                 IMFlow AI pages (analyze, writing, evaluate, revision, chat, insights,
│   │                       alignment, alignment-report)
│   └── admin/              users, reviewers, assignments, templates, reports, settings,
│                           ai-settings, alignment-lab, audit-logs
├── api/                    notifications.php, ai.php (JSON endpoints)
├── config/                 config.php (app + DB), ai.php (AI provider, NLP)
├── controllers/            AIController.php
├── services/               AIService (provider gateway + guardrails), document analysis, revision,
│                           chatbot, insights, template comparison, TextExtractor (PDF/DOCX),
│                           AlignmentExtractor, TfidfSimilarity, SbertSimilarity, AlignmentService,
│                           AlignmentDatasetService, AlignmentExplanationService
├── nlp/                    sbert_embed.py, download_model.py, requirements.txt, models/
├── includes/               bootstrap, env loader, db, auth, workflow engine, uploads, layout
├── assets/                 css, js, img
├── database/               imflow.sql (schema + demo accounts), sample_data.sql,
│                           sample_reviewer_assignments.sql, alignment_demo_dataset.csv, migrations/
├── docs/                   DATABASE.md, AI.md
├── tests/                  automated end-to-end tests (see tests/README.md)
└── storage/                uploads/ (incl. samples/) and logs/ – writable, not web-accessible
```

### F.7 Email
XAMPP usually has no mail server, so outgoing messages are written to `storage/logs/mail.log`. In Demo mode, password-reset links are also shown on screen. To send real email, configure SMTP in `php.ini`/`sendmail.ini` and turn on *Send e-mail via PHP mail()* in System Settings.

### F.8 Before using real data
1. Change or deactivate the demo accounts, and turn **Demo mode** off in System Settings.
2. Set `APP_ENV=production` and use HTTPS. Cookies become `Secure` automatically.
3. Keep credentials in the server environment, or in a `.env` that only the web server can read.
4. Make `storage/` writable and keep it non-public.
5. Back up the database and `storage/uploads/` regularly (see [`docs/DATABASE.md`](docs/DATABASE.md)).
