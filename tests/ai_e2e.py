"""End-to-end tests of the IMFlow AI Assistant (run after the database is loaded).
Usage: python3 ai_e2e.py [base_url]   (default http://127.0.0.1:8080, AI_PROVIDER=mock)
"""
import io, os, re, sys, json, subprocess, zipfile, hashlib
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
import requests, docx
from bs4 import BeautifulSoup

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080"
PW = "Imflow@2026"
FAIL = []
BAD = re.compile(r"(Warning|Notice|Deprecated|Fatal error|Uncaught|Parse error)\b.*?(on line|in /)", re.S)


def check(cond, msg):
    print(("  ok  " if cond else "  FAIL") + " " + msg)
    if not cond:
        FAIL.append(msg)


def psql(sql):
    return subprocess.run(["psql", "-h", "127.0.0.1", "-U", "postgres", "-d", "imflow", "-tAc", sql], capture_output=True, text=True).stdout.strip()


def make_docx(paras):
    d = docx.Document()
    for p in paras:
        if p.startswith("# "):
            d.add_heading(p[2:], 1)
        else:
            d.add_paragraph(p)
    b = io.BytesIO(); d.save(b); return b.getvalue()


V1 = ["# Module 1: Introduction to Databases",
      "Learning objectives: At the end of this lesson, students will be able to define a database and explain the role of a DBMS.",
      "# Lesson 1.1 What is a Database",
      "A database is an organised collection of data. It allow users to store and retreive information efficiently. Contact me at ana.santos@bisu.edu.ph or 0917 123 4567.",
      "Activity: list three databases you use every day and describe the things they store, etc.",
      "Assessment: answer the questions below."]
V2 = V1 + ["# References", "Elmasri, R., & Navathe, S. (2016). Fundamentals of Database Systems. Pearson."]


class C:
    def __init__(self, who):
        self.s = requests.Session(); self.who = who; self.token = None

    def get(self, path, **kw):
        r = self.s.get(BASE + path, **kw)
        if "text/html" in r.headers.get("content-type", ""):
            m = BAD.search(r.text)
            check(not m, f"[{self.who}] no PHP errors on GET {path}" + (f" -> {m.group(0)[:300]}" if m else ""))
            t = re.search(r'data-csrf="([0-9a-f]+)"', r.text)
            if t: self.token = t.group(1)
        return r

    def form(self, path, data, from_path=None):
        page = self.s.get(BASE + (from_path or path))
        data = dict(data); data["_csrf"] = BeautifulSoup(page.text, "html.parser").find("input", {"name": "_csrf"})["value"]
        r = self.s.post(BASE + path, data=data)
        m = BAD.search(r.text)
        check(not m, f"[{self.who}] no PHP errors on POST {path}" + (f" -> {m.group(0)[:300]}" if m else ""))
        return r

    def api(self, action, data=None, files=None, json_body=None):
        if not self.token: self.get("/app/dashboard.php")
        h = {"X-CSRF-Token": self.token, "Accept": "application/json"}
        if json_body is not None:
            r = self.s.post(f"{BASE}/api/ai.php?action={action}", json=json_body, headers=h)
        else:
            r = self.s.post(f"{BASE}/api/ai.php?action={action}", data=data or {}, files=files, headers=h)
        try:
            return r.status_code, r.json()
        except Exception:
            return r.status_code, {"ok": False, "error": "NOT JSON: " + r.text[:300]}

    def login(self, ident):
        r = self.form("/login.php", {"identifier": ident, "password": PW})
        check("/app/dashboard.php" in r.url, f"{ident} logs in")


def setting(k, v):
    psql(f"UPDATE system_settings SET value='{v}' WHERE key='{k}'")


# reset AI settings to defaults
for k, v in [("ai_enabled", "1"), ("ai_feature_analysis", "1"), ("ai_feature_writing", "1"), ("ai_feature_evaluation", "1"), ("ai_feature_revision", "1"),
             ("ai_feature_chatbot", "1"), ("ai_feature_insights", "1"), ("ai_hourly_limit", "200"), ("ai_daily_limit", "600")]:
    setting(k, v)

