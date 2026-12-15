"""End-to-end test of the IMFlow workflow against a running dev server."""
import io, re, sys, subprocess
import requests, docx, openpyxl, pypdf
from bs4 import BeautifulSoup

BASE = "http://127.0.0.1:8080"
PW = "Imflow@2026"
FAIL = []
BAD_PATTERNS = re.compile(r"(Warning|Notice|Deprecated|Fatal error|Uncaught|Parse error)\b.*?(on line|in /)", re.S)


def check(cond, msg):
    print(("  ok  " if cond else "  FAIL") + " " + msg)
    if not cond:
        FAIL.append(msg)


def psql(sql):
    return subprocess.run(["psql", "-h", "127.0.0.1", "-U", "postgres", "-d", "imflow", "-tAc", sql], capture_output=True, text=True).stdout.strip()


def make_docx(paras):
    d = docx.Document()
    for p in paras:
        d.add_paragraph(p)
    b = io.BytesIO(); d.save(b); return b.getvalue()


PDF = b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF"


class Client:
    def __init__(self, who):
        self.s = requests.Session(); self.who = who

    def get(self, path, **kw):
        r = self.s.get(BASE + path, **kw)
        if "text/html" in r.headers.get("content-type", ""):
            m = BAD_PATTERNS.search(r.text)
            check(not m, f"[{self.who}] no PHP errors on GET {path}" + (f" -> {m.group(0)[:200]}" if m else ""))
        return r

    def csrf(self, html):
        return BeautifulSoup(html, "html.parser").find("input", {"name": "_csrf"})["value"]

    def post(self, path, data, files=None, from_path=None):
        page = self.s.get(BASE + (from_path or path))
        data = dict(data); data["_csrf"] = self.csrf(page.text)
        r = self.s.post(BASE + path, data=data, files=files)
        m = BAD_PATTERNS.search(r.text)
        check(not m, f"[{self.who}] no PHP errors on POST {path}" + (f" -> {m.group(0)[:200]}" if m else ""))
        return r

    def login(self, ident):
        r = self.post("/login.php", {"identifier": ident, "password": PW})
        check("/app/dashboard.php" in r.url, f"{ident} logs in and lands on dashboard")
        return r


def flash(html):
    soup = BeautifulSoup(html, "html.parser")
    return " | ".join(a.get_text(" ", strip=True) for a in soup.select(".alert"))


def status(sid):
    return psql(f"select status from submissions where id={sid}")


print("== public pages")
anon = Client("anon")
for p in ["/index.php", "/login.php", "/register.php", "/forgot-password.php"]:
    check(anon.get(p).status_code == 200, f"GET {p} 200")
r = anon.get("/app/dashboard.php")
check("/login.php" in r.url, "dashboard requires login")
r = anon.s.post(BASE + "/login.php", data={"identifier": "faculty", "password": PW})
check(r.status_code == 419, "POST without CSRF rejected with 419")

print("== bad login + lockout message")
c = Client("x"); r = c.post("/login.php", {"identifier": "faculty", "password": "wrong"})
check("Incorrect" in r.text, "wrong password shows generic error")

print("== registration + verification")
reg = Client("newfac")
email = "new.teacher@bisu.edu.ph"
psql(f"delete from users where email='{email}'")
r = reg.post("/register.php", {"first_name": "Lito", "last_name": "Cruz", "email": "bad@gmail.com", "department_id": "1", "faculty_id": "BISU-C-0999",
                              "password": "Weakpass1", "password_confirm": "Weakpass1", "terms": "1"})
check("campus email" in r.text, "non-campus email rejected")
r = reg.post("/register.php", {"first_name": "Lito", "last_name": "Cruz", "email": email, "department_id": "1", "faculty_id": "BISU-C-0999",
                              "password": "Goodpass1", "password_confirm": "Goodpass1", "terms": "1"})
check("awaiting verification" in r.text, "registration success screen shown")
check(psql(f"select status from users where email='{email}'") == "pending", "new user pending")
r = reg.post("/login.php", {"identifier": email, "password": "Goodpass1"})
check("awaiting verification" in r.text, "pending user cannot log in")

admin = Client("admin"); admin.login("admin")
uid = psql(f"select id from users where email='{email}'")
r = admin.post("/app/admin/users.php", {"action": "verify", "id": uid}, from_path="/app/admin/users.php?status=pending")
check(psql(f"select status from users where id={uid}") == "active", "admin verified registration")
r = reg.post("/login.php", {"identifier": email, "password": "Goodpass1"})
check("/app/dashboard.php" in r.url, "verified user can log in")

