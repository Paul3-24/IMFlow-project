import sys, json, re, subprocess, requests, time
import os
HERE = os.path.dirname(os.path.abspath(__file__))
BASE = sys.argv[1]; KIND = sys.argv[2]   # anthropic | compat
PW = "Imflow@2026"; FAIL = []; LOG = HERE + "/mockllm/requests.log"
def check(c, m):
    print(("  ok  " if c else "  FAIL") + " " + m)
    if not c: FAIL.append(m)
def psql(sql):
    return subprocess.run(["psql", "-h", "127.0.0.1", "-U", "postgres", "-d", "imflow", "-tAc", sql], capture_output=True, text=True).stdout.strip()
def setting(k, v): psql(f"UPDATE system_settings SET value='{v}' WHERE key='{k}'")
def mode(m): open(HERE + "/mockllm/mode", "w").write(m)
def lastreq():
    lines = open(LOG).read().strip().splitlines(); return json.loads(lines[-1]) if lines else {}
class C:
    def __init__(s, u):
        s.s = requests.Session(); p = s.s.get(BASE + "/login.php").text
        tok = re.search(r'name="_csrf" value="([^"]+)"', p).group(1)
        s.s.post(BASE + "/login.php", data={"_csrf": tok, "identifier": u, "password": PW})
        s.token = re.search(r'data-csrf="([0-9a-f]+)"', s.s.get(BASE + "/app/dashboard.php").text).group(1)
    def api(s, a, data=None, j=None):
        h = {"X-CSRF-Token": s.token}
        r = s.s.post(f"{BASE}/api/ai.php?action={a}", json=j, headers=h) if j is not None else s.s.post(f"{BASE}/api/ai.php?action={a}", data=data or {}, headers=h)
        try: return r.status_code, r.json()
        except Exception: return r.status_code, {"error": r.text[:300]}
open(LOG, "w").close(); mode("ok")
setting("ai_external_authorized", "0"); setting("ai_hourly_limit", "500"); setting("ai_daily_limit", "900")
fac, rev, adm = C("faculty"), C("reviewer"), C("admin")
sid = psql("select s.id from submissions s join instructional_materials m on m.id=s.material_id where m.title='AI Test Module on Databases'")
fid = psql(f"select f.id from submission_files f join revisions v on v.id=f.revision_id where v.submission_id={sid} and v.version_no=1 and f.file_role='main'")
if KIND == "anthropic":
    print("== external provider guardrails")
    code, d = fac.api("analyze", {"source": "file", "file_id": fid, "confirm": "1"})
    check(code == 403 and "authoriz" in d.get("error", "").lower(), f"external provider blocked until authorised ({code} {d.get('error')})")
    check(open(LOG).read() == "", "nothing was sent to the provider")
    html = fac.s.get(BASE + "/app/ai/analyze.php").text
    check("has not been authorized" in html, "analyzer page explains the block")
    setting("ai_external_authorized", "1")
    code, d = fac.api("analyze", {"source": "file", "file_id": fid})
    check(code == 422 and "confirm" in d.get("error", "").lower(), f"per-request consent required ({code} {d.get('error')})")
print("== analysis through the adapter")
code, d = fac.api("analyze", {"source": "file", "file_id": fid, "confirm": "1"})
check(code == 200 and d.get("ok"), f"analysis via {KIND} ({code} {d.get('error','')})")
r = lastreq(); body = json.dumps(r.get("body", {}))
if KIND == "anthropic":
    check(r["uri"] == "/v1/messages", "Messages API endpoint")
    check(r["headers"].get("x-api-key") == "test-key-xyz", "API key sent server-side in x-api-key")
    check(r["headers"].get("anthropic-version") == "2026-10-21", "anthropic-version header")
    check(r["body"]["model"] == "claude-opus-5-5", "default model claude-opus-5-5")
    check("temperature" not in r["body"] and "thinking" not in r["body"], "no sampling/thinking params")
    check(isinstance(r["body"].get("system"), str) and "TASK: Analyze" in r["body"]["system"], "system prompt sent")