fac, rev, adm, stf = C("faculty"), C("reviewer"), C("admin"), C("staff")
for c, u in [(fac, "faculty"), (rev, "reviewer"), (adm, "admin"), (stf, "staff")]:
    c.login(u)

print("== dashboards show the IMFlow AI section")
for c, words in [(fac, ["AI Document Analyzer", "AI Writing Assistant", "AI Revision Assistant", "IMFlow AI Chatbot"]),
                 (rev, ["AI Preliminary Evaluation", "AI Feedback Suggestions", "AI Document Summary", "AI Revision Comparison"]),
                 (adm, ["AI Workflow Insights", "AI Submission Analytics", "Common Document Issues", "AI Configuration Settings"])]:
    html = c.get("/app/dashboard.php").text
    check(all(w in html for w in words), f"{c.who} dashboard lists its 4 AI tools")
    check("data-chat-open" in html, f"{c.who} sees the chatbot button")
    check("ANTHROPIC" not in html and "api_key" not in html.lower(), f"{c.who} page exposes no AI credentials")
js = requests.get(BASE + "/assets/js/ai.js").text
check("api.anthropic.com" not in js and "openai.com" not in js and "x-api-key" not in js, "ai.js contains no provider endpoints or keys")
print("  info .env over php -S:", requests.get(BASE + "/.env").status_code, "(Apache blocks it via .htaccess)")

print("== faculty creates and submits a material")
dept = psql("select id from departments where code='CCIS'"); mtype = psql("select id from material_types where name='Module'")
r = fac.form("/app/submission-new.php", {"title": "AI Test Module on Databases", "description": "A module introducing databases for first year students.",
             "material_type_id": mtype, "course_code": "IT 101", "course_title": "Introduction to Computing", "department_id": dept,
             "academic_year": psql("select to_char(now(),'YYYY')") + "-" + str(int(psql("select to_char(now(),'YYYY')")) + 1),
             "semester": "1st Semester", "action": "submit"}, from_path="/app/submission-new.php") if False else None
page = fac.s.get(BASE + "/app/submission-new.php")
csrf = BeautifulSoup(page.text, "html.parser").find("input", {"name": "_csrf"})["value"]
ay = BeautifulSoup(page.text, "html.parser").find("select", {"name": "academic_year"}).find("option").get_text()
r = fac.s.post(BASE + "/app/submission-new.php", data={"_csrf": csrf, "title": "AI Test Module on Databases", "description": "A module introducing databases for first year students.",
               "material_type_id": mtype, "course_code": "IT 101", "course_title": "Introduction to Computing", "department_id": dept,
               "academic_year": ay, "semester": "1st Semester", "action": "submit"},
               files={"main_file": ("module.docx", make_docx(V1), "application/vnd.openxmlformats-officedocument.wordprocessingml.document")})
sid = psql("select s.id from submissions s join instructional_materials m on m.id=s.material_id where m.title='AI Test Module on Databases' order by s.id desc limit 1")
check(sid != "", "submission created")
check(psql(f"select status from submissions where id={sid}") == "submitted", "submission submitted")
fid1 = psql(f"select f.id from submission_files f join revisions v on v.id=f.revision_id where v.submission_id={sid} and f.file_role='main'")
sha_before = psql(f"select sha256 from submission_files where id={fid1}")
stored = psql(f"select stored_name from submission_files where id={fid1}")
disk_sha_before = hashlib.sha256(open(os.path.join(ROOT, "storage", "uploads", stored), "rb").read()).hexdigest()

