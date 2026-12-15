"""End-to-end tests of BISU template management and the template comparison analyzer.
Usage: python3 template_e2e.py [base_url] [docs_dir]   (AI_PROVIDER=mock or the fake Gemini endpoint)
"""
import io, re, sys, json, subprocess, zipfile, os
import requests, docx
from docx.shared import Pt, Inches
from bs4 import BeautifulSoup

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080"
DOCS = sys.argv[2] if len(sys.argv) > 2 else os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixtures")
PW = "Imflow@2026"
FAIL = []
BAD = re.compile(r"(Warning|Notice|Deprecated|Fatal error|Uncaught|Parse error)\b.*?(on line|in /)", re.S)
DOCX_MIME = "application/vnd.openxmlformats-officedocument.wordprocessingml.document"


def check(cond, msg):
    print(("  ok  " if cond else "  FAIL") + " " + msg)
    if not cond:
        FAIL.append(msg)


def psql(sql):
    return subprocess.run(["psql", "-h", "127.0.0.1", "-U", "postgres", "-d", "imflow", "-tAc", sql], capture_output=True, text=True,
                          env={**os.environ, "PGPASSWORD": os.environ.get("PGPASSWORD", "postgres")}).stdout.strip()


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

    def csrf(self, path):
        return BeautifulSoup(self.s.get(BASE + path).text, "html.parser").find("input", {"name": "_csrf"})["value"]

    def post(self, path, data, files=None, from_path=None):
        data = dict(data); data["_csrf"] = self.csrf(from_path or path)
        r = self.s.post(BASE + path, data=data, files=files)
        m = BAD.search(r.text)
        check(not m, f"[{self.who}] no PHP errors on POST {path}" + (f" -> {m.group(0)[:300]}" if m else ""))
        return r

    def api(self, action, data=None, files=None):
        if not self.token: self.get("/app/dashboard.php")
        r = self.s.post(f"{BASE}/api/ai.php?action={action}", data=data or {}, files=files, headers={"X-CSRF-Token": self.token, "Accept": "application/json"})
        try:
            return r.status_code, r.json()
        except Exception:
            return r.status_code, {"ok": False, "error": "NOT JSON: " + r.text[:300]}

    def login(self, ident):
        r = self.post("/login.php", {"identifier": ident, "password": PW})
        check("/app/dashboard.php" in r.url, f"{ident} logs in")


def flash_text(r):
    s = BeautifulSoup(r.text, "html.parser")
    return " ".join(x.get_text(" ", strip=True) for x in s.select(".alert, .toast, [data-flash]"))


def bad_docx():
    d = docx.Document()
    st = d.styles["Normal"]; st.font.name = "Times New Roman"; st.font.size = Pt(10)
    for s in d.sections:
        s.left_margin = s.right_margin = Inches(0.5)
    d.add_paragraph("Databases").runs[0].bold = True
    d.add_paragraph("This module talks about databases. It have many parts and students will learn alot about it.")
    d.add_heading("Lesson", 1)
    d.add_paragraph("A database stores data. " * 20)
    d.add_heading("Introduction", 1)  # wrong order
    d.add_paragraph("Welcome to the module.")
    b = io.BytesIO(); d.save(b); return b.getvalue()


def run_compare(c, name, content, mime, type_id, ai=True, writing=True, confirm=True, title="Test module"):
    data = {"source": "upload", "material_type_id": type_id, "title": title}
    if ai: data["ai_review"] = "1"
    if writing: data["writing_review"] = "1"
    if confirm: data["confirm"] = "1"
    return c.api("compare", data, files={"document": (name, content, mime)})


def report_rows(public_id):
    return psql(f"select f.status, count(*) from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{public_id}' group by 1 order by 1")


fac, fac2, rev, adm, stf = C("faculty"), C("faculty2"), C("reviewer"), C("admin"), C("staff")
for c, u in [(fac, "faculty"), (rev, "reviewer"), (adm, "admin"), (stf, "staff")]:
    c.login(u)
psql("insert into users (role_id, department_id, first_name, last_name, email, username, password_hash, status, verified_at) "
     "select role_id, department_id, 'Other', 'Faculty', 'other.faculty@example.test', 'faculty2', password_hash, 'active', now() from users where username='faculty' "
     "and not exists (select 1 from users where username='faculty2')")
