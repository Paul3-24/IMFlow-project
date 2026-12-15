# IMFlow AI Assistant – configuration and privacy guide

The IMFlow AI Assistant helps faculty, reviewers and IMDC administrators work faster. It never replaces them: every AI result is labelled **AI suggestion**, nothing is applied until a person accepts it, and no AI feature can approve, reject, officially score or change the status of a material.

---

## 1. How it is built

```
browser ── assets/js/ai.js ──► api/ai.php ──► controllers/AIController.php
                                                  │
              ┌───────────────────────────────────┼──────────────────────────────┐
   DocumentAnalysisService      RevisionAnalysisService      ChatbotService      InsightsService
   (analysis, writing,          (version / draft comparison, (approved knowledge  (facts computed
    preliminary evaluation)      reviewer verification)       base + own records)  in SQL first)
              └───────────────────────────────────┼──────────────────────────────┘
                                         services/AIService.php
              feature switches · role checks · rate limits · authorization · redaction ·
              size caps · provider adapters · retries/timeouts · JSON validation · logging
                                                  │
                     Anthropic · OpenAI · any OpenAI-compatible server · offline demo (MockAI)
```

* The browser only ever talks to IMFlow (`api/ai.php`, CSRF-protected, login required). API keys stay on the server and are never sent to the page.
* Text is extracted from PDF and DOCX on the server by `services/TextExtractor.php` (built-in PDF reader, or Poppler `pdftotext` when `PDFTOTEXT_PATH` is set).
* Every request is recorded: `ai_analysis_results`, `ai_suggestions`, `ai_revision_comparisons` and `ai_chat_history` (see `docs/DATABASE.md`). Failed requests are recorded with their error.

## 2. Choose a provider

Set these in `.env` (or the server environment). Restart is not needed; the next request uses them.

| `AI_PROVIDER` | Use it for | Required settings |
|---|---|---|
| `mock` *(default)* | Demonstrations and testing. A rule-based engine inside IMFlow; no data leaves the server and no key is needed. Results are simpler than a real model's. | none |
| `anthropic` | Claude models through the Anthropic API | `ANTHROPIC_API_KEY`; optional `AI_MODEL` (default `claude-opus-5-5`), `ANTHROPIC_EFFORT` (`low`/`medium`/`high`) |
| `openai` | OpenAI models | `OPENAI_API_KEY`, `AI_MODEL` |
| `openai_compatible` | Any server that speaks the OpenAI Chat Completions format: a **self-hosted** Ollama or LM Studio server on campus, or a hosted gateway | `AI_COMPAT_BASE_URL` (for example `http://127.0.0.1:11434/v1` for Ollama), `AI_MODEL`, and `AI_COMPAT_API_KEY` if the server needs one |

Example (Claude):
```ini
AI_PROVIDER=anthropic
ANTHROPIC_API_KEY=sk-ant-...
AI_MODEL=claude-opus-5-5
AI_TIMEOUT=90
```
Example (self-hosted Ollama on the same server, content never leaves the campus):
```ini
AI_PROVIDER=openai_compatible
AI_COMPAT_BASE_URL=http://127.0.0.1:11434/v1
AI_MODEL=llama3.1
```

