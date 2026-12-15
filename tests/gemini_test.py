"""Template comparison through the Gemini adapter against the fake endpoint (tests/mockllm/router.php).
Start: php -S 127.0.0.1:8091 mockllm/router.php  and the app with AI_PROVIDER=gemini GEMINI_BASE_URL=http://127.0.0.1:8091/v1beta GEMINI_API_KEY=test-key
Usage: python3 gemini_test.py http://127.0.0.1:8081 [docs_dir]
"""
import sys, json, re, os, subprocess, requests
BASE = sys.argv[1]; DOCS = sys.argv[2] if len(sys.argv) > 2 else os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixtures")
PW = "Imflow@2026"; FAIL = []; HERE = os.path.dirname(os.path.abspath(__file__)); LOG = HERE + "/mockllm/requests.log"
DOCX = "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
def check(c, m):
    print(("  ok  " if c else "  FAIL") + " " + m)
    if not c: FAIL.append(m)
def psql(sql):
    return subprocess.run(["psql", "-h", "127.0.0.1", "-U", "postgres", "-d", "imflow", "-tAc", sql], capture_output=True, text=True).stdout.strip()
def setting(k, v): psql(f"UPDATE system_settings SET value='{v}' WHERE key='{k}'")
def mode(m): open(HERE + "/mockllm/mode", "w").write(m)
def reqs(): return [json.loads(l) for l in open(LOG).read().strip().splitlines() if l]
class C:
    def __init__(s, u):
        s.s = requests.Session(); p = s.s.get(BASE + "/login.php").text
        tok = re.search(r'name="_csrf" value="([^"]+)"', p).group(1)
        s.s.post(BASE + "/login.php", data={"_csrf": tok, "identifier": u, "password": PW})
        s.token = re.search(r'data-csrf="([0-9a-f]+)"', s.s.get(BASE + "/app/dashboard.php").text).group(1)
    def compare(s, ai=True, confirm=True, name="good.docx"):
        data = {"source": "upload", "material_type_id": lab, "title": "Gemini test"}
        if ai: data.update(ai_review="1", writing_review="1")
        if confirm: data["confirm"] = "1"
        r = s.s.post(f"{BASE}/api/ai.php?action=compare", data=data, headers={"X-CSRF-Token": s.token},
                     files={"document": (name, open(os.path.join(DOCS, "good.docx"), "rb").read(), DOCX)})
        try: return r.status_code, r.json()
        except Exception: return r.status_code, {"error": r.text[:300]}
def findings(pid):
    return dict(l.split("|", 1) for l in psql(f"select f.requirement_name, f.status||'|'||f.method||'|'||coalesce(f.evidence,'') from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{pid}' and f.is_template_requirement").splitlines())

lab = psql("select t.material_type_id from bisu_templates t where t.is_active and not t.is_demo limit 1")
check(lab != "", "an active non-demo template exists (run template_e2e.py first)")
open(LOG, "w").close(); mode("ok"); setting("ai_external_authorized", "0")
fac = C("faculty")

print("== Gemini not authorized: rules still run, nothing is sent")
code, d = fac.compare()
check(code == 200, f"comparison runs rules-only ({code} {d.get('error', '')})")
pid = d.get("redirect", "=").split("id=")[-1]
check(reqs() == [], "nothing was sent to Gemini")
check(psql(f"select provider from ai_analysis_results where public_id='{pid}'") == "rules", "stored as rules-only")
html = fac.s.get(f"{BASE}/app/ai/report.php?id={pid}").text
check("authoriz" in html.lower(), "report explains that the AI part was skipped")

print("== authorized: consent required, then the request goes to Gemini")
setting("ai_external_authorized", "1")
code, d = fac.compare(confirm=False)
check(code == 422 and "confirm" in d.get("error", "").lower(), f"per-request consent required ({code})")
code, d = fac.compare()
check(code == 200, f"comparison with Gemini ok ({code} {d.get('error', '')})")
pid = d["redirect"].split("id=")[-1]
log = reqs()
check(len(log) == 1, f"one request sent ({len(log)})")
q = log[-1]
check(re.search(r"/v1beta/models/gemini-[\w.-]+:generateContent$", q["uri"]) is not None, f"Gemini generateContent endpoint ({q['uri']})")
check(q["headers"].get("x-goog-api-key") == "test-key" and "key=" not in q["uri"], "key sent in x-goog-api-key header, not the URL")
body = json.dumps(q["body"])
check(q["body"].get("generationConfig", {}).get("responseMimeType") == "application/json", "JSON output requested")
check("systemInstruction" in q["body"] and q["body"]["contents"][0]["role"] == "user", "system instruction and user content shaped for Gemini")
check("faculty@" not in body and "Faculty" not in json.dumps(q["body"]["contents"]), "no faculty name or email sent in the content")
check("good.docx" not in body, "file name not sent")
f = findings(pid)
first = [k for k, v in f.items() if v.startswith("unable_to_verify|ai") or v.startswith("unable_to_verify|rule+ai")]
check(any("NOT IN THE DOCUMENT" not in v for v in f.values()), "fabricated evidence never stored")
check(len(first) >= 1, f"AI 'passed' with a quote not in the document is downgraded to Unable to Verify ({first})")
check(psql(f"select count(*) from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{pid}' and f.requirement_name ilike '%R99%'") == "0", "invented requirement id ignored")
check(f.get("Image permissions", "").startswith("unable_to_verify|none"), "manual item not sent to / not decided by the AI")
check(f.get("Font", "").startswith("passed|rule"), "formatting decided by rules, not Gemini")
ex = psql(f"select coalesce(evidence,'') from ai_requirement_findings f join ai_analysis_results a on a.id=f.analysis_id where a.public_id='{pid}' and not f.is_template_requirement and f.requirement_name ilike 'grammar%'")
check("NOT A REAL QUOTE" not in ex, "writing example with a fake quote dropped")
tok = psql(f"select provider||'|'||input_tokens||'|'||output_tokens from ai_analysis_results where public_id='{pid}'")
check(tok.startswith("gemini|321|"), f"provider and token usage recorded ({tok})")

print("== provider errors")
for m, word in [("error500", ""), ("badkey", "key")]:
    mode(m)
    code, d = fac.compare()
    pid = d.get("redirect", "=").split("id=")[-1]
    html = fac.s.get(f"{BASE}/app/ai/report.php?id={pid}").text if code == 200 else ""
    check(code == 200 and "AI review could not be completed" in html or (code >= 400 and d.get("error")), f"{m}: handled ({code} {d.get('error', '')[:90]})")
    if word and code == 200:
        check(word in html.lower(), f"{m}: message mentions the API key")
mode("ok"); setting("ai_external_authorized", "0")
print("FAILED:" if FAIL else "ALL PASSED", len(FAIL))
for x in FAIL: print(" -", x)
sys.exit(1 if FAIL else 0)