print("== A. document analysis (faculty, from submission file)")
code, d = fac.api("analyze", {"source": "file", "file_id": fid1, "confirm": "1"})
check(code == 200 and d.get("ok"), f"analysis runs ({code} {d.get('error','')})")
res_url = d.get("redirect", "")
html = fac.get(res_url.replace(BASE, "")).text if res_url else ""
check("AI suggestion" in html and "Summary" in html, "analysis result page shows labelled summary")
check("Missing or incomplete" in html, "result lists missing sections")
aid = psql("select id from ai_analysis_results where analysis_type='document_analysis' order by id desc limit 1")
check(psql(f"select status from ai_analysis_results where id={aid}") == "completed", "analysis recorded as completed")
check(int(psql(f"select count(*) from ai_suggestions where analysis_id={aid}")) > 0, "analysis findings stored as suggestions")
check(psql(f"select (request_meta->'redactions'->>'email')::int from ai_analysis_results where id={aid}") == "1", "e-mail address redacted before sending")
check(psql(f"select (request_meta->'redactions'->>'phone')::int from ai_analysis_results where id={aid}") == "1", "phone number redacted before sending")
# other users cannot see it
check(rev.s.get(BASE + res_url.replace(BASE, "")).status_code == 404, "reviewer cannot open the faculty's AI result")
check(adm.s.get(BASE + res_url.replace(BASE, "")).status_code == 200, "administrator can open it (read-only)")
# reviewer not assigned yet: cannot analyze this file
code, d = rev.api("analyze", {"source": "file", "file_id": fid1, "confirm": "1"})
check(code == 403, f"unassigned reviewer cannot analyze the file ({code})")

print("== A2. validation of uploads")
code, d = fac.api("analyze", {"source": "upload", "confirm": "1"}, files={"document": ("x.txt", b"hello world " * 20, "text/plain")})
check(code == 422 and not d["ok"], f"non PDF/DOCX upload rejected ({d.get('error')})")
code, d = fac.api("analyze", {"source": "upload", "confirm": "1"}, files={"document": ("fake.pdf", b"not a pdf at all" * 20, "application/pdf")})
check(code == 422, f"fake PDF rejected ({d.get('error')})")
from reportlab.pdfgen import canvas
b = io.BytesIO(); cv = canvas.Canvas(b); t = cv.beginText(50, 800)
for line in ["Chapter 2 Data Models", "Objectives: explain the relational model.", "The relational model organises data into tables with rows and columns.", "Assessment: answer the questions.", "References: Codd (1970)."]:
    t.textLine(line)
cv.drawText(t); cv.showPage(); cv.save()
code, d = fac.api("analyze", {"source": "upload", "confirm": "1"}, files={"document": ("chapter2.pdf", b.getvalue(), "application/pdf")})
check(code == 200 and d.get("ok"), f"PDF upload analyzed ({d.get('error','')})")
b2 = io.BytesIO(); cv = canvas.Canvas(b2); cv.rect(10, 10, 100, 100); cv.showPage(); cv.save()
code, d = fac.api("analyze", {"source": "upload", "confirm": "1"}, files={"document": ("scan.pdf", b2.getvalue(), "application/pdf")})
check(code == 422 and "No readable text" in d.get("error", ""), f"image-only PDF reported clearly ({d.get('error')})")
code, d = fac.api("analyze", {"source": "text", "text": "short", "confirm": "1"})
check(code == 422, "too-short pasted text rejected")

print("== B. writing assistant + edited copy (original unchanged)")
code, d = fac.api("writing", {"source": "file", "file_id": fid1, "confirm": "1", "focus": "spelling"})
check(code == 200 and d.get("ok"), f"writing assistant runs ({d.get('error','')})")
wid = psql("select id from ai_analysis_results where analysis_type='writing_assistant' order by id desc limit 1")
wurl = d["redirect"].replace(BASE, "")
html = fac.get(wurl).text
check("retreive" in html and "retrieve" in html, "writing suggestion shows original and replacement")
sp = psql(f"select id from ai_suggestions where analysis_id={wid} and original_text='retreive'")
agr = psql(f"select id from ai_suggestions where analysis_id={wid} and original_text like 'It allow%' limit 1")
check(sp != "", "spelling suggestion stored")
code, d = fac.api("suggestion", json_body={"id": int(sp), "decision": "accept"})
check(d.get("ok") and d["suggestion"]["status"] == "accepted", "faculty accepts a suggestion")
if agr:
    code, d = fac.api("suggestion", json_body={"id": int(agr), "decision": "modify", "text": "It lets users"})
    check(d.get("ok") and d["suggestion"]["status"] == "modified", "faculty edits a suggestion")