else:
    check(r["uri"].endswith("/chat/completions"), "chat/completions endpoint")
    check("max_tokens" in r["body"], "max_tokens used for compatible servers")
check("ana.santos" not in body and "0917" not in body, "personal details redacted in the outgoing request")
aid = psql("select id from ai_analysis_results order by id desc limit 1")
check(psql(f"select provider||'/'||model from ai_analysis_results where id={aid}").startswith("anthropic" if KIND == "anthropic" else "openai_compatible"), "provider and model recorded")
check(psql(f"select input_tokens from ai_analysis_results where id={aid}") in ("111", "99"), "token usage recorded")
check(int(psql(f"select count(*) from ai_suggestions where analysis_id={aid}")) >= 3, "findings stored")
print("== writing: invented quotes dropped")
code, d = fac.api("writing", {"source": "file", "file_id": fid, "confirm": "1"})
wid = psql("select id from ai_analysis_results where analysis_type='writing_assistant' order by id desc limit 1")
check(d.get("ok") and psql(f"select count(*) from ai_suggestions where analysis_id={wid}") == "1", "only the edit whose quote exists is kept")
print("== evaluation: invented criteria ignored, scores clamped")
asg = psql(f"select id from reviewer_assignments where submission_id={sid} order by id desc limit 1")
psql(f"update reviewer_assignments set status='in_progress' where id={asg}") if False else None
code, d = rev.api("evaluate", {"assignment_id": asg, "confirm": "1"})
check(code == 200 and d.get("ok"), f"evaluation runs ({code} {d.get('error','')})")
eid = psql("select id from ai_analysis_results where analysis_type='preliminary_evaluation' order by id desc limit 1")
check("invented_criterion" not in psql(f"select result::text from ai_analysis_results where id={eid}"), "invented criterion discarded")
mx = psql("select max(max_score) from evaluation_criteria")
check(float(psql(f"select max(suggested_score) from ai_suggestions where analysis_id={eid}")) <= float(mx), f"suggested scores clamped to criterion max ({mx})")
print("== revision: unknown comment ids dropped")
code, d = rev.api("revision", {"submission_id": sid, "from": "1", "to": "2", "confirm": "1"})
check(code == 200, f"comparison runs ({d.get('error','')})")
cid = psql("select id from ai_revision_comparisons order by id desc limit 1")
check("C99" not in psql(f"select result::text from ai_revision_comparisons where id={cid}"), "C99 (not a real comment) discarded")
print("== insights: invented numbers flagged")
code, d = adm.api("insights", {"days": "90"})
iid = psql("select id from ai_analysis_results where analysis_type='workflow_insights' order by id desc limit 1")
nc = json.loads(psql(f"select result->'number_check' from ai_analysis_results where id={iid}"))
check("4242" in [str(x) for x in nc["unmatched"]], f"invented figure 4242 flagged ({nc['unmatched']})")
check("999999" not in psql(f"select result->'revision_themes' from ai_analysis_results where id={iid}"), "unknown review id removed")
html = adm.s.get(BASE + "/app/ai/insights.php").text
check("4242" in html and "Numbers not found in the records" in html, "insights page warns about unmatched numbers")
print("== chatbot")
code, d = fac.api("chat", j={"message": "How do I submit an instructional material?"})
check(d.get("ok") and "New Submission" in d.get("answer", "") and d["sources"], f"chat answer from model with sources ({d.get('error','')})")
print("== provider errors")
mode("error500")
code, d = fac.api("analyze", {"source": "file", "file_id": fid, "confirm": "1"})
check(code == 503 and not d.get("ok"), f"provider 500 -> friendly error ({code} {d.get('error')})")
check(psql("select status from ai_analysis_results order by id desc limit 1") == "failed", "failed request recorded")
mode("badkey")
code, d = fac.api("analyze", {"source": "file", "file_id": fid, "confirm": "1"})
check(code == 502 and not d.get("ok") and "test-key-xyz" not in json.dumps(d), f"bad key error does not leak the key ({code} {d.get('error')})")
mode("ok")
print("FAILED:" if FAIL else "ALL PASSED", len(FAIL))
for f in FAIL: print(" -", f)