other_fac = "faculty2"
if other_fac:
    fac2.login(other_fac)

module = psql("select id from material_types where name='Module'")
labman = psql("select id from material_types where name='Laboratory Manual'")
syllabus = psql("select id from material_types where name='Course Syllabus'")

print("== access to template management")
check(fac.s.get(BASE + "/app/admin/templates.php").status_code == 403, "faculty cannot open BISU Templates")
for c in (adm, stf, rev):
    r = c.get("/app/admin/templates.php")
    check(r.status_code == 200 and "DEMO" in r.text, f"{c.who} can view templates (demo listed)")
check("New template" not in stf.get("/app/admin/templates.php").text, "staff sees templates read-only")
demo = psql("select id from bisu_templates where is_demo limit 1")
html = adm.get(f"/app/admin/template.php?id={demo}").text
check("Demonstration data" in html and "not</b> official" in html, "demo template is clearly labelled as demonstration data")
check("Publish version" not in html, "published demo version is locked (no publish/edit)")
r = stf.post(f"/app/admin/template.php?id={demo}", {"action": "deactivate"})
check(psql(f"select is_active from bisu_templates where id={demo}") == "t", "staff cannot deactivate a template")

print("== admin creates a Laboratory Manual template with versions and requirements")
r = adm.post("/app/admin/templates.php", {"name": "Lab Manual Template (test)", "material_type_id": labman, "description": "Test template uploaded by IMDC",
                                          "version_label": "2026.1", "guideline_reference": "IMDC memo test-01", "effective_date": "2026-12-01"})
tid = psql("select id from bisu_templates where name='Lab Manual Template (test)'")
check(tid != "" and f"template.php?id={tid}" in r.url, "template created and detail page opened")
vid = psql(f"select id from bisu_template_versions where template_id={tid}")
check(psql(f"select status from bisu_template_versions where id={vid}") == "draft", "first version is a draft")
page = f"/app/admin/template.php?id={tid}&version={vid}"
r = adm.post(page, {"action": "publish", "version_id": vid})
check("at least one requirement" in r.text.lower() or psql(f"select status from bisu_template_versions where id={vid}") == "draft", "cannot publish without requirements")
reqs = [
    {"check_type": "section_present", "category": "structure", "name": "Introduction", "expected": "Has an Introduction section", "p[keywords]": "Introduction\nOverview", "p[position]": "start"},
    {"check_type": "section_present", "category": "structure", "name": "Safety rules", "expected": "Has a Safety Rules section", "p[keywords]": "Safety Rules"},
    {"check_type": "section_order", "category": "structure", "name": "Order", "expected": "Introduction before Lesson", "p[sections]": "Introduction|Overview\nLesson"},
    {"check_type": "font_family", "category": "formatting", "name": "Font", "expected": "Arial", "p[font]": "Arial"},
    {"check_type": "font_size", "category": "formatting", "name": "Size", "expected": "12 pt", "p[size]": "12"},
    {"check_type": "line_spacing", "category": "formatting", "name": "Spacing", "expected": "1.5", "p[value]": "1.5"},
    {"check_type": "margins", "category": "formatting", "name": "Margins", "expected": "1 inch", "p[top]": "1", "p[bottom]": "1", "p[left]": "1", "p[right]": "1"},
    {"check_type": "paper_size", "category": "formatting", "name": "Paper", "expected": "A4", "p[paper]": "A4"},
    {"check_type": "page_numbering", "category": "formatting", "name": "Page numbers", "expected": "Footer page numbers", "p[location]": "footer"},
    {"check_type": "ai_review", "category": "content", "name": "Objectives", "expected": "States learning objectives", "p[instructions]": "Check that learning objectives are stated.", "p[keywords]": "objectives"},
    {"check_type": "manual", "category": "content", "name": "Image permissions", "expected": "Images are licensed"},
]
for q in reqs:
    adm.post(page, {"action": "save_req", "version_id": vid, "is_required": "1", **q})