code, d = rev.api("suggestion", json_body={"id": int(sp), "decision": "reject"})
check(code == 404, "another user cannot decide someone else's suggestion")
code, d = fac.api("suggestion", json_body={"id": int(sp), "decision": "modify", "text": ""})
check(code == 422, "empty edit rejected")
r = fac.s.get(BASE + wurl.replace("result.php", "edited-copy.php"))
check(r.status_code == 200 and r.content[:2] == b"PK", "edited copy downloads as DOCX")
txt = "\n".join(p.text for p in docx.Document(io.BytesIO(r.content)).paragraphs)
check("retrieve" in txt and "retreive" not in txt, "accepted spelling fix applied in the copy")
if agr:
    check("It lets users" in txt, "edited wording applied in the copy")
check(psql(f"select sha256 from submission_files where id={fid1}") == sha_before, "original file record unchanged")
check(hashlib.sha256(open(os.path.join(ROOT, "storage", "uploads", stored), "rb").read()).hexdigest() == disk_sha_before, "original file on disk unchanged")
check(rev.s.get(BASE + wurl.replace("result.php", "edited-copy.php")).status_code == 404, "others cannot download the edited copy")
code, d = fac.api("writing", {"source": "text", "text": "Teh students will recieve there modules untill friday. It allow them to study.", "confirm": "1"})
check(d.get("ok"), "writing assistant works on pasted text")

print("== IMDC check + assign reviewer")
r = stf.form(f"/app/submission.php?id={sid}", {"action": "start_check"})
r = stf.form(f"/app/submission.php?id={sid}", {"action": "finish_check", "result": "complete", "notes": "Complete"})
revr = psql("select id from reviewers limit 1")
r = stf.form(f"/app/submission.php?id={sid}", {"action": "assign", "reviewer_id": revr, "due_date": "", "notes": "please"})
st = psql(f"select status from submissions where id={sid}")
check(st == "under_review", f"submission under review ({st})")
asg = psql(f"select id from reviewer_assignments where submission_id={sid} order by id desc limit 1")

print("== C. preliminary evaluation (reviewer)")
html = rev.get(f"/app/review.php?assignment={asg}").text
check("Run a preliminary evaluation" in html, "review form links to the AI evaluation")
code, d = fac.api("evaluate", {"assignment_id": asg, "confirm": "1"})
check(code == 403, "faculty cannot run a preliminary evaluation")
crit = psql("select string_agg(id::text, ',') from evaluation_criteria where is_active and use_for_ai").split(",")
code, d = rev.api("evaluate", {"assignment_id": asg, "confirm": "1", "criteria[]": crit})
check(code == 200 and d.get("ok"), f"evaluation runs ({d.get('error','')})")
eid = psql("select id from ai_analysis_results where analysis_type='preliminary_evaluation' order by id desc limit 1")
eurl = d["redirect"].replace(BASE, "")
html = rev.get(eurl).text
check("Preliminary only" in html and "AI suggests" in html, "evaluation result is labelled and shows advisory scores")
check(psql(f"select count(*) from reviews where assignment_id={asg}") == "0", "AI did not create a review")
check(psql(f"select status from submissions where id={sid}") == "under_review", "AI did not change the submission status")
code, d = rev.api("apply_review", json_body={"analysis_id": int(eid)})
check(code == 422, "nothing copied before any suggestion is accepted")
s_crit = psql(f"select id from ai_suggestions where analysis_id={eid} and category='criterion_feedback' order by sort_order limit 1")
s_crit2 = psql(f"select id from ai_suggestions where analysis_id={eid} and category='criterion_feedback' order by sort_order offset 1 limit 1")
s_over = psql(f"select id from ai_suggestions where analysis_id={eid} and category='general_feedback'")
rev.api("suggestion", json_body={"id": int(s_crit), "decision": "accept"})
rev.api("suggestion", json_body={"id": int(s_crit2), "decision": "reject"})
rev.api("suggestion", json_body={"id": int(s_over), "decision": "modify", "text": "My own overall comment, edited from the AI draft."})
code, d = rev.api("apply_review", json_body={"analysis_id": int(eid)})
check(code == 200 and d.get("ok") and d.get("filled") == 2, f"accepted suggestions copied into review draft ({d})")
check(psql(f"select summary from reviews where assignment_id={asg}") == "My own overall comment, edited from the AI draft.", "edited overall comment in review draft")
check(psql(f"select count(*) from review_scores rs join reviews r on r.id=rs.review_id where r.assignment_id={asg}") == "0", "no scores were copied from AI")
check(psql(f"select status from reviews where assignment_id={asg}") == "draft", "review stays a draft until the reviewer submits")
rejected_text = psql(f"select suggested_text from ai_suggestions where id={s_crit2}")
check(rejected_text not in psql(f"select coalesce(string_agg(remarks,' '),'') from review_scores rs join reviews r on r.id=rs.review_id where r.assignment_id={asg}"), "rejected suggestion not copied")
html = rev.get(f"/app/review.php?assignment={asg}").text
check("AI suggests" in html, "review form shows AI score hints")
# reviewer submits review requesting revisions
data = {"action": "submit", "completeness_ok": "1", "recommendation": "major_revisions", "summary": "Needs references and grammar fixes.",
        "recommendations": "Add a reference list with proper citations.\nFix grammar: 'It allow users'."}