print("== faculty submission")
fac = Client("faculty"); fac.login("faculty")
v1 = make_docx(["Module 1: Introduction to Data Structures", "Lesson 1 covers arrays.", "Lesson 2 covers linked lists.", "References: Cormen et al."])
r = fac.post("/app/submission-new.php", {"title": "Module in Data Structures and Algorithms", "description": "A complete learning module covering arrays, lists, stacks and queues for BSIT 2nd year.",
     "material_type_id": "1", "department_id": "3", "course_code": "IT 211", "course_title": "Data Structures and Algorithms",
     "academic_year": psql("select '2026-2027'"), "semester": "1st Semester", "action": "submit"},
    files={"main_file": ("DSA Module v1.docx", v1, "application/vnd.openxmlformats-officedocument.wordprocessingml.document"),
           "supporting_files[]": ("Syllabus.pdf", PDF, "application/pdf")})
check("Submitted!" in flash(r.text), "submission created & submitted: " + flash(r.text)[:120])
sid = int(re.search(r"id=(\d+)", r.url).group(1))
check(status(sid) == "submitted", "status = submitted")

# bad upload type
r = fac.post("/app/submission-new.php", {"title": "Bad file test", "description": "x" * 30, "material_type_id": "1", "department_id": "3", "course_code": "IT 1", "course_title": "Test course",
     "academic_year": "2026-2027", "semester": "1st Semester", "action": "submit"}, files={"main_file": ("evil.php", b"<?php echo 1;", "application/pdf")})
check("not an allowed file type" in r.text, "PHP upload disguised as PDF rejected")
r = fac.post("/app/submission-new.php", {"title": "Bad file test", "description": "x" * 30, "material_type_id": "1", "department_id": "3", "course_code": "IT 1", "course_title": "Test course",
     "academic_year": "2026-2027", "semester": "1st Semester", "action": "submit"}, files={"main_file": ("fake.pdf", b"hello world not pdf", "application/pdf")})
check("does not look like" in r.text or "not a valid PDF" in r.text, "fake PDF rejected")

# draft without file
r = fac.post("/app/submission-new.php", {"title": "Draft workbook", "description": "Draft description long enough to pass.", "material_type_id": "3", "department_id": "3", "course_code": "IT 101", "course_title": "Intro to Computing",
     "academic_year": "2026-2027", "semester": "2nd Semester", "action": "draft"})
check("Draft saved" in flash(r.text), "draft saved without file")
draft_id = int(re.search(r"id=(\d+)", r.url).group(1))

print("== access control")
rev = Client("reviewer"); rev.login("reviewer")
check(rev.get(f"/app/submission.php?id={sid}").status_code == 404, "unassigned reviewer cannot view submission")
fid = psql(f"select f.id from submission_files f join revisions r on r.id=f.revision_id where r.submission_id={sid} and file_role='main'")
check(rev.get(f"/app/download.php?file={fid}").status_code in (403, 404), "unassigned reviewer cannot download")
check(fac.get("/app/admin/users.php").status_code == 403, "faculty blocked from admin")
check(fac.get("/app/approvals.php").status_code == 403, "faculty blocked from approvals")
staff = Client("staff"); staff.login("staff")
check(staff.get("/app/approvals.php").status_code == 403, "staff cannot make approval decisions")
check(staff.get(f"/app/submission.php?id={draft_id}").status_code == 404, "staff cannot see faculty drafts")
r = fac.get(f"/app/download.php?file={fid}")
check(r.status_code == 200 and r.content[:2] == b"PK", "owner downloads main file")

print("== completeness check + assignment")
staff.post(f"/app/submission.php?id={sid}", {"action": "start_check"})
check(status(sid) == "initial_checking", "initial checking")
r = staff.post(f"/app/submission.php?id={sid}", {"action": "finish_check", "result": "incomplete", "notes": ""})
check("Explain what is missing" in flash(r.text), "incomplete requires notes")
staff.post(f"/app/submission.php?id={sid}", {"action": "finish_check", "result": "complete", "notes": "All files present."})
check(status(sid) == "awaiting_assignment", "awaiting assignment")
rid = psql("select id from reviewers limit 1")
r = admin.post(f"/app/submission.php?id={sid}", {"action": "assign", "reviewer_id": rid, "due_date": "", "notes": "Focus on assessments"})
check(status(sid) == "under_review", "under review after assignment: " + flash(r.text)[:100])
r = admin.post(f"/app/submission.php?id={sid}", {"action": "assign", "reviewer_id": rid})
check("already assigned" in flash(r.text), "duplicate assignment blocked")

print("== review (request revisions)")
aid = psql(f"select id from reviewer_assignments where submission_id={sid} and status='assigned'")
crit = psql("select string_agg(id::text, ',') from evaluation_criteria where is_active").split(",")
check(rev.get(f"/app/review.php?assignment={aid}").status_code == 200, "reviewer opens evaluation")
data = {"action": "draft", "summary": "Partial"}
for c in crit[:2]: data[f"scores[{c}][score]"] = "4"
r = rev.post(f"/app/review.php?assignment={aid}", data)
check("Draft saved" in flash(r.text), "review draft saved")
data = {"action": "submit", "completeness_ok": "1", "recommendation": "major_revisions", "summary": "Good coverage but needs more exercises and answer keys.",
        "recommendations": "Add answer keys to every lesson.\nUpdate references."}
