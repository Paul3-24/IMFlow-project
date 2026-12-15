-- =====================================================================
--  IMFlow sample records (optional)
--  Load AFTER database/imflow.sql on an empty database:
--      psql -U postgres -d imflow -f database/sample_data.sql
--  or open it in pgAdmin 4 › Query Tool and press Execute (F5).
--
--  What it adds (all owned by the demo accounts, password Imflow@2026):
--   1. Module 1: Fundamentals of Programming  – approved and archived
--   2. Laboratory Manual in Data Structures   – revision required, with an
--      AI document analysis, writing suggestions, a preliminary evaluation
--      and a private AI check of the faculty's revised draft
--   3. Course Pack in Purposive Communication – resubmitted (v2) with an AI
--      revision comparison awaiting reviewer verification
--   4. Workbook in College Algebra            – submitted, awaiting IMDC check
--   5. Learning Guide in Ethics               – draft
--   plus chatbot conversations, an AI workflow-insights briefing,
--   notifications and the activity log.
--  The DOCX files are in storage/uploads/samples/ (checksums match).
--  The AI records were produced by the offline demo provider.
-- =====================================================================
BEGIN;
SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Data for Name: activity_logs; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.activity_logs VALUES (1, 4, 'auth.login', 'user', 4, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.35095+00');
INSERT INTO public.activity_logs VALUES (2, 3, 'auth.login', 'user', 3, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.457412+00');
INSERT INTO public.activity_logs VALUES (3, 1, 'auth.login', 'user', 1, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.561467+00');
INSERT INTO public.activity_logs VALUES (4, 2, 'auth.login', 'user', 2, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.672195+00');
INSERT INTO public.activity_logs VALUES (5, 4, 'submission.created', 'submission', 1, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.902715+00');
INSERT INTO public.activity_logs VALUES (6, 4, 'submission.status', 'submission', 1, '{"to": "submitted", "from": "draft"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.909362+00');
INSERT INTO public.activity_logs VALUES (7, 4, 'submission.submitted', 'submission', 1, '{"ref": "IM-2026-0001"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.909362+00');
INSERT INTO public.activity_logs VALUES (8, 2, 'submission.status', 'submission', 1, '{"to": "initial_checking", "from": "submitted"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:08.992461+00');
INSERT INTO public.activity_logs VALUES (9, 2, 'submission.status', 'submission', 1, '{"to": "awaiting_assignment", "from": "initial_checking"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.045347+00');
INSERT INTO public.activity_logs VALUES (10, 1, 'submission.status', 'submission', 1, '{"to": "under_review", "from": "awaiting_assignment"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.098506+00');
INSERT INTO public.activity_logs VALUES (11, 1, 'assignment.created', 'submission', 1, '{"reviewer_id": 1, "assignment_id": 1}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.098506+00');
INSERT INTO public.activity_logs VALUES (12, 3, 'review.submitted', 'submission', 1, '{"review_id": 1, "recommendation": "approve"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.185007+00');
INSERT INTO public.activity_logs VALUES (13, 1, 'submission.status', 'submission', 1, '{"to": "approved", "from": "under_review"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.242499+00');
INSERT INTO public.activity_logs VALUES (14, 1, 'approval.decided', 'submission', 1, '{"decision": "approved"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.242499+00');
INSERT INTO public.activity_logs VALUES (15, 1, 'submission.status', 'submission', 1, '{"to": "archived", "from": "approved"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.30172+00');
INSERT INTO public.activity_logs VALUES (16, 1, 'archive.created', 'submission', 1, '{"code": "IMDC-CCIS-2627-0001", "visibility": "campus"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.30172+00');
INSERT INTO public.activity_logs VALUES (17, 4, 'submission.created', 'submission', 2, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.399159+00');
INSERT INTO public.activity_logs VALUES (18, 4, 'submission.status', 'submission', 2, '{"to": "submitted", "from": "draft"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.404734+00');
INSERT INTO public.activity_logs VALUES (19, 4, 'submission.submitted', 'submission', 2, '{"ref": "IM-2026-0002"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.404734+00');
INSERT INTO public.activity_logs VALUES (20, 4, 'ai.document_analysis', 'ai_analysis', 1, '{"source": "laboratory-manual-in-data-structures.docx (v1)", "provider": "mock"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.494099+00');
INSERT INTO public.activity_logs VALUES (21, 4, 'ai.writing_assistant', 'ai_analysis', 2, '{"source": "laboratory-manual-in-data-structures.docx (v1)", "provider": "mock"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.512747+00');
INSERT INTO public.activity_logs VALUES (22, 2, 'submission.status', 'submission', 2, '{"to": "initial_checking", "from": "submitted"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.552369+00');
INSERT INTO public.activity_logs VALUES (23, 2, 'submission.status', 'submission', 2, '{"to": "awaiting_assignment", "from": "initial_checking"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.605685+00');
INSERT INTO public.activity_logs VALUES (24, 1, 'submission.status', 'submission', 2, '{"to": "under_review", "from": "awaiting_assignment"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.661656+00');
INSERT INTO public.activity_logs VALUES (25, 1, 'assignment.created', 'submission', 2, '{"reviewer_id": 1, "assignment_id": 2}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.661656+00');
INSERT INTO public.activity_logs VALUES (26, 3, 'ai.preliminary_evaluation', 'ai_analysis', 3, '{"source": "laboratory-manual-in-data-structures.docx (v1)", "provider": "mock"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.729605+00');
INSERT INTO public.activity_logs VALUES (27, 3, 'review.submitted', 'submission', 2, '{"review_id": 2, "recommendation": "major_revisions"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.802665+00');
INSERT INTO public.activity_logs VALUES (28, 3, 'submission.status', 'submission', 2, '{"to": "revision_required", "from": "under_review"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.802665+00');
INSERT INTO public.activity_logs VALUES (29, 4, 'ai.revision_comparison', 'submission', 2, '{"comparison_id": 1}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.858327+00');
INSERT INTO public.activity_logs VALUES (30, 4, 'submission.created', 'submission', 3, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.964134+00');
INSERT INTO public.activity_logs VALUES (31, 4, 'submission.status', 'submission', 3, '{"to": "submitted", "from": "draft"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.969625+00');
INSERT INTO public.activity_logs VALUES (32, 4, 'submission.submitted', 'submission', 3, '{"ref": "IM-2026-0003"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:09.969625+00');
INSERT INTO public.activity_logs VALUES (33, 2, 'submission.status', 'submission', 3, '{"to": "initial_checking", "from": "submitted"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.051567+00');
INSERT INTO public.activity_logs VALUES (34, 2, 'submission.status', 'submission', 3, '{"to": "awaiting_assignment", "from": "initial_checking"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.103834+00');
INSERT INTO public.activity_logs VALUES (35, 1, 'submission.status', 'submission', 3, '{"to": "under_review", "from": "awaiting_assignment"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.158124+00');
INSERT INTO public.activity_logs VALUES (36, 1, 'assignment.created', 'submission', 3, '{"reviewer_id": 1, "assignment_id": 3}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.158124+00');
INSERT INTO public.activity_logs VALUES (37, 3, 'review.submitted', 'submission', 3, '{"review_id": 3, "recommendation": "minor_revisions"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.244946+00');
INSERT INTO public.activity_logs VALUES (38, 3, 'submission.status', 'submission', 3, '{"to": "revision_required", "from": "under_review"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.244946+00');
INSERT INTO public.activity_logs VALUES (39, 4, 'submission.status', 'submission', 3, '{"to": "resubmitted", "from": "revision_required"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.312929+00');
INSERT INTO public.activity_logs VALUES (40, 4, 'submission.resubmitted', 'submission', 3, '{"version": 2}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.312929+00');
INSERT INTO public.activity_logs VALUES (41, 3, 'ai.revision_comparison', 'submission', 3, '{"comparison_id": 2}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.349181+00');
INSERT INTO public.activity_logs VALUES (42, 4, 'submission.created', 'submission', 4, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.430956+00');
INSERT INTO public.activity_logs VALUES (43, 4, 'submission.status', 'submission', 4, '{"to": "submitted", "from": "draft"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.436687+00');
INSERT INTO public.activity_logs VALUES (44, 4, 'submission.submitted', 'submission', 4, '{"ref": "IM-2026-0004"}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.436687+00');
INSERT INTO public.activity_logs VALUES (45, 4, 'submission.created', 'submission', 5, NULL, '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.55621+00');
INSERT INTO public.activity_logs VALUES (46, 1, 'ai.workflow_insights', 'ai_analysis', 4, '{"days": 90}', '127.0.0.1', 'Mozilla/5.0 (IMFlow sample data)', '2026-12-13 08:44:10.679574+00');


--
-- Data for Name: instructional_materials; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.instructional_materials VALUES (1, 4, 3, 1, 'Module 1: Fundamentals of Programming', 'Introductory module on algorithms, pseudocode and program tracing for first-year IT students.', 'CC 101', 'Introduction to Computing', '2026-2027', '1st Semester', '2026-12-13 08:44:08.902715+00', '2026-12-13 08:44:08.902715+00');
INSERT INTO public.instructional_materials VALUES (2, 4, 3, 2, 'Laboratory Manual in Data Structures', 'Laboratory exercises on arrays, linked lists, stacks and queues.', 'CC 103', 'Data Structures and Algorithms', '2026-2027', '1st Semester', '2026-12-13 08:44:09.399159+00', '2026-12-13 08:44:09.399159+00');
INSERT INTO public.instructional_materials VALUES (3, 4, 3, 1, 'Course Pack in Purposive Communication', 'Course pack covering communication processes, principles and ethics.', 'GE 105', 'Purposive Communication', '2026-2027', '1st Semester', '2026-12-13 08:44:09.964134+00', '2026-12-13 08:44:09.964134+00');
INSERT INTO public.instructional_materials VALUES (4, 4, 3, 3, 'Workbook in College Algebra', 'Practice workbook on polynomials, factoring and rational expressions.', 'MATH 101', 'College Algebra', '2026-2027', '2nd Semester', '2026-12-13 08:44:10.430956+00', '2026-12-13 08:44:10.430956+00');
INSERT INTO public.instructional_materials VALUES (5, 4, 3, 1, 'Learning Guide in Ethics', 'Learning guide on moral frameworks for general education.', 'GE 108', 'Ethics', '2026-2027', '2nd Semester', '2026-12-13 08:44:10.55621+00', '2026-12-13 08:44:10.55621+00');


--
-- Data for Name: submissions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.submissions VALUES (1, 1, 'IM-2026-0001', 'archived', 1, '2026-12-13 08:44:08.909362+00', 2, '2026-12-13 08:44:09.045347+00', 'All required files are present.', 'approved', '2026-12-13 08:44:08.902715+00', '2026-12-13 08:44:09.30172+00');
INSERT INTO public.submissions VALUES (2, 2, 'IM-2026-0002', 'revision_required', 1, '2026-12-13 08:44:09.404734+00', 2, '2026-12-13 08:44:09.605685+00', 'All required files are present.', NULL, '2026-12-13 08:44:09.399159+00', '2026-12-13 08:44:09.802665+00');
INSERT INTO public.submissions VALUES (3, 3, 'IM-2026-0003', 'resubmitted', 2, '2026-12-13 08:44:09.969625+00', 2, '2026-12-13 08:44:10.103834+00', 'All required files are present.', NULL, '2026-12-13 08:44:09.964134+00', '2026-12-13 08:44:10.312929+00');
INSERT INTO public.submissions VALUES (4, 4, 'IM-2026-0004', 'submitted', 1, '2026-12-13 08:44:10.436687+00', NULL, NULL, NULL, NULL, '2026-12-13 08:44:10.430956+00', '2026-12-13 08:44:10.436687+00');
INSERT INTO public.submissions VALUES (5, 5, 'IM-2026-0005', 'draft', 1, NULL, NULL, NULL, NULL, NULL, '2026-12-13 08:44:10.55621+00', '2026-12-13 08:44:10.55621+00');


--
-- Data for Name: revisions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.revisions VALUES (1, 1, 1, 'Original submission', 'final', 4, '2026-12-13 08:44:08.909362+00');
INSERT INTO public.revisions VALUES (2, 2, 1, 'Original submission', 'current', 4, '2026-12-13 08:44:09.404734+00');
INSERT INTO public.revisions VALUES (3, 3, 1, 'Original submission', 'superseded', 4, '2026-12-13 08:44:09.969625+00');
INSERT INTO public.revisions VALUES (4, 3, 2, 'Added the reference list and a rubric for the reflection paper.', 'current', 4, '2026-12-13 08:44:10.312929+00');
INSERT INTO public.revisions VALUES (5, 4, 1, 'Original submission', 'current', 4, '2026-12-13 08:44:10.436687+00');
INSERT INTO public.revisions VALUES (6, 5, 1, 'Original submission', 'current', 4, '2026-12-13 08:44:10.55621+00');


--
-- Data for Name: reviewer_assignments; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.reviewer_assignments VALUES (1, 1, 1, 1, 1, 'completed', '2026-12-27', 'Check alignment with the CC 101 syllabus.', '2026-12-13 08:44:09.098506+00', '2026-12-13 08:44:09.185007+00');
INSERT INTO public.reviewer_assignments VALUES (2, 2, 2, 1, 1, 'completed', '2026-12-27', NULL, '2026-12-13 08:44:09.661656+00', '2026-12-13 08:44:09.802665+00');
INSERT INTO public.reviewer_assignments VALUES (3, 3, 3, 1, 1, 'completed', '2026-12-27', NULL, '2026-12-13 08:44:10.158124+00', '2026-12-13 08:44:10.244946+00');


--
-- Data for Name: submission_files; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.submission_files VALUES (1, 1, 'main', 'module-1-fundamentals-of-programming.docx', 'samples/a063852ef4a0b186fb01bfb59066db18.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 37119, 'd87f51dafd8193af97e2f7d8e80f4ba8e1ae0a9d59b39363d235f04409154122', 4, '2026-12-13 08:44:08.902715+00');
INSERT INTO public.submission_files VALUES (2, 2, 'main', 'laboratory-manual-in-data-structures.docx', 'samples/ff0851b39f0485f68db7acc31d96aacc.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 36903, '7245e464c2abe495a5fcae500e9d4edbfc61646a5b8b40d1bc9c4a9e112bfb94', 4, '2026-12-13 08:44:09.399159+00');
INSERT INTO public.submission_files VALUES (3, 3, 'main', 'course-pack-in-purposive-communication.docx', 'samples/1a16777908598681010375e3bd3714ce.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 36875, '75daf0697a29185d3488301b3ba8f39ac1a33abe026d2b9cbe4ef070ac9e91ba', 4, '2026-12-13 08:44:09.964134+00');
INSERT INTO public.submission_files VALUES (4, 4, 'main', 'course-pack-v2.docx', 'samples/0ca5b35a041440664b270a51ccb7d890.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 36972, 'de7e3bfe8eeadf43a112345813213741c414350a403513e83a3dec59826423ab', 4, '2026-12-13 08:44:10.312929+00');
INSERT INTO public.submission_files VALUES (5, 5, 'main', 'workbook-in-college-algebra.docx', 'samples/bbaf6bfa0d1cd898995cf64c31f8010f.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 36731, '92c84accb4b526706656e002896cc6ce2fe9680da0536f7638dd841a58b03dc0', 4, '2026-12-13 08:44:10.430956+00');
INSERT INTO public.submission_files VALUES (6, 6, 'main', 'learning-guide-in-ethics.docx', 'samples/96bb7e96508d5cbd7789aefc14038253.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 36664, '33f0f89f9887ef5c9c02e8ec3ee1a0def70febe92932a39fe894cc0642685a44', 4, '2026-12-13 08:44:10.55621+00');


--
-- Data for Name: ai_analysis_results; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.ai_analysis_results VALUES (1, '62847f7a-f645-4e57-a481-f39738b763d4', 4, 'document_analysis', 2, 2, 2, NULL, 'laboratory-manual-in-data-structures.docx (v1)', '7245e464c2abe495a5fcae500e9d4edbfc61646a5b8b40d1bc9c4a9e112bfb94', 566, 566, false, 'mock', 'imflow-rules-1', 'completed', 'This laboratory manual ("Laboratory Manual in Data Structures") has about 86 words in 8 paragraphs and 3 detected headings. It opens with: "This manual contains laboratory exercises for Data Structures and Algorithms."', '{"summary": "This laboratory manual (\"Laboratory Manual in Data Structures\") has about 86 words in 8 paragraphs and 3 detected headings. It opens with: \"This manual contains laboratory exercises for Data Structures and Algorithms.\"", "truncated": false, "key_topics": ["Laboratory Manual in Data Structures", "Laboratory 1: Arrays", "Laboratory 2: Linked Lists"], "organization": {"issues": [], "strengths": ["Headings separate the main parts."], "assessment": "The document is divided into headed parts."}, "sections_found": [{"section": "Learning activities", "location": "P2"}], "inconsistencies": [], "paragraph_count": 8, "recommendations": [{"priority": "high", "rationale": "No part of the text mentions objective, intended learning outcome, learning outcome.", "recommendation": "Add a learning objectives section."}, {"priority": "medium", "rationale": "No part of the text mentions introduction, overview, rationale.", "recommendation": "Add a introduction or overview section."}, {"priority": "medium", "rationale": "No part of the text mentions lesson, chapter, module.", "recommendation": "Add a lesson content section."}, {"priority": "high", "rationale": "No part of the text mentions assessment, quiz, test.", "recommendation": "Add a assessment section."}, {"priority": "medium", "rationale": "No part of the text mentions answer key, rubric, scoring guide.", "recommendation": "Add a answer key or rubric section."}, {"priority": "medium", "rationale": "No part of the text mentions summary, conclusion, key points.", "recommendation": "Add a summary section."}, {"priority": "high", "rationale": "No part of the text mentions reference, bibliography, works cited.", "recommendation": "Add a references section."}, {"priority": "medium", "rationale": "Shorter, specific sentences are easier for learners to follow.", "recommendation": "Simplify long or vague passages (see \"Unclear explanations\")."}], "missing_sections": [{"reason": "No part of the text mentions objective, intended learning outcome, learning outcome.", "section": "Learning objectives", "severity": "high"}, {"reason": "No part of the text mentions introduction, overview, rationale.", "section": "Introduction or overview", "severity": "medium"}, {"reason": "No part of the text mentions lesson, chapter, module.", "section": "Lesson content", "severity": "medium"}, {"reason": "No part of the text mentions assessment, quiz, test.", "section": "Assessment", "severity": "high"}, {"reason": "No part of the text mentions answer key, rubric, scoring guide.", "section": "Answer key or rubric", "severity": "medium"}, {"reason": "No part of the text mentions summary, conclusion, key points.", "section": "Summary", "severity": "medium"}, {"reason": "No part of the text mentions reference, bibliography, works cited.", "section": "References", "severity": "high"}], "unclear_explanations": [{"issue": "\"etc.\" is vague. Name the specific items or examples you mean.", "excerpt": "etc.", "location": "P4", "suggestion": "Rewrite this part in shorter, more specific sentences."}]}', '{"extraction": "docx", "redactions": {"id": 0, "email": 0, "phone": 0}}', NULL, NULL, 0, NULL, '2026-12-13 08:44:09.493097+00', '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_analysis_results VALUES (2, '6dcd9597-d8cc-4a18-a2b5-b015c4a589d5', 4, 'writing_assistant', 2, 2, 2, NULL, 'laboratory-manual-in-data-structures.docx (v1)', '7245e464c2abe495a5fcae500e9d4edbfc61646a5b8b40d1bc9c4a9e112bfb94', 566, 566, false, 'mock', 'imflow-rules-1', 'completed', 'Rule-based check for common spelling errors, repeated words, subject–verb agreement, long sentences, vague words and passive voice.', '{"overview": "Rule-based check for common spelling errors, repeated words, subject–verb agreement, long sentences, vague words and passive voice.", "truncated": false, "paragraphs": ["## Laboratory Manual in Data Structures", "This manual contains laboratory exercises for Data Structures and Algorithms.", "## Laboratory 1: Arrays", "An array store elements of the same type in contiguous memory. Students will implement insertion and deletion on an array, etc.", "Procedure: Create an array of ten integers, insert a value at position 3 and display the result.", "## Laboratory 2: Linked Lists", "A linked list is made of nodes. Each node have data and a pointer to the next node.", "Procedure: Implement a singly linked list with insert-at-head and display operations."], "unverifiable_dropped": 0}', '{"focus": "all", "extraction": "docx", "redactions": {"id": 0, "email": 0, "phone": 0}}', NULL, NULL, 0, NULL, '2026-12-13 08:44:09.511957+00', '2026-12-13 08:44:09.513179+00');
INSERT INTO public.ai_analysis_results VALUES (3, '65755035-df09-42d3-bea2-37fd4d48f980', 3, 'preliminary_evaluation', 2, 2, 2, 2, 'laboratory-manual-in-data-structures.docx (v1)', '7245e464c2abe495a5fcae500e9d4edbfc61646a5b8b40d1bc9c4a9e112bfb94', 566, 566, false, 'mock', 'imflow-rules-1', 'completed', 'Offline rule-based pre-check of 8 paragraphs. Use it as a checklist only; the reviewer must read the material and judge every criterion.', '{"notice": "Suggested scores are advisory. They are never copied into the review; the reviewer chooses every official score.", "criteria": [{"name": "Content accuracy", "max_score": 5, "strengths": [], "weaknesses": [{"issue": "The offline demo provider cannot judge this criterion.", "location": "—", "explanation": "Connect a real AI provider, or judge it yourself."}], "criterion_id": 1, "suggested_score": 4}, {"name": "Clarity of explanations", "max_score": 5, "strengths": [], "weaknesses": [{"issue": "The offline demo provider cannot judge this criterion.", "location": "—", "explanation": "Connect a real AI provider, or judge it yourself."}], "criterion_id": 2, "suggested_score": 4}, {"name": "Organization and structure", "max_score": 5, "strengths": ["3 headings structure the document."], "weaknesses": [], "criterion_id": 3, "suggested_score": 4}, {"name": "Learning objectives", "max_score": 5, "strengths": [], "weaknesses": [{"issue": "No stated learning objectives were found.", "location": "Whole document", "explanation": "Objectives guide content and assessment."}], "criterion_id": 4, "suggested_score": 2}, {"name": "Instructional relevance", "max_score": 5, "strengths": [], "weaknesses": [{"issue": "Activities or assessments are missing.", "location": "Lessons", "explanation": "Practice and assessment show how objectives are met."}], "criterion_id": 5, "suggested_score": 3}, {"name": "Grammar and readability", "max_score": 5, "strengths": [], "weaknesses": [{"issue": "\"etc.\" is vague. Name the specific items or examples you mean.", "location": "P4", "explanation": "Excerpt: etc."}], "criterion_id": 6, "suggested_score": 5}, {"name": "References and supporting resources", "max_score": 5, "strengths": [], "weaknesses": [{"issue": "No reference list was found.", "location": "End of document", "explanation": "Sources should be cited and listed."}], "criterion_id": 7, "suggested_score": 2}], "truncated": false, "overall_summary": "Offline rule-based pre-check of 8 paragraphs. Use it as a checklist only; the reviewer must read the material and judge every criterion.", "sections_needing_improvement": []}', '{"criteria": ["content_accuracy", "clarity", "organization", "learning_objectives", "instructional_relevance", "grammar_readability", "references"], "extraction": "docx", "redactions": {"id": 0, "email": 0, "phone": 0}}', NULL, NULL, 0, NULL, '2026-12-13 08:44:09.728641+00', '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_analysis_results VALUES (4, '9fd72737-cad6-4c9c-9609-74bf99fa3b6f', 1, 'workflow_insights', NULL, NULL, NULL, NULL, 'Workflow records, last 90 days', NULL, 0, 2893, false, 'mock', 'imflow-rules-1', 'completed', 'IMFlow holds 5 submissions; 2 are waiting for IMDC action.', '{"facts": {"monthly": [{"month": "Jul 2026", "approved": 0, "archived": 0, "submitted": 0, "reviews_completed": 0, "revision_requests": 0}, {"month": "Aug 2026", "approved": 0, "archived": 0, "submitted": 0, "reviews_completed": 0, "revision_requests": 0}, {"month": "Sep 2026", "approved": 0, "archived": 0, "submitted": 0, "reviews_completed": 0, "revision_requests": 0}, {"month": "Oct 2026", "approved": 0, "archived": 0, "submitted": 0, "reviews_completed": 0, "revision_requests": 0}, {"month": "Nov 2026", "approved": 0, "archived": 0, "submitted": 0, "reviews_completed": 0, "revision_requests": 0}, {"month": "Dec 2026", "approved": 1, "archived": 1, "submitted": 4, "reviews_completed": 3, "revision_requests": 2}], "pending": [{"title": "Laboratory Manual in Data Structures", "status": "revision_required", "department": "CCIS", "days_waiting": 0, "reference_no": "IM-2026-0002"}, {"title": "Course Pack in Purposive Communication", "status": "resubmitted", "department": "CCIS", "days_waiting": 0, "reference_no": "IM-2026-0003"}, {"title": "Workbook in College Algebra", "status": "submitted", "department": "CCIS", "days_waiting": 0, "reference_no": "IM-2026-0004"}], "decisions": {"Approved": 1}, "period_days": 90, "generated_at": "2026-12-13T16:44:10+08:00", "status_counts": {"draft": 1, "archived": 1, "submitted": 1, "resubmitted": 1, "revision_required": 1}, "weak_criteria": [{"name": "Clarity of explanations", "scores": 3, "avg_percent": 80}, {"name": "Content accuracy", "scores": 3, "avg_percent": 80}, {"name": "Grammar and readability", "scores": 3, "avg_percent": 80}, {"name": "Instructional relevance", "scores": 3, "avg_percent": 80}, {"name": "Learning objectives", "scores": 3, "avg_percent": 80}, {"name": "Organization and structure", "scores": 3, "avg_percent": 80}, {"name": "References and supporting resources", "scores": 3, "avg_percent": 80}], "overdue_reviews": [], "stage_durations": [{"label": "Approved", "stage": "approved", "avg_days": 0, "transitions": 1, "currently_in_stage": 0}, {"label": "Awaiting Reviewer Assignment", "stage": "awaiting_assignment", "avg_days": 0, "transitions": 3, "currently_in_stage": 0}, {"label": "Under Initial Checking", "stage": "initial_checking", "avg_days": 0, "transitions": 3, "currently_in_stage": 0}, {"label": "Resubmitted", "stage": "resubmitted", "avg_days": 0, "transitions": 1, "currently_in_stage": 1}, {"label": "Revision Required", "stage": "revision_required", "avg_days": 0, "transitions": 2, "currently_in_stage": 1}, {"label": "Submitted", "stage": "submitted", "avg_days": 0, "transitions": 4, "currently_in_stage": 1}, {"label": "Under Review", "stage": "under_review", "avg_days": 0, "transitions": 3, "currently_in_stage": 0}], "revision_reviews": [{"text": "Add a reference list.\nAdd a rubric for the reflection paper.", "review_id": 3, "recommendation": "minor_revisions"}, {"text": "Add learning objectives for each laboratory.\nState the expected output of every procedure.\nAdd a grading rubric and references.\nFix grammar errors such as ''An array store'' and ''Each node have''.", "review_id": 2, "recommendation": "major_revisions"}], "total_submissions": 5, "ai_issue_categories": [{"n": 7, "category": "missing_section"}, {"n": 1, "category": "ambiguity"}, {"n": 1, "category": "unclear"}]}, "summary": ["This briefing was written by the offline demo provider from the statistics on this page.", "The slowest stage in the last 90 days was Approved (average 0 days)."], "headline": "IMFlow holds 5 submissions; 2 are waiting for IMDC action.", "bottlenecks": [{"stage": "Approved", "observation": "Average 0 days; 0 currently in this stage."}, {"stage": "Awaiting Reviewer Assignment", "observation": "Average 0 days; 0 currently in this stage."}, {"stage": "Under Initial Checking", "observation": "Average 0 days; 0 currently in this stage."}], "number_check": {"checked": 4, "unmatched": []}, "document_issues": "The most frequent AI-detected issue category is \"missing_section\".", "pending_summary": "2 submission(s) are waiting for a completeness check or reviewer assignment, and 0 are under review.", "recommendations": ["Keep reviewer due dates realistic."], "revision_themes": [{"count": 2, "theme": "References and citations", "example": "", "review_ids": [3, 2]}, {"count": 1, "theme": "Learning objectives need work", "example": "", "review_ids": [2]}, {"count": 1, "theme": "Grammar and proofreading", "example": "", "review_ids": [2]}], "monthly_activity": "See the monthly table for submissions, reviews and approvals."}', '{"days": 90, "review_texts_sent": true}', NULL, NULL, 0, NULL, '2026-12-13 08:44:10.678825+00', '2026-12-13 08:44:10.680068+00');


--
-- Data for Name: ai_chat_history; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.ai_chat_history VALUES (1, 4, '732d9f21-0205-405a-b89b-2489fc797b79', 'user', 'How do I submit an instructional material?', '[]', NULL, NULL, false, NULL, NULL, NULL, NULL, '2026-12-13 08:44:10.615704+00');
INSERT INTO public.ai_chat_history VALUES (2, 4, '732d9f21-0205-405a-b89b-2489fc797b79', 'assistant', 'Fill in the material title, description, material type, course code and title, department, academic year and semester. You can save a draft and submit later. When you press Submit, IMFlow gives the material a reference number, sets its status to Submitted and notifies IMDC staff. [S1]', '[{"id": 1, "title": "How to submit an instructional material"}, {"id": 4, "title": "The review process step by step"}, {"id": 3, "title": "What the workflow statuses mean"}, {"id": 7, "title": "Evaluation criteria used by reviewers"}]', 'mock', 'imflow-rules-1', false, NULL, NULL, 0, NULL, '2026-12-13 08:44:10.618634+00');
INSERT INTO public.ai_chat_history VALUES (3, 4, '2c3974d6-b2b0-4d50-9ce4-65fd8525ec2f', 'user', 'What is the status of my submissions?', '[]', NULL, NULL, false, NULL, NULL, NULL, NULL, '2026-12-13 08:44:10.629924+00');
INSERT INTO public.ai_chat_history VALUES (4, 4, '2c3974d6-b2b0-4d50-9ce4-65fd8525ec2f', 'assistant', 'The user''s own submissions (reviewer names are confidential and must never be revealed):
- IM-2026-0005 "Learning Guide in Ethics": status Draft, version 1
- IM-2026-0004 "Workbook in College Algebra": status Submitted, version 1
- IM-2026-0003 "Course Pack in Purposive Communication": status Resubmitted, version 2
- IM-2026-0002 "Laboratory Manual in Data Structures": status Revision Required, version 1
    Reviewer A (Major revisions): Add learning objectives for each laboratory.
State the expected output of every procedure.
Add a grading rubric and references.
Fix grammar errors such as ''An array store'' and ''Each node have''.
- IM-2026-0001 "Module 1: Fundamentals of Programming": status Archived, version 1

Draft: saved but not yet submitted. Submitted: waiting for IMDC to check completeness. Under Initial Checking: IMDC staff is checking completeness. [S1]', '[{"id": 3, "title": "What the workflow statuses mean"}, {"id": 8, "title": "Preparing a document for submission (general good practice)"}, {"id": 1, "title": "How to submit an instructional material"}, {"id": 6, "title": "How to revise and resubmit"}]', 'mock', 'imflow-rules-1', false, NULL, NULL, 0, NULL, '2026-12-13 08:44:10.633196+00');
INSERT INTO public.ai_chat_history VALUES (5, 4, 'b89eb404-82ae-4ab2-b6e7-1c51c69dfacc', 'user', 'What happens when my material needs revision?', '[]', NULL, NULL, false, NULL, NULL, NULL, NULL, '2026-12-13 08:44:10.644613+00');
INSERT INTO public.ai_chat_history VALUES (6, 4, 'b89eb404-82ae-4ab2-b6e7-1c51c69dfacc', 'assistant', 'The user''s own submissions (reviewer names are confidential and must never be revealed):
- IM-2026-0005 "Learning Guide in Ethics": status Draft, version 1
- IM-2026-0004 "Workbook in College Algebra": status Submitted, version 1
- IM-2026-0003 "Course Pack in Purposive Communication": status Resubmitted, version 2
- IM-2026-0002 "Laboratory Manual in Data Structures": status Revision Required, version 1
    Reviewer A (Major revisions): Add learning objectives for each laboratory.
State the expected output of every procedure.
Add a grading rubric and references.
Fix grammar errors such as ''An array store'' and ''Each node have''.
- IM-2026-0001 "Module 1: Fundamentals of Programming": status Archived, version 1

Sign in and choose New Submission. Fill in the material title, description, material type, course code and title, department, academic year and semester. When you press Submit, IMFlow gives the material a reference number, sets its status to Submitted and notifies IMDC staff. [S1]', '[{"id": 1, "title": "How to submit an instructional material"}, {"id": 4, "title": "The review process step by step"}, {"id": 3, "title": "What the workflow statuses mean"}, {"id": 7, "title": "Evaluation criteria used by reviewers"}]', 'mock', 'imflow-rules-1', false, NULL, NULL, 0, NULL, '2026-12-13 08:44:10.648264+00');
INSERT INTO public.ai_chat_history VALUES (7, 3, 'f0843c9d-868c-4d66-ba58-e832455060c8', 'user', 'How do I use the AI preliminary evaluation?', '[]', NULL, NULL, false, NULL, NULL, NULL, NULL, '2026-12-13 08:44:10.659226+00');
INSERT INTO public.ai_chat_history VALUES (8, 3, 'f0843c9d-868c-4d66-ba58-e832455060c8', 'assistant', 'Reviewers score materials against the active IMDC evaluation criteria configured in System Settings. The default criteria are content accuracy, clarity of explanations, organization and structure, learning objectives, instructional relevance, grammar and readability, and references and supporting resources. Each criterion has a maximum score and a weight; the overall score is the weighted average expressed out of 100. [S1]', '[{"id": 7, "title": "Evaluation criteria used by reviewers"}, {"id": 9, "title": "About the IMFlow AI Assistant"}, {"id": 10, "title": "Reviewer duties and deadlines"}, {"id": 3, "title": "What the workflow statuses mean"}]', 'mock', 'imflow-rules-1', false, NULL, NULL, 0, NULL, '2026-12-13 08:44:10.661791+00');


--
-- Data for Name: ai_revision_comparisons; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.ai_revision_comparisons VALUES (1, 2, 2, NULL, 'lab-manual-draft.docx (uploaded for analysis)', 4, 'mock', 'imflow-rules-1', 'completed', 6, 0, '6 paragraph(s) added or changed and 0 removed. 2 of 4 reviewer comment(s) look addressed by word overlap.', '{"counts": {"added": 6, "removed": 0, "comments": 4}, "summary": "6 paragraph(s) added or changed and 0 removed. 2 of 4 reviewer comment(s) look addressed by word overlap.", "change_notes": "Added objectives, rubric and references.", "comment_checks": [{"note": "Word-overlap heuristic only; read the revised text to confirm.", "source": "Reviewer A · recommended revision", "status": "addressed", "comment": "Add learning objectives for each laboratory.", "evidence": "Added or changed text shares 67% of this comment''s key words.", "comment_id": "C1"}, {"note": "Word-overlap heuristic only; read the revised text to confirm.", "source": "Reviewer A · recommended revision", "status": "partially_addressed", "comment": "State the expected output of every procedure.", "evidence": "Added or changed text shares 40% of this comment''s key words.", "comment_id": "C2"}, {"note": "Word-overlap heuristic only; read the revised text to confirm.", "source": "Reviewer A · recommended revision", "status": "addressed", "comment": "Add a grading rubric and references.", "evidence": "Added or changed text shares 100% of this comment''s key words.", "comment_id": "C3"}, {"note": "Word-overlap heuristic only; read the revised text to confirm.", "source": "Reviewer A · recommended revision", "status": "not_addressed", "comment": "Fix grammar errors such as ''An array store'' and ''Each node have''.", "evidence": "No added text relates to this comment''s key words.", "comment_id": "C4"}], "diff_truncated": false, "revision_summary": "Author''s change notes: Added objectives, rubric and references.", "significant_changes": [{"type": "added", "location": "", "description": "Learning objectives: After these laboratories, students will be able to implement arrays and linked lists and analyze their operations."}, {"type": "added", "location": "", "description": "Expected output: The list displays the inserted values from head to tail."}, {"type": "added", "location": "", "description": "## Grading rubric"}, {"type": "added", "location": "", "description": "Correctness 50%, code quality 30%, documentation 20%."}, {"type": "added", "location": "", "description": "## References"}, {"type": "added", "location": "", "description": "Weiss, M. A. (2014). Data Structures and Algorithm Analysis in C++ (4th ed.). Pearson."}], "unresolved_concerns": [{"concern": "Fix grammar errors such as ''An array store'' and ''Each node have''.", "severity": "medium", "related_comment": "C4"}]}', 'unverified', NULL, NULL, NULL, NULL, NULL, 0, NULL, '2026-12-13 08:44:09.857466+00');
INSERT INTO public.ai_revision_comparisons VALUES (2, 3, 3, 4, NULL, 3, 'mock', 'imflow-rules-1', 'completed', 3, 0, '3 paragraph(s) added or changed and 0 removed. 2 of 2 reviewer comment(s) look addressed by word overlap.', '{"counts": {"added": 3, "removed": 0, "comments": 2}, "summary": "3 paragraph(s) added or changed and 0 removed. 2 of 2 reviewer comment(s) look addressed by word overlap.", "change_notes": "Added the reference list and a rubric for the reflection paper.", "comment_checks": [{"note": "Word-overlap heuristic only; read the revised text to confirm.", "source": "Reviewer A · recommended revision", "status": "addressed", "comment": "Add a reference list.", "evidence": "Added or changed text shares 100% of this comment''s key words.", "comment_id": "C1"}, {"note": "Word-overlap heuristic only; read the revised text to confirm.", "source": "Reviewer A · recommended revision", "status": "addressed", "comment": "Add a rubric for the reflection paper.", "evidence": "Added or changed text shares 100% of this comment''s key words.", "comment_id": "C2"}], "diff_truncated": false, "revision_summary": "Author''s change notes: Added the reference list and a rubric for the reflection paper.", "significant_changes": [{"type": "added", "location": "", "description": "Rubric: Content 40%, organization 30%, language 30%."}, {"type": "added", "location": "", "description": "## References"}, {"type": "added", "location": "", "description": "Madrunio, M. R., & Martin, I. P. (2018). Purposive Communication. C&E Publishing."}], "unresolved_concerns": []}', 'unverified', NULL, NULL, NULL, NULL, NULL, 0, NULL, '2026-12-13 08:44:10.34857+00');


--
-- Data for Name: ai_suggestions; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.ai_suggestions VALUES (1, 1, NULL, 'missing_section', 'high', 'Learning objectives', NULL, NULL, NULL, 'Learning objectives: No part of the text mentions objective, intended learning outcome, learning outcome.', NULL, 'pending', NULL, NULL, NULL, 0, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (2, 1, NULL, 'missing_section', 'medium', 'Introduction or overview', NULL, NULL, NULL, 'Introduction or overview: No part of the text mentions introduction, overview, rationale.', NULL, 'pending', NULL, NULL, NULL, 1, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (3, 1, NULL, 'missing_section', 'medium', 'Lesson content', NULL, NULL, NULL, 'Lesson content: No part of the text mentions lesson, chapter, module.', NULL, 'pending', NULL, NULL, NULL, 2, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (4, 1, NULL, 'missing_section', 'high', 'Assessment', NULL, NULL, NULL, 'Assessment: No part of the text mentions assessment, quiz, test.', NULL, 'pending', NULL, NULL, NULL, 3, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (5, 1, NULL, 'missing_section', 'medium', 'Answer key or rubric', NULL, NULL, NULL, 'Answer key or rubric: No part of the text mentions answer key, rubric, scoring guide.', NULL, 'pending', NULL, NULL, NULL, 4, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (6, 1, NULL, 'missing_section', 'medium', 'Summary', NULL, NULL, NULL, 'Summary: No part of the text mentions summary, conclusion, key points.', NULL, 'pending', NULL, NULL, NULL, 5, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (7, 1, NULL, 'missing_section', 'high', 'References', NULL, NULL, NULL, 'References: No part of the text mentions reference, bibliography, works cited.', NULL, 'pending', NULL, NULL, NULL, 6, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (8, 1, NULL, 'unclear', 'medium', 'P4', NULL, 'etc.', 'Rewrite this part in shorter, more specific sentences.', '"etc." is vague. Name the specific items or examples you mean.', NULL, 'pending', NULL, NULL, NULL, 7, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (9, 1, NULL, 'recommendation', 'high', NULL, NULL, NULL, NULL, 'Add a learning objectives section. — No part of the text mentions objective, intended learning outcome, learning outcome.', NULL, 'pending', NULL, NULL, NULL, 8, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (10, 1, NULL, 'recommendation', 'medium', NULL, NULL, NULL, NULL, 'Add a introduction or overview section. — No part of the text mentions introduction, overview, rationale.', NULL, 'pending', NULL, NULL, NULL, 9, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (11, 1, NULL, 'recommendation', 'medium', NULL, NULL, NULL, NULL, 'Add a lesson content section. — No part of the text mentions lesson, chapter, module.', NULL, 'pending', NULL, NULL, NULL, 10, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (12, 1, NULL, 'recommendation', 'high', NULL, NULL, NULL, NULL, 'Add a assessment section. — No part of the text mentions assessment, quiz, test.', NULL, 'pending', NULL, NULL, NULL, 11, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (13, 1, NULL, 'recommendation', 'medium', NULL, NULL, NULL, NULL, 'Add a answer key or rubric section. — No part of the text mentions answer key, rubric, scoring guide.', NULL, 'pending', NULL, NULL, NULL, 12, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (14, 1, NULL, 'recommendation', 'medium', NULL, NULL, NULL, NULL, 'Add a summary section. — No part of the text mentions summary, conclusion, key points.', NULL, 'pending', NULL, NULL, NULL, 13, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (15, 1, NULL, 'recommendation', 'high', NULL, NULL, NULL, NULL, 'Add a references section. — No part of the text mentions reference, bibliography, works cited.', NULL, 'pending', NULL, NULL, NULL, 14, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (16, 1, NULL, 'recommendation', 'medium', NULL, NULL, NULL, NULL, 'Simplify long or vague passages (see "Unclear explanations"). — Shorter, specific sentences are easier for learners to follow.', NULL, 'pending', NULL, NULL, NULL, 15, '2026-12-13 08:44:09.494618+00');
INSERT INTO public.ai_suggestions VALUES (17, 2, NULL, 'ambiguity', 'low', 'P4', 3, 'etc.', NULL, '"etc." is vague. Name the specific items or examples you mean.', NULL, 'pending', NULL, NULL, NULL, 0, '2026-12-13 08:44:09.513179+00');
INSERT INTO public.ai_suggestions VALUES (18, 3, 1, 'criterion_feedback', 'medium', 'Content accuracy', NULL, NULL, 'Consider: The offline demo provider cannot judge this criterion.', 'Suggested remarks for Content accuracy.
Weaknesses: The offline demo provider cannot judge this criterion. (—)', 4.00, 'pending', NULL, NULL, NULL, 0, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (19, 3, 2, 'criterion_feedback', 'medium', 'Clarity of explanations', NULL, NULL, 'Consider: The offline demo provider cannot judge this criterion.', 'Suggested remarks for Clarity of explanations.
Weaknesses: The offline demo provider cannot judge this criterion. (—)', 4.00, 'pending', NULL, NULL, NULL, 1, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (20, 3, 3, 'criterion_feedback', 'low', 'Organization and structure', NULL, NULL, 'No major concerns found by the offline rules for this criterion.', 'Suggested remarks for Organization and structure.', 4.00, 'pending', NULL, NULL, NULL, 2, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (21, 3, 4, 'criterion_feedback', 'medium', 'Learning objectives', NULL, NULL, 'Consider: No stated learning objectives were found.', 'Suggested remarks for Learning objectives.
Weaknesses: No stated learning objectives were found. (Whole document)', 2.00, 'pending', NULL, NULL, NULL, 3, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (22, 3, 5, 'criterion_feedback', 'medium', 'Instructional relevance', NULL, NULL, 'Consider: Activities or assessments are missing.', 'Suggested remarks for Instructional relevance.
Weaknesses: Activities or assessments are missing. (Lessons)', 3.00, 'pending', NULL, NULL, NULL, 4, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (23, 3, 6, 'criterion_feedback', 'medium', 'Grammar and readability', NULL, NULL, 'Consider: "etc." is vague. Name the specific items or examples you mean.', 'Suggested remarks for Grammar and readability.
Weaknesses: "etc." is vague. Name the specific items or examples you mean. (P4)', 5.00, 'pending', NULL, NULL, NULL, 5, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (24, 3, 7, 'criterion_feedback', 'medium', 'References and supporting resources', NULL, NULL, 'Consider: No reference list was found.', 'Suggested remarks for References and supporting resources.
Weaknesses: No reference list was found. (End of document)', 2.00, 'pending', NULL, NULL, NULL, 6, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (25, 3, NULL, 'general_feedback', 'medium', 'Overall evaluation', NULL, NULL, 'The material does not yet state learning objectives and lacks a reference list. Main points to address: State measurable learning objectives at the start of each lesson. Add assessments aligned with the objectives, with an answer key or rubric. Add a reference list and cite sources in the text.', 'Draft overall evaluation for the review form.', NULL, 'pending', NULL, NULL, NULL, 7, '2026-12-13 08:44:09.730154+00');
INSERT INTO public.ai_suggestions VALUES (26, 3, NULL, 'recommendation', 'medium', 'Recommended revisions', NULL, NULL, '- State measurable learning objectives at the start of each lesson.
- Add assessments aligned with the objectives, with an answer key or rubric.
- Add a reference list and cite sources in the text.', 'Draft list of recommended revisions for the review form.', NULL, 'pending', NULL, NULL, NULL, 8, '2026-12-13 08:44:09.730154+00');


--
-- Data for Name: approvals; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.approvals VALUES (1, 1, 1, 'approved', 'Approved for classroom use.', 1, '2026-12-13 08:44:09.242499+00');


--
-- Data for Name: archived_materials; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.archived_materials VALUES (1, 1, 1, 'IMDC-CCIS-2627-0001', 'campus', 1, '2026-12-13 08:44:09.30172+00');


--
-- Data for Name: notifications; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.notifications VALUES (1, 4, 'submission_success', 'Submission successful', '“Module 1: Fundamentals of Programming” (IM-2026-0001) was submitted to IMDC.', '/app/submission.php?id=1', false, '2026-12-13 08:44:08.909362+00', NULL);
INSERT INTO public.notifications VALUES (2, 1, 'submission_received', 'New submission received', 'Ana Santos submitted “Module 1: Fundamentals of Programming” for checking.', '/app/submission.php?id=1', false, '2026-12-13 08:44:08.909362+00', NULL);
INSERT INTO public.notifications VALUES (3, 2, 'submission_received', 'New submission received', 'Ana Santos submitted “Module 1: Fundamentals of Programming” for checking.', '/app/submission.php?id=1', false, '2026-12-13 08:44:08.909362+00', NULL);
INSERT INTO public.notifications VALUES (4, 4, 'submission_received', 'Submission received by IMDC', 'IMDC has received “Module 1: Fundamentals of Programming” and is checking it for completeness.', '/app/submission.php?id=1', false, '2026-12-13 08:44:08.992461+00', NULL);
INSERT INTO public.notifications VALUES (5, 1, 'submission_received', 'Ready for reviewer assignment', '“Module 1: Fundamentals of Programming” passed the completeness check.', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.045347+00', NULL);
INSERT INTO public.notifications VALUES (6, 4, 'reviewer_assigned', 'Material is now under review', 'A reviewer has been assigned to “Module 1: Fundamentals of Programming” (v1).', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.098506+00', NULL);
INSERT INTO public.notifications VALUES (7, 3, 'reviewer_assigned', 'New material assigned for review', 'You were assigned to review “Module 1: Fundamentals of Programming” (v1). Due Dec 27, 2026.', '/app/review.php?assignment=1', false, '2026-12-13 08:44:09.098506+00', NULL);
INSERT INTO public.notifications VALUES (8, 1, 'review_completed', 'Review completed', 'A review of “Module 1: Fundamentals of Programming” was submitted (Approve).', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.185007+00', NULL);
INSERT INTO public.notifications VALUES (9, 2, 'review_completed', 'Review completed', 'A review of “Module 1: Fundamentals of Programming” was submitted (Approve).', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.185007+00', NULL);
INSERT INTO public.notifications VALUES (10, 4, 'review_completed', 'Review completed', 'A reviewer finished evaluating “Module 1: Fundamentals of Programming”.', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.185007+00', NULL);
INSERT INTO public.notifications VALUES (11, 1, 'review_completed', 'Ready for final decision', 'All reviews for “Module 1: Fundamentals of Programming” are in. A final decision is needed.', '/app/approvals.php', false, '2026-12-13 08:44:09.185007+00', NULL);
INSERT INTO public.notifications VALUES (12, 4, 'material_approved', 'Material approved', 'Congratulations! “Module 1: Fundamentals of Programming” has been approved.', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.242499+00', NULL);
INSERT INTO public.notifications VALUES (13, 4, 'material_archived', 'Material archived', '“Module 1: Fundamentals of Programming” is now in the IM archive as IMDC-CCIS-2627-0001.', '/app/submission.php?id=1', false, '2026-12-13 08:44:09.30172+00', NULL);
INSERT INTO public.notifications VALUES (14, 4, 'submission_success', 'Submission successful', '“Laboratory Manual in Data Structures” (IM-2026-0002) was submitted to IMDC.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.404734+00', NULL);
INSERT INTO public.notifications VALUES (15, 1, 'submission_received', 'New submission received', 'Ana Santos submitted “Laboratory Manual in Data Structures” for checking.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.404734+00', NULL);
INSERT INTO public.notifications VALUES (16, 2, 'submission_received', 'New submission received', 'Ana Santos submitted “Laboratory Manual in Data Structures” for checking.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.404734+00', NULL);
INSERT INTO public.notifications VALUES (17, 4, 'submission_received', 'Submission received by IMDC', 'IMDC has received “Laboratory Manual in Data Structures” and is checking it for completeness.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.552369+00', NULL);
INSERT INTO public.notifications VALUES (18, 1, 'submission_received', 'Ready for reviewer assignment', '“Laboratory Manual in Data Structures” passed the completeness check.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.605685+00', NULL);
INSERT INTO public.notifications VALUES (19, 4, 'reviewer_assigned', 'Material is now under review', 'A reviewer has been assigned to “Laboratory Manual in Data Structures” (v1).', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.661656+00', NULL);
INSERT INTO public.notifications VALUES (20, 3, 'reviewer_assigned', 'New material assigned for review', 'You were assigned to review “Laboratory Manual in Data Structures” (v1). Due Dec 27, 2026.', '/app/review.php?assignment=2', false, '2026-12-13 08:44:09.661656+00', NULL);
INSERT INTO public.notifications VALUES (21, 1, 'review_completed', 'Review completed', 'A review of “Laboratory Manual in Data Structures” was submitted (Major revisions).', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.802665+00', NULL);
INSERT INTO public.notifications VALUES (22, 2, 'review_completed', 'Review completed', 'A review of “Laboratory Manual in Data Structures” was submitted (Major revisions).', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.802665+00', NULL);
INSERT INTO public.notifications VALUES (23, 4, 'review_completed', 'Review completed', 'A reviewer finished evaluating “Laboratory Manual in Data Structures”.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.802665+00', NULL);
INSERT INTO public.notifications VALUES (24, 4, 'revision_requested', 'Revision requested', 'Reviewers requested revisions to “Laboratory Manual in Data Structures”. Read the feedback and upload a revised version.', '/app/submission.php?id=2', false, '2026-12-13 08:44:09.802665+00', NULL);
INSERT INTO public.notifications VALUES (25, 4, 'submission_success', 'Submission successful', '“Course Pack in Purposive Communication” (IM-2026-0003) was submitted to IMDC.', '/app/submission.php?id=3', false, '2026-12-13 08:44:09.969625+00', NULL);
INSERT INTO public.notifications VALUES (26, 1, 'submission_received', 'New submission received', 'Ana Santos submitted “Course Pack in Purposive Communication” for checking.', '/app/submission.php?id=3', false, '2026-12-13 08:44:09.969625+00', NULL);
INSERT INTO public.notifications VALUES (27, 2, 'submission_received', 'New submission received', 'Ana Santos submitted “Course Pack in Purposive Communication” for checking.', '/app/submission.php?id=3', false, '2026-12-13 08:44:09.969625+00', NULL);
INSERT INTO public.notifications VALUES (28, 4, 'submission_received', 'Submission received by IMDC', 'IMDC has received “Course Pack in Purposive Communication” and is checking it for completeness.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.051567+00', NULL);
INSERT INTO public.notifications VALUES (29, 1, 'submission_received', 'Ready for reviewer assignment', '“Course Pack in Purposive Communication” passed the completeness check.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.103834+00', NULL);
INSERT INTO public.notifications VALUES (30, 4, 'reviewer_assigned', 'Material is now under review', 'A reviewer has been assigned to “Course Pack in Purposive Communication” (v1).', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.158124+00', NULL);
INSERT INTO public.notifications VALUES (31, 3, 'reviewer_assigned', 'New material assigned for review', 'You were assigned to review “Course Pack in Purposive Communication” (v1). Due Dec 27, 2026.', '/app/review.php?assignment=3', false, '2026-12-13 08:44:10.158124+00', NULL);
INSERT INTO public.notifications VALUES (32, 1, 'review_completed', 'Review completed', 'A review of “Course Pack in Purposive Communication” was submitted (Minor revisions).', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.244946+00', NULL);
INSERT INTO public.notifications VALUES (33, 2, 'review_completed', 'Review completed', 'A review of “Course Pack in Purposive Communication” was submitted (Minor revisions).', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.244946+00', NULL);
INSERT INTO public.notifications VALUES (34, 4, 'review_completed', 'Review completed', 'A reviewer finished evaluating “Course Pack in Purposive Communication”.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.244946+00', NULL);
INSERT INTO public.notifications VALUES (35, 4, 'revision_requested', 'Revision requested', 'Reviewers requested revisions to “Course Pack in Purposive Communication”. Read the feedback and upload a revised version.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.244946+00', NULL);
INSERT INTO public.notifications VALUES (36, 4, 'submission_success', 'Revision submitted', 'Version 2 of “Course Pack in Purposive Communication” was submitted to IMDC.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.312929+00', NULL);
INSERT INTO public.notifications VALUES (37, 1, 'submission_received', 'Revised version received', 'Ana Santos uploaded v2 of “Course Pack in Purposive Communication”.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.312929+00', NULL);
INSERT INTO public.notifications VALUES (38, 2, 'submission_received', 'Revised version received', 'Ana Santos uploaded v2 of “Course Pack in Purposive Communication”.', '/app/submission.php?id=3', false, '2026-12-13 08:44:10.312929+00', NULL);
INSERT INTO public.notifications VALUES (39, 3, 'submission_received', 'Material you reviewed was revised', '“Course Pack in Purposive Communication” now has version 2. IMDC may ask you to re-review it.', NULL, false, '2026-12-13 08:44:10.312929+00', NULL);
INSERT INTO public.notifications VALUES (40, 4, 'submission_success', 'Submission successful', '“Workbook in College Algebra” (IM-2026-0004) was submitted to IMDC.', '/app/submission.php?id=4', false, '2026-12-13 08:44:10.436687+00', NULL);
INSERT INTO public.notifications VALUES (41, 1, 'submission_received', 'New submission received', 'Ana Santos submitted “Workbook in College Algebra” for checking.', '/app/submission.php?id=4', false, '2026-12-13 08:44:10.436687+00', NULL);
INSERT INTO public.notifications VALUES (42, 2, 'submission_received', 'New submission received', 'Ana Santos submitted “Workbook in College Algebra” for checking.', '/app/submission.php?id=4', false, '2026-12-13 08:44:10.436687+00', NULL);


--
-- Data for Name: reviews; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.reviews VALUES (1, 1, 1, 1, 1, true, 'approve', 100.00, 'Well organized module with clear objectives, worked examples and an assessment aligned to the objectives.', 'Consider adding one more practice exercise on tracing.', 'submitted', '2026-12-13 08:44:09.185007+00', '2026-12-13 08:44:09.185007+00', '2026-12-13 08:44:09.185007+00');
INSERT INTO public.reviews VALUES (2, 2, 2, 2, 1, true, 'major_revisions', 60.00, 'The exercises are relevant but the manual lacks learning objectives, expected outputs and an assessment rubric.', 'Add learning objectives for each laboratory.
State the expected output of every procedure.
Add a grading rubric and references.
Fix grammar errors such as ''An array store'' and ''Each node have''.', 'submitted', '2026-12-13 08:44:09.802665+00', '2026-12-13 08:44:09.802665+00', '2026-12-13 08:44:09.802665+00');
INSERT INTO public.reviews VALUES (3, 3, 3, 3, 1, true, 'minor_revisions', 80.00, 'Clear and readable; the course pack needs a reference list and a rubric for the reflection.', 'Add a reference list.
Add a rubric for the reflection paper.', 'submitted', '2026-12-13 08:44:10.244946+00', '2026-12-13 08:44:10.244946+00', '2026-12-13 08:44:10.244946+00');


--
-- Data for Name: review_comments; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.review_comments VALUES (1, 1, NULL, 1, 1, 'Decision (Approved): Approved for classroom use.', '2026-12-13 08:44:09.242499+00');


--
-- Data for Name: review_scores; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.review_scores VALUES (1, 1, 1, 5, NULL);
INSERT INTO public.review_scores VALUES (2, 1, 2, 5, NULL);
INSERT INTO public.review_scores VALUES (3, 1, 3, 5, NULL);
INSERT INTO public.review_scores VALUES (4, 1, 4, 5, NULL);
INSERT INTO public.review_scores VALUES (5, 1, 5, 5, NULL);
INSERT INTO public.review_scores VALUES (6, 1, 6, 5, NULL);
INSERT INTO public.review_scores VALUES (7, 1, 7, 5, NULL);
INSERT INTO public.review_scores VALUES (8, 2, 1, 3, NULL);
INSERT INTO public.review_scores VALUES (9, 2, 2, 3, NULL);
INSERT INTO public.review_scores VALUES (10, 2, 3, 3, NULL);
INSERT INTO public.review_scores VALUES (11, 2, 4, 3, NULL);
INSERT INTO public.review_scores VALUES (12, 2, 5, 3, NULL);
INSERT INTO public.review_scores VALUES (13, 2, 6, 3, NULL);
INSERT INTO public.review_scores VALUES (14, 2, 7, 3, NULL);
INSERT INTO public.review_scores VALUES (15, 3, 1, 4, NULL);
INSERT INTO public.review_scores VALUES (16, 3, 2, 4, NULL);
INSERT INTO public.review_scores VALUES (17, 3, 3, 4, NULL);
INSERT INTO public.review_scores VALUES (18, 3, 4, 4, NULL);
INSERT INTO public.review_scores VALUES (19, 3, 5, 4, NULL);
INSERT INTO public.review_scores VALUES (20, 3, 6, 4, NULL);
INSERT INTO public.review_scores VALUES (21, 3, 7, 4, NULL);


--
-- Data for Name: submission_status_history; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.submission_status_history VALUES (1, 1, NULL, 'draft', 4, 'Draft created', '2026-12-13 08:44:08.902715+00');
INSERT INTO public.submission_status_history VALUES (2, 1, 'draft', 'submitted', 4, 'Submitted by faculty', '2026-12-13 08:44:08.909362+00');
INSERT INTO public.submission_status_history VALUES (3, 1, 'submitted', 'initial_checking', 2, 'Completeness check started', '2026-12-13 08:44:08.992461+00');
INSERT INTO public.submission_status_history VALUES (4, 1, 'initial_checking', 'awaiting_assignment', 2, 'All required files are present.', '2026-12-13 08:44:09.045347+00');
INSERT INTO public.submission_status_history VALUES (5, 1, 'awaiting_assignment', 'under_review', 1, 'Reviewer assigned to v1', '2026-12-13 08:44:09.098506+00');
INSERT INTO public.submission_status_history VALUES (6, 1, 'under_review', 'approved', 1, 'Final decision: Approved', '2026-12-13 08:44:09.242499+00');
INSERT INTO public.submission_status_history VALUES (7, 1, 'approved', 'archived', 1, 'Archived (campus)', '2026-12-13 08:44:09.30172+00');
INSERT INTO public.submission_status_history VALUES (8, 2, NULL, 'draft', 4, 'Draft created', '2026-12-13 08:44:09.399159+00');
INSERT INTO public.submission_status_history VALUES (9, 2, 'draft', 'submitted', 4, 'Submitted by faculty', '2026-12-13 08:44:09.404734+00');
INSERT INTO public.submission_status_history VALUES (10, 2, 'submitted', 'initial_checking', 2, 'Completeness check started', '2026-12-13 08:44:09.552369+00');
INSERT INTO public.submission_status_history VALUES (11, 2, 'initial_checking', 'awaiting_assignment', 2, 'All required files are present.', '2026-12-13 08:44:09.605685+00');
INSERT INTO public.submission_status_history VALUES (12, 2, 'awaiting_assignment', 'under_review', 1, 'Reviewer assigned to v1', '2026-12-13 08:44:09.661656+00');
INSERT INTO public.submission_status_history VALUES (13, 2, 'under_review', 'revision_required', 3, 'Reviewer requested revisions', '2026-12-13 08:44:09.802665+00');
INSERT INTO public.submission_status_history VALUES (14, 3, NULL, 'draft', 4, 'Draft created', '2026-12-13 08:44:09.964134+00');
INSERT INTO public.submission_status_history VALUES (15, 3, 'draft', 'submitted', 4, 'Submitted by faculty', '2026-12-13 08:44:09.969625+00');
INSERT INTO public.submission_status_history VALUES (16, 3, 'submitted', 'initial_checking', 2, 'Completeness check started', '2026-12-13 08:44:10.051567+00');
INSERT INTO public.submission_status_history VALUES (17, 3, 'initial_checking', 'awaiting_assignment', 2, 'All required files are present.', '2026-12-13 08:44:10.103834+00');
INSERT INTO public.submission_status_history VALUES (18, 3, 'awaiting_assignment', 'under_review', 1, 'Reviewer assigned to v1', '2026-12-13 08:44:10.158124+00');
INSERT INTO public.submission_status_history VALUES (19, 3, 'under_review', 'revision_required', 3, 'Reviewer requested revisions', '2026-12-13 08:44:10.244946+00');
INSERT INTO public.submission_status_history VALUES (20, 3, 'revision_required', 'resubmitted', 4, 'Version 2 uploaded', '2026-12-13 08:44:10.312929+00');
INSERT INTO public.submission_status_history VALUES (21, 4, NULL, 'draft', 4, 'Draft created', '2026-12-13 08:44:10.430956+00');
INSERT INTO public.submission_status_history VALUES (22, 4, 'draft', 'submitted', 4, 'Submitted by faculty', '2026-12-13 08:44:10.436687+00');
INSERT INTO public.submission_status_history VALUES (23, 5, NULL, 'draft', 4, 'Draft created', '2026-12-13 08:44:10.55621+00');


--
-- Name: activity_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.activity_logs_id_seq', 46, true);


--
-- Name: ai_analysis_results_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ai_analysis_results_id_seq', 4, true);


--
-- Name: ai_chat_history_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ai_chat_history_id_seq', 8, true);


--
-- Name: ai_revision_comparisons_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ai_revision_comparisons_id_seq', 2, true);


--
-- Name: ai_suggestions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.ai_suggestions_id_seq', 26, true);


--
-- Name: approvals_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.approvals_id_seq', 1, true);


--
-- Name: archived_materials_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.archived_materials_id_seq', 1, true);


--
-- Name: instructional_materials_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.instructional_materials_id_seq', 5, true);


--
-- Name: notifications_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.notifications_id_seq', 42, true);


--
-- Name: review_comments_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.review_comments_id_seq', 1, true);


--
-- Name: review_scores_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.review_scores_id_seq', 21, true);


--
-- Name: reviewer_assignments_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.reviewer_assignments_id_seq', 3, true);


--
-- Name: reviews_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.reviews_id_seq', 3, true);


--
-- Name: revisions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.revisions_id_seq', 6, true);


--
-- Name: submission_files_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.submission_files_id_seq', 6, true);


--
-- Name: submission_status_history_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.submission_status_history_id_seq', 23, true);


--
-- Name: submissions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.submissions_id_seq', 5, true);


--
-- PostgreSQL database dump complete
--


COMMIT;