for c in psql("select string_agg(id::text, ',') from evaluation_criteria where is_active").split(","):
    data[f"scores[{c}][score]"] = "3"
r = rev.form(f"/app/review.php?assignment={asg}", data)
check(psql(f"select status from submissions where id={sid}") == "revision_required", "returned for revision after human review")

print("== D. revision assistant")
code, d = fac.api("revision", {"submission_id": sid, "source": "upload", "from": "1", "confirm": "1", "notes": "Added references"},
                  files={"document": ("draft.docx", make_docx(V2), "application/vnd.openxmlformats-officedocument.wordprocessingml.document")})
check(code == 200 and d.get("ok"), f"faculty draft check runs ({d.get('error','')})")
did = psql("select id from ai_revision_comparisons order by id desc limit 1")
check(psql(f"select to_revision_id is null from ai_revision_comparisons where id={did}") == "t", "draft check stored without a revision")
check(rev.s.get(f"{BASE}/app/ai/revision.php?id={did}").status_code == 404, "draft check is private to the author")
checks = json.loads(psql(f"select result->'comment_checks' from ai_revision_comparisons where id={did}"))
check(len(checks) >= 2 and all(c["comment_id"].startswith("C") for c in checks), f"every reviewer comment assessed ({len(checks)})")
# resubmit v2
page = fac.s.get(f"{BASE}/app/revise.php?id={sid}")
check("Check your draft first" in page.text, "revise page links to the AI Revision Assistant")
csrf = BeautifulSoup(page.text, "html.parser").find("input", {"name": "_csrf"})["value"]
r = fac.s.post(f"{BASE}/app/revise.php?id={sid}", data={"_csrf": csrf, "change_notes": "Added a reference list and fixed grammar."},
               files={"main_file": ("module-v2.docx", make_docx(V2), "application/vnd.openxmlformats-officedocument.wordprocessingml.document")})
check(psql(f"select current_version from submissions where id={sid}") == "2", "v2 resubmitted")
code, d = rev.api("revision", {"submission_id": sid, "from": "1", "to": "2", "confirm": "1"})
check(code == 200 and d.get("ok"), f"reviewer runs revision comparison ({d.get('error','')})")
cid = psql("select id from ai_revision_comparisons order by id desc limit 1")
html = rev.get(f"/app/ai/revision.php?id={cid}").text
check("Not yet verified" in html and "Reviewer verification" in html, "comparison awaits reviewer verification")
code, d = fac.api("verify", {"id": cid, "status": "verified"})
check(code == 403, "faculty cannot verify revision assessments")
code, d = rev.api("verify", {"id": cid, "status": "disputed", "notes": ""})
check(code == 422, "dispute needs notes")
code, d = rev.api("verify", {"id": cid, "status": "verified", "notes": "Checked."})
check(d.get("ok") and psql(f"select verification_status from ai_revision_comparisons where id={cid}") == "verified", "reviewer verifies")
check(psql(f"select status from submissions where id={sid}") in ("resubmitted", "under_review"), "AI comparison did not change status")