for c in crit: data[f"scores[{c}][score]"] = "3"; data[f"scores[{c}][remarks]"] = "ok"
r = rev.post(f"/app/review.php?assignment={aid}", data)
check("Review submitted" in flash(r.text), "review submitted: " + flash(r.text)[:100])
check(status(sid) == "revision_required", "auto-returned for revision")
check(rev.get(f"/app/submission.php?id={sid}").status_code == 200, "assigned reviewer can view submission")

print("== faculty revision")
r = fac.get(f"/app/submission.php?id={sid}")
check("Reviewer A" in r.text and "Jose" not in r.text, "reviewer identity anonymized for faculty")
v2 = make_docx(["Module 1: Introduction to Data Structures", "Lesson 1 covers arrays and dynamic arrays.", "Lesson 2 covers linked lists.", "Answer key for all lessons.", "References: Cormen et al., 4th ed."])
supp_id = psql(f"select f.id from submission_files f join revisions r on r.id=f.revision_id where r.submission_id={sid} and file_role='supporting'")
r = fac.post(f"/app/revise.php?id={sid}", {"change_notes": "Added answer keys and updated references as requested.", "carry[]": supp_id},
             files={"main_file": ("DSA Module v2.docx", v2, "application/vnd.openxmlformats-officedocument.wordprocessingml.document")})
check("Version 2 submitted" in flash(r.text), "v2 uploaded: " + flash(r.text)[:100])
check(status(sid) == "resubmitted", "resubmitted")
check(psql(f"select count(*) from submission_files f join revisions r on r.id=f.revision_id where r.submission_id={sid} and r.version_no=2") == "2", "supporting file carried to v2")
r = fac.get(f"/app/compare.php?id={sid}")
check("added" in r.text and "Answer key for all lessons." in r.text, "version compare shows DOCX diff")

print("== second round + approval + archive")
staff.post(f"/app/submission.php?id={sid}", {"action": "start_check"})
staff.post(f"/app/submission.php?id={sid}", {"action": "finish_check", "result": "complete", "notes": ""})
admin.post(f"/app/submission.php?id={sid}", {"action": "assign", "reviewer_id": rid})
check(status(sid) == "under_review", "under review again (v2)")
aid2 = psql(f"select id from reviewer_assignments where submission_id={sid} and status='assigned'")
data = {"action": "submit", "completeness_ok": "1", "recommendation": "approve", "summary": "All revisions addressed; ready for use."}
for c in crit: data[f"scores[{c}][score]"] = "5"
r = rev.post(f"/app/review.php?assignment={aid2}", data)
check(status(sid) == "under_review", "approve recommendation waits for admin decision")
r = admin.get("/app/approvals.php")
check("Module in Data Structures" in r.text, "appears in approvals queue")
r = admin.post(f"/app/submission.php?id={sid}", {"action": "decide", "decision": "approved", "remarks": ""})
check(status(sid) == "approved", "approved: " + flash(r.text)[:80])
r = admin.post(f"/app/submission.php?id={sid}", {"action": "archive", "visibility": "campus"})
check(status(sid) == "archived", "archived")
code = psql(f"select archive_code from archived_materials where submission_id={sid}")
check(code.startswith("IMDC-CCIS-"), f"archive code {code}")
r = reg.get("/app/archive.php")
check("Module in Data Structures" in r.text, "other faculty can see campus-visible archive")
r = reg.get(f"/app/submission.php?id={sid}")
check(r.status_code == 200 and "Reviewer A" not in r.text and "Feedback" not in r.text, "archive visitor sees final version only")
v1file = psql(f"select f.id from submission_files f join revisions r on r.id=f.revision_id where r.submission_id={sid} and r.version_no=1 and file_role='main'")
check(reg.get(f"/app/download.php?file={v1file}").status_code == 403, "archive visitor cannot download superseded v1")

print("== notifications")
n = int(psql(f"select count(*) from notifications where user_id=(select id from users where username='faculty')"))
check(n >= 8, f"faculty received {n} notifications")
r = fac.get("/api/notifications.php?count=1")
check(r.json().get("ok") is True, "notifications API count")
page = fac.s.get(BASE + "/app/notifications.php")
tok = fac.csrf(page.text)
r = fac.s.post(BASE + "/api/notifications.php", json={"action": "mark_all_read"}, headers={"X-CSRF-Token": tok})
check(r.json().get("unread") == 0, "mark all read via API")
r = fac.s.post(BASE + "/api/notifications.php", json={"action": "mark_all_read"})
check(r.status_code == 419, "API rejects missing CSRF token")