check(psql(f"select count(*) from bisu_template_requirements where version_id={vid}") == str(len(reqs)), f"{len(reqs)} requirements added")
r = adm.post(page, {"action": "save_req", "version_id": vid, "check_type": "font_size", "category": "formatting", "name": "Bad", "expected": "x", "p[size]": "500"})
check("must be a number" in r.text, "invalid requirement values are rejected with a clear message")
# upload the template file and import suggestions
good = open(os.path.join(DOCS, "good.docx"), "rb").read()
r = adm.post(page, {"action": "upload_file", "version_id": vid}, files={"template_file": ("LabTemplate.docx", good, DOCX_MIME)})
check(psql(f"select file_original_name from bisu_template_versions where id={vid}") == "LabTemplate.docx", "template file uploaded")
r = adm.post(page, {"action": "upload_file", "version_id": vid}, files={"template_file": ("evil.docx", b"<?php echo 1; ?>", DOCX_MIME)})
check(psql(f"select file_original_name from bisu_template_versions where id={vid}") == "LabTemplate.docx", "a fake DOCX is rejected")
before = int(psql(f"select count(*) from bisu_template_requirements where version_id={vid}"))
adm.post(page, {"action": "import", "version_id": vid})
after = int(psql(f"select count(*) from bisu_template_requirements where version_id={vid}"))
check(after >= before, f"import suggested {after - before} extra requirement(s) without duplicates")
# drop imported extras to keep the test deterministic
psql(f"delete from bisu_template_requirements where version_id={vid} and id > (select min(id)+{len(reqs)-1} from bisu_template_requirements where version_id={vid})")
r = adm.post(page, {"action": "publish", "version_id": vid})
check(psql(f"select status from bisu_template_versions where id={vid}") == "published", "version published")
code, j = fac.api("template_for_type", {"material_type_id": labman})
check(code == 200 and j.get("template", {}).get("available") is False, "inactive template is not offered to the analyzer")
adm.post(f"/app/admin/template.php?id={tid}", {"action": "activate"})
check(psql(f"select is_active from bisu_templates where id={tid}") == "t", "template activated")
code, j = fac.api("template_for_type", {"material_type_id": labman})
t = j.get("template", {})
check(code == 200 and t.get("available") and t.get("version") == "2026.1" and not t.get("is_demo") and len(t.get("requirements", [])) == len(reqs),
      "analyzer finds the active template, its version and requirements")
check("stored_name" not in json.dumps(j) and "file_stored" not in json.dumps(j), "template lookup exposes no storage paths")
r = adm.post(page, {"action": "save_req", "version_id": vid, "check_type": "manual", "category": "content", "name": "Late", "expected": "x"})
check(psql(f"select count(*) from bisu_template_requirements where version_id={vid}") == str(len(reqs)), "published version is locked")

print("== template file download permissions")
check(fac.s.get(f"{BASE}/app/ai/template-file.php?version={vid}").status_code == 200, "faculty can download the active published template file")
check(fac.s.get(f"{BASE}/app/ai/template-file.php?version=999999").status_code == 404, "unknown template version gives 404")

print("== unavailable type gives a clear message and general analysis still works")
code, j = fac.api("template_for_type", {"material_type_id": syllabus})
check(j.get("template", {}).get("available") is False and "unavailable" in j["template"].get("message", ""), "no approved template -> comparison unavailable message")
code, j = run_compare(fac, "s.docx", good, DOCX_MIME, syllabus)
check(code == 422, "comparison refuses a type without a published template")
code, j = fac.api("analyze", {"source": "upload", "material_type_id": syllabus, "confirm": "1"}, files={"document": ("s.docx", good, DOCX_MIME)})
check(code == 200 and j.get("redirect"), "general analysis still runs for a type without a template")

print("== faculty compares a well-formatted DOCX (mock AI)")
code, j = run_compare(fac, "good-lab.docx", good, DOCX_MIME, labman)
check(code == 200 and "report.php" in j.get("redirect", ""), f"comparison ok ({code} {j.get('error', '')})")
good_id = j["redirect"].split("id=")[-1]
rows = dict(x.split("|") for x in report_rows(good_id).splitlines())
print("   statuses:", rows)
st = lambda name: psql(f"select f.status from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{good_id}' and f.requirement_name='{name}'")
for n, want in [("Introduction", "passed"), ("Font", "passed"), ("Size", "passed"), ("Spacing", "passed"), ("Margins", "passed"), ("Paper", "passed"),
                ("Page numbers", "passed"), ("Image permissions", "unable_to_verify"), ("Safety rules", "missing")]:
    check(st(n) == want, f"good DOCX: {n} = {want} (got {st(n)})")