print("== E. chatbot (role-aware, grounded)")
code, d = fac.api("chat", json_body={"message": "How do I submit an instructional material?"})
check(d.get("ok") and d["sources"] and not d["fallback"], f"faculty question answered with sources ({d.get('sources')})")
conv = d.get("conversation")
code, d = fac.api("chat", json_body={"message": "What is the status of my submissions?", "conversation": conv})
check(d.get("ok") and "AI Test Module on Databases" in d["answer"], "faculty sees own submission status")
check("Reviewer" not in d["answer"] or "Jose" not in d["answer"], "reviewer identity not revealed")
code, d = fac.api("chat", json_body={"message": "How are final approval decisions recorded and archived?"})
titles = [s["title"] for s in d.get("sources", [])]
check("Recording final decisions and archiving" not in titles, f"admin-only article never used for faculty ({titles})")
code, d = adm.api("chat", json_body={"message": "How are final approval decisions recorded and archived?"})
check("Recording final decisions and archiving" in [s["title"] for s in d.get("sources", [])], "administrator gets the admin article")
code, d = fac.api("chat", json_body={"message": "What is the tuition fee for nursing students in 2027?"})
check(d.get("ok") and d["fallback"] and "IMDC" in d["answer"], "unknown policy question referred to IMDC")
code, d = fac.api("chat", json_body={"message": "x" * 1500})
check(code == 422, "over-long question rejected")
check(int(psql("select count(*) from ai_chat_history")) >= 8, "chat history recorded")
html = fac.get("/app/ai/chat.php").text
check("tuition" in html, "chat page shows the conversation history")

print("== F. insights (admin/staff only, numbers from DB)")
code, d = fac.api("insights", {"days": "90"})
check(code == 403, "faculty cannot generate insights")
code, d = adm.api("insights", {"days": "90"})
check(code == 200 and d.get("ok"), f"admin generates insights ({d.get('error','')})")
iid = psql("select id from ai_analysis_results where analysis_type='workflow_insights' order by id desc limit 1")
nc = json.loads(psql(f"select result->'number_check' from ai_analysis_results where id={iid}"))
check(nc["unmatched"] == [], f"mock briefing numbers all match the database ({nc})")
html = adm.get("/app/ai/insights.php").text
check("Lowest-scoring criteria" in html and "AI Submission Analytics" in html and "match the database" in html, "insights page renders stats and number check")
check(stf.s.get(BASE + "/app/ai/insights.php").status_code == 200, "staff can open insights")
check(fac.s.get(BASE + "/app/ai/insights.php").status_code == 403, "faculty cannot open insights")

print("== pages render for each role")
for c, pages in [(fac, ["/app/ai/index.php", "/app/ai/analyze.php", "/app/ai/writing.php", "/app/ai/revision.php", f"/app/ai/revision.php?submission={sid}", "/app/ai/chat.php", f"/app/submission.php?id={sid}"]),
                 (rev, ["/app/ai/index.php", "/app/ai/evaluate.php", f"/app/ai/evaluate.php?assignment={asg}", "/app/ai/analyze.php", "/app/ai/revision.php", f"/app/ai/revision.php?id={cid}", "/app/ai/chat.php", f"/app/submission.php?id={sid}"]),
                 (adm, ["/app/ai/index.php", "/app/admin/ai-settings.php", "/app/admin/ai-settings.php?tab=knowledge", "/app/admin/ai-settings.php?tab=usage", "/app/admin/settings.php?tab=criteria", "/app/ai/evaluate.php", "/app/ai/analyze.php", f"/app/ai/revision.php?id={cid}", "/app/dashboard.php"]),
                 (stf, ["/app/ai/index.php", "/app/ai/analyze.php", "/app/dashboard.php"])]:
    for p in pages:
        r = c.get(p)
        check(r.status_code == 200, f"{c.who} GET {p} -> {r.status_code}")