print("== reports & exports")
for key in ["summary", "approvals", "pending", "faculty", "departments", "monthly", "yearly", "submissions", "archive"]:
    check(admin.get(f"/app/admin/reports.php?report={key}").status_code == 200, f"report {key} renders")
    x = admin.s.get(BASE + f"/app/admin/export.php?report={key}&format=xlsx")
    try:
        wb = openpyxl.load_workbook(io.BytesIO(x.content)); ok = wb.active.max_row >= 4
    except Exception as e:
        ok = False; print("    ", e)
    check(ok, f"xlsx {key} opens in openpyxl")
    p = admin.s.get(BASE + f"/app/admin/export.php?report={key}&format=pdf")
    try:
        txt = pypdf.PdfReader(io.BytesIO(p.content)).pages[0].extract_text(); ok = len(txt) > 20
    except Exception as e:
        ok = False; print("    ", e)
    check(ok, f"pdf {key} parses")
c = admin.s.get(BASE + "/app/admin/export.php?report=summary&format=csv")
check(c.content.startswith(b"\xef\xbb\xbf") and b"Status" in c.content, "csv export")
check(staff.get("/app/admin/reports.php").status_code == 200, "staff can view reports")

print("== all pages per role")
pages = {
    "faculty": ["/app/dashboard.php", "/app/submissions.php", "/app/submission-new.php", f"/app/submission-new.php?id={draft_id}", "/app/notifications.php", "/app/archive.php", "/app/profile.php", f"/app/submission.php?id={sid}"],
    "reviewer": ["/app/dashboard.php", "/app/reviews.php", "/app/reviews.php?tab=pending", "/app/reviews.php?tab=completed", "/app/notifications.php", "/app/profile.php", f"/app/review.php?assignment={aid}", "/app/archive.php"],
    "staff": ["/app/dashboard.php", "/app/submissions.php", "/app/submissions.php?queue=action", "/app/admin/users.php?role=faculty", "/app/admin/reviewers.php", "/app/admin/assignments.php", "/app/admin/assignments.php?tab=all", "/app/archive.php", "/app/admin/reports.php", "/app/notifications.php", "/app/profile.php"],
    "admin": ["/app/dashboard.php", "/app/submissions.php", "/app/admin/users.php", "/app/admin/user-edit.php", f"/app/admin/user-edit.php?id={uid}", "/app/admin/reviewers.php", "/app/admin/assignments.php", "/app/approvals.php", "/app/archive.php",
              "/app/admin/reports.php", "/app/admin/settings.php", "/app/admin/settings.php?tab=departments", "/app/admin/settings.php?tab=types", "/app/admin/settings.php?tab=criteria", "/app/admin/audit-logs.php", "/app/notifications.php", "/app/profile.php", f"/app/preview.php?file={fid}", f"/app/compare.php?id={sid}"],
}
clients = {"faculty": fac, "reviewer": rev, "staff": staff, "admin": admin}
for role, ps in pages.items():
    for p in ps:
        r = clients[role].get(p)
        check(r.status_code == 200, f"{role} GET {p} -> {r.status_code}")

print("== settings + password reset + profile")
r = admin.post("/app/admin/settings.php?tab=departments", {"form": "department", "code": "CTAS", "name": "College of Technology and Allied Sciences"})
check(psql("select count(*) from departments where code='CTAS'") == "1", "department added")
r = anon.post("/forgot-password.php", {"email": email})
link = re.search(r'href="(http[^"]+reset-password\.php\?token=[a-f0-9]+)"', r.text)
check(bool(link), "demo reset link shown")
if link:
    path = link.group(1).replace("http://127.0.0.1:8080", "").replace("&amp;", "&")
    r = anon.post(path, {"token": path.split("=")[1], "password": "Newpass12", "password_confirm": "Newpass12"}, from_path=path)
    check("password was updated" in r.text, "password reset completed")
    r = Client("re").post("/login.php", {"identifier": email, "password": "Newpass12"})
    check("/app/dashboard.php" in r.url, "login with new password")
r = fac.post("/app/profile.php", {"form": "profile", "first_name": "Ana", "last_name": "Santos", "position": "Instructor II", "contact_no": "0917 123 4567", "bio": "IT faculty"})
check("Profile updated" in flash(r.text), "profile updated")
r = fac.post("/logout.php", {}, from_path="/app/dashboard.php")
check("/login.php" in r.url and "signed out" in r.text, "logout works")

print("== audit")
check(int(psql("select count(*) from activity_logs")) > 20, "audit log populated")
print("\nFAILURES:", len(FAIL))
for f in FAIL: print(" -", f)
sys.exit(1 if FAIL else 0)