check(st("Order") == "passed", f"good DOCX: section order = passed (got {st('Order')})")
check(st("Objectives") == "passed", f"good DOCX: objectives found by the AI (got {st('Objectives')})")
check(psql(f"select count(*) from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{good_id}' and f.method in ('ai','rule+ai') and f.status='passed' and f.category<>'writing' and coalesce(f.evidence,'')=''") == "0",
      "every AI 'passed' finding carries quoted evidence")
check(psql(f"select template_version_id from ai_analysis_results where public_id='{good_id}'") == vid, "report keeps the template version used")
html = fac.get(f"/app/ai/report.php?id={good_id}").text
for w in ["Lab Manual Template (test)", "2026.1", "Passed", "Missing", "Unable to Verify", "Detailed findings", "Download report"]:
    check(w in html, f"report shows '{w}'")
check("approved" not in BeautifulSoup(html, "html.parser").select_one(".report-overall").get_text().lower(), "overall result is not an approval decision")
r = fac.s.get(f"{BASE}/app/ai/report-download.php?id={good_id}")
check(r.status_code == 200 and r.content[:2] == b"PK", "report downloads as DOCX")
txt = "\n".join(p.text for p in docx.Document(io.BytesIO(r.content)).paragraphs)
tables = sum(len(t.rows) for t in docx.Document(io.BytesIO(r.content)).tables)
check("not an approval" in txt.lower() or "does not approve" in txt.lower() or "preliminary" in txt.lower(), "DOCX report carries the not-an-approval note")
check(tables > 10, f"DOCX report has finding tables ({tables} rows)")
r = fac.s.get(f"{BASE}/app/ai/result.php?id={good_id}", allow_redirects=False)
check("report.php" in r.headers.get("location", ""), "old result URL redirects to the report")

print("== a poorly formatted DOCX")
code, j = run_compare(fac, "bad-lab.docx", bad_docx(), DOCX_MIME, labman)
bad_id = j["redirect"].split("id=")[-1]
st = lambda name: psql(f"select f.status from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{bad_id}' and f.requirement_name='{name}'")
for n, want in [("Font", "needs_improvement"), ("Size", "needs_improvement"), ("Margins", "needs_improvement"), ("Paper", "needs_improvement"), ("Page numbers", "missing"), ("Order", "needs_improvement")]:
    check(st(n) == want, f"bad DOCX: {n} = {want} (got {st(n)})")
check(st("Objectives") != "passed", "AI review does not pass objectives the document lacks")

print("== a PDF: measurable-only checks, no false passes")
pdf = open(os.path.join(DOCS, "good.pdf"), "rb").read()
code, j = run_compare(fac, "lab.pdf", pdf, "application/pdf", labman)
pdf_id = j["redirect"].split("id=")[-1]
st = lambda name: psql(f"select f.status from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{pdf_id}' and f.requirement_name='{name}'")
check(st("Spacing") == "unable_to_verify", "PDF line spacing = unable to verify")
check(st("Paper") == "passed", "PDF paper size measured (A4)")
check(st("Image permissions") == "unable_to_verify", "manual requirement never passes")

print("== rules only (no AI) and external provider without authorization")
code, j = run_compare(fac, "good2.docx", good, DOCX_MIME, labman, ai=False, writing=False, confirm=False)
rid = j["redirect"].split("id=")[-1]
check(psql(f"select provider from ai_analysis_results where public_id='{rid}'") == "rules", "rules-only comparison stores provider 'rules'")
check(psql(f"select f.status from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{rid}' and f.requirement_name='Objectives'") == "unable_to_verify",
      "AI requirement without AI = unable to verify")

print("== malicious / invalid uploads")
code, j = run_compare(fac, "x.docx", b"MZ\x90\x00not a docx", DOCX_MIME, labman)
check(code in (415, 422) and not j.get("ok", False), f"fake DOCX rejected ({code}: {j.get('error', '')[:80]})")
code, j = run_compare(fac, "x.php", b"<?php phpinfo();", "application/x-php", labman)
check(code in (415, 422), "PHP file rejected")
check(requests.get(BASE + "/storage/uploads/").status_code in (403, 404), "storage folder is not browsable over HTTP")