check(fac.s.get(BASE + "/app/admin/ai-settings.php").status_code == 403, "faculty cannot open AI settings")

print("== admin settings: switches, limits, knowledge base")
r = adm.form("/app/admin/ai-settings.php", {"form": "config", "s[ai_enabled]": "1", "s[ai_feature_analysis]": "1", "s[ai_feature_writing]": "1",
             "s[ai_feature_evaluation]": "1", "s[ai_feature_revision]": "1", "s[ai_feature_insights]": "1", "s[ai_redact_personal]": "1",
             "s[ai_hourly_limit]": "200", "s[ai_daily_limit]": "600", "s[ai_max_input_chars]": "60000", "s[ai_chat_history_turns]": "6"})
check(psql("select value from system_settings where key='ai_feature_chatbot'") == "0", "admin turned the chatbot off")
code, d = fac.api("chat", json_body={"message": "How do I submit?"})
check(code == 403 and "turned off" in d.get("error", ""), "disabled feature refused by the server")
check("data-chat-open" not in fac.get("/app/dashboard.php").text, "chat button hidden when disabled")
setting("ai_feature_chatbot", "1")
r = adm.form("/app/admin/ai-settings.php", {"form": "config", "s[ai_enabled]": "1", "s[ai_hourly_limit]": "abc", "s[ai_daily_limit]": "600", "s[ai_max_input_chars]": "60000", "s[ai_chat_history_turns]": "6"})
check("must be a whole number" in r.text, "invalid limit rejected")
for k, v in [("ai_feature_analysis", "1"), ("ai_feature_writing", "1"), ("ai_feature_evaluation", "1"), ("ai_feature_revision", "1"), ("ai_feature_insights", "1"), ("ai_redact_personal", "1")]:
    setting(k, v)
r = adm.form("/app/admin/ai-settings.php?tab=knowledge", {"form": "article", "id": "0", "title": "Official IM template", "audience": "faculty", "category": "preparation",
             "content": "Use the IMDC instructional material template version 2026, available from the IMDC office.", "is_approved": "1"})
code, d = fac.api("chat", json_body={"message": "Is there an official IM template?"})
check("Official IM template" in [s["title"] for s in d.get("sources", [])], "new approved article used by the chatbot")
psql("UPDATE ai_knowledge_articles SET is_approved=false WHERE title='Official IM template'")
code, d = fac.api("chat", json_body={"message": "Is there an official IM template?"})
check("Official IM template" not in [s["title"] for s in d.get("sources", [])], "unapproved article ignored")
setting("ai_enabled", "0")
check(fac.get("/app/ai/analyze.php").text.count("turned off") >= 1, "master switch off shows notice")
code, d = fac.api("analyze", {"source": "file", "file_id": fid1, "confirm": "1"})
check(code == 403, "master switch off refuses AI requests")
setting("ai_enabled", "1")

print("== rate limits")
setting("ai_hourly_limit", "1")
code, d = fac.api("chat", json_body={"message": "How do I submit?"})
check(code == 429 and "limit" in d.get("error", ""), f"hourly limit enforced ({code})")
setting("ai_hourly_limit", "200")

print("== CSRF + auth")
r = requests.post(BASE + "/api/ai.php?action=chat", json={"message": "hi"})
check(r.status_code == 401, "anonymous API call refused")
r = fac.s.post(BASE + "/api/ai.php?action=chat", json={"message": "hi"}, headers={"X-CSRF-Token": "bad"})
check(r.status_code == 419, "bad CSRF token refused")
r = fac.s.get(BASE + "/api/ai.php?action=chat")
check(r.status_code in (405, 419), "GET refused")

print()
print("FAILED:" if FAIL else "ALL PASSED", len(FAIL))
for f in FAIL:
    print(" -", f)
sys.exit(1 if FAIL else 0)