Other settings: `AI_TIMEOUT` (seconds per request, default 90), `AI_MAX_OUTPUT_TOKENS` (default 8000), `AI_CA_BUNDLE` (path to a CA file if PHP's HTTPS certificates are not configured). Check the result in **System Settings → IMFlow AI**: the *Provider* card shows the active provider, model, whether it is external, and any configuration problem (for example a missing key). The key itself is never displayed.

## 3. Privacy and institutional authorization

Instructional materials can be confidential. IMFlow therefore treats any provider outside the server (Anthropic, OpenAI, or a compatible URL that is not `localhost`/`127.0.0.1`) as **external** and applies these safeguards:

1. **Institutional authorization switch** – *System Settings → IMFlow AI → "Institution has authorized sending material content to the external AI provider"*. It is **off** by default. While it is off, document analysis, writing, evaluation and revision features refuse to send content to an external provider. The chatbot still works (it sends the question, approved knowledge-base text and the person's own submission statuses), and insights still work with statistics only: reviewers' revision comments are left out of the insights request until authorization is given. Turn it on only after the university has approved the provider and its data-processing terms. Who turned it on and when is recorded in the audit log.
2. **Per-request confirmation** – with an external provider, each person must tick a confirmation box before content is sent.
3. **Redaction** – e-mail addresses, phone numbers and long ID numbers are replaced with placeholders before sending (*Redact personal details*, on by default). The number of redactions is stored with each request.
4. **Size cap** – at most `ai_max_input_chars` characters (default 60,000) are sent per request; longer documents are trimmed and the result says so.
5. **No training use** – IMFlow does not send content for model training. Choose a provider account whose terms exclude API data from training (the API terms of the major providers do by default, but confirm this for your account and region), and do not enable any provider option that would share data for training without written authorization.
6. **Self-hosting option** – for the strictest setting, use `openai_compatible` with a model hosted on a campus server. Content then never leaves the network and the authorization switch is not needed.

Access control: people can only analyze files they are allowed to see (their own submissions, or submissions they are assigned to review; staff and admins any). AI results and edited copies are private to the person who requested them; administrators can read them for oversight. A faculty member's draft check is private to them.

## 4. The features

| Feature | Who | What it does | What it never does |
|---|---|---|---|
| **AI Document Analyzer** | everyone | Summary, key topics, sections found and missing, unclear explanations (with quotes and locations), organization, inconsistencies and prioritized recommendations, from a submission file, an uploaded PDF/DOCX or pasted text | Change the file or the submission |
| **AI Writing Assistant** | everyone | Grammar, spelling, wording, sentence structure, readability, ambiguity and instructional-clarity suggestions, each showing the original and replacement text. Accept, edit or reject each one, then download an **edited copy** (DOCX) containing only the accepted changes | Edit the original file (its checksum is unchanged) |
| **AI Preliminary Evaluation** | assigned reviewer, admin | Reads the material against the active evaluation criteria (*System Settings → Evaluation criteria*, with "AI guidance" per criterion) and suggests strengths, weaknesses, an advisory score and draft feedback per criterion, plus an overall comment and recommended revisions. The reviewer accepts, edits or rejects each item and can copy accepted text into their review draft | Enter scores, submit the review, recommend approval, or change status. Unknown criteria in the AI output are discarded and advisory scores are clamped to each criterion's maximum |
| **AI Revision Assistant / Comparison** | faculty (own draft, before resubmitting); assigned reviewer, staff, admin (between versions) | Summarizes the changes, checks each reviewer comment (C1, C2, …) as addressed / partly addressed / not addressed with evidence, lists unresolved concerns and a revision summary | Mark comments resolved. Comparisons between versions stay **Not yet verified** until a reviewer, staff member or admin verifies or disputes them (disputes need a note). Comment IDs the AI invents are discarded |
| **IMFlow AI Chatbot** | everyone (floating button and full page) | Answers questions about submitting, requirements, statuses, feedback and preparation using only **approved** knowledge-base articles for the person's role, plus the person's own submission statuses. Shows its sources | Reveal reviewer identities or other people's data, use admin-only articles for other roles, or invent policies. With no matching approved source it says so and refers the person to IMDC personnel without calling the AI |
| **AI Workflow Insights / Submission Analytics / Common Document Issues** | admin, staff | Counts, ages, bottlenecks, revision reasons, low-scoring criteria and monthly activity are computed **in SQL** from the database first; the AI only writes a briefing about those facts. Every number in the briefing is checked against the facts, and any number not found is flagged on the page as unreliable | Invent or change statistics |

## 5. Administrator controls (System Settings → IMFlow AI)

* **Configuration** – master switch, a switch per feature, the authorization switch, redaction, hourly and daily request limits per user (default 20 / 60), maximum characters per request, and chat history length. Turning a feature off hides it and the server refuses it.
* **Knowledge base** – the chatbot's only sources. Add the IMDC's official guidelines, requirements and FAQs here, choose the audience (everyone, faculty, reviewers, staff and admins, admins only) and approve them. Unapproved articles are never used. The starter articles describe how IMFlow works; they are not official IMDC policy until you replace or approve your own.
* **Usage** – recent AI requests with user, feature, provider, model, status, duration and tokens, for monitoring cost and misuse.
* **Evaluation criteria** (*System Settings → Evaluation criteria*) – name, description, AI guidance, max score, weight, active, and whether the AI evaluation uses it.

To switch all AI off immediately: turn off the master switch, or run `UPDATE system_settings SET value='0' WHERE key='ai_enabled';`.

## 6. Errors and limits

* Requests over a person's hourly or daily limit get a clear "limit reached" message (HTTP 429).
* Timeouts, provider outages, bad keys, unknown models and unreadable answers are shown as plain messages; the technical detail goes to `storage/logs/php-error.log`, never to the browser. Temporary provider errors are retried once automatically.
* Scanned (image-only) PDFs have no text to read; ask for the DOCX or a text-based PDF.
* AI can be wrong. Reviewers must check every suggestion against the material, and administrators should treat the insights briefing as a summary of the statistics shown beside it.