print("== report access rules")
for c, want in [(rev, 403), (stf, 403)] + ([(fac2, 403)] if other_fac else []):
    code = c.s.get(f"{BASE}/app/ai/report.php?id={good_id}").status_code
    check(code in (403, 404), f"{c.who} cannot open a private uploaded report ({code})")
check(adm.s.get(f"{BASE}/app/ai/report.php?id={good_id}").status_code == 200, "admin can open any report")

print("== submission-linked report visible to staff / assigned reviewer, not other faculty")
fid = psql("select f.id from submission_files f join revisions r on r.id=f.revision_id join submissions s on s.id=r.submission_id join instructional_materials m on m.id=s.material_id join users u on u.id=m.faculty_id where u.username='faculty' and s.status<>'draft' and lower(f.original_name) like '%.docx' order by f.id limit 1")
if fid:
    psql(f"update instructional_materials set material_type_id={module} where id=(select s.material_id from submissions s join revisions r on r.submission_id=s.id join submission_files f on f.revision_id=r.id where f.id={fid})")
    code, j = fac.api("compare", {"source": "file", "file_id": fid, "ai_review": "1", "confirm": "1"})
    check(code == 200, f"faculty compares a submitted file against the DEMO module template ({code} {j.get('error', '')})")
    sub_id = j["redirect"].split("id=")[-1]
    html = fac.get(f"/app/ai/report.php?id={sub_id}").text
    check("Demonstration" in html or "demonstration" in html, "report based on the demo template shows the demo banner")
    check(stf.s.get(f"{BASE}/app/ai/report.php?id={sub_id}").status_code == 200, "staff can open a submission-linked report")
    if other_fac:
        check(fac2.s.get(f"{BASE}/app/ai/report.php?id={sub_id}").status_code in (403, 404), "another faculty member cannot")
    sid = psql(f"select r.submission_id from submission_files f join revisions r on r.id=f.revision_id where f.id={fid}")
    check("BISU template reports" in fac.get(f"/app/submission.php?id={sid}").text, "submission page lists the template reports")
else:
    print("  info no submitted DOCX in sample data; skipped submission-linked checks")

print("== new version keeps old reports on their version")
adm.post(f"/app/admin/template.php?id={tid}", {"action": "new_version", "version_label": "2027.1", "change_notes": "Updated margins"})
v2 = psql(f"select id from bisu_template_versions where template_id={tid} and version_label='2027.1'")
check(v2 != "" and psql(f"select count(*) from bisu_template_requirements where version_id={v2}") == str(len(reqs)), "new draft version copies requirements")
adm.post(f"/app/admin/template.php?id={tid}&version={v2}", {"action": "publish", "version_id": v2})
check(psql(f"select status from bisu_template_versions where id={vid}") == "retired" and psql(f"select status from bisu_template_versions where id={v2}") == "published",
      "publishing retires the previous version")
check(psql(f"select template_version_id from ai_analysis_results where public_id='{good_id}'") == vid, "old report still points to version 2026.1")
check("2026.1" in fac.get(f"/app/ai/report.php?id={good_id}").text, "old report still shows version 2026.1")
r = adm.post(f"/app/admin/template.php?id={tid}", {"action": "delete_template"})
check(psql(f"select count(*) from bisu_templates where id={tid}") == "1", "a template used by reports cannot be deleted")

print("== analyzer page and history")
html = fac.get("/app/ai/analyze.php").text
for w in ["Material type", "Applicable BISU template", "Analyze Document", "Your template reports", "data-progress"]:
    check(w in html, f"analyzer page has '{w}'")
check("GEMINI" not in html and "x-goog-api-key" not in html, "analyzer page exposes no AI credentials")
js = requests.get(BASE + "/assets/js/ai.js").text
check("generativelanguage" not in js and "x-goog-api-key" not in js, "ai.js has no Gemini endpoint or key")

print("== activity log")
for a in ["ai.template_comparison", "ai.report_downloaded", "template.created", "template.version_published", "template.activated"]:
    check(psql(f"select count(*) from activity_logs where action='{a}'") not in ("", "0"), f"activity_logs has {a}")

print()
print("FAILED:" if FAIL else "ALL PASSED", len(FAIL))
for f in FAIL: print(" -", f)
sys.exit(1 if FAIL else 0)
