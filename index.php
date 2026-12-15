<?php
require __DIR__ . '/includes/bootstrap.php';

$stats = ['materials' => 0, 'archived' => 0, 'faculty' => 0, 'departments' => 0];
try {
    $stats = db_one("SELECT
        (SELECT count(*) FROM submissions WHERE status <> 'draft') AS materials,
        (SELECT count(*) FROM archived_materials) AS archived,
        (SELECT count(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'faculty' AND u.status = 'active') AS faculty,
        (SELECT count(*) FROM departments WHERE is_active) AS departments") ?: $stats;
} catch (Throwable $e) {
    // Landing page still renders before the database is set up.
}
$user = current_user();
$workspace = $user ? url('app/dashboard.php') : url('login.php');
?><!doctype html>
<html lang="en">
<head><?= page_head('Instructional Materials Workflow System') ?></head>
<body>
<a href="#main" class="visually-hidden-focusable">Skip to content</a>

<header class="lp-nav">
    <nav class="navbar navbar-expand-lg" aria-label="Main">
        <div class="container">
            <?= brand() ?>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#lpMenu" aria-controls="lpMenu" aria-expanded="false" aria-label="Toggle menu">
                <i class="bi bi-list text-white fs-4"></i>
            </button>
            <div class="collapse navbar-collapse" id="lpMenu">
                <ul class="navbar-nav mx-auto gap-lg-1">
                    <li class="nav-item"><a class="nav-link active" href="#home">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="#about">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                    <li class="nav-item"><a class="nav-link" href="#workflow">Workflow</a></li>
                    <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                </ul>
                <div class="d-flex gap-2 mt-3 mt-lg-0">
                    <?php if ($user): ?>
                        <a class="btn btn-primary" href="<?= e(url('app/dashboard.php')) ?>"><i class="bi bi-grid-1x2"></i>Go to dashboard</a>
                    <?php else: ?>
                        <a class="btn btn-ghost-light" href="<?= e(url('login.php')) ?>">Log in</a>
                        <a class="btn btn-primary" href="<?= e(url('register.php')) ?>">Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
</header>

<main id="main">
    <!-- HERO -->
    <section class="hero" id="home">
        <div class="container">
            <div class="row align-items-center g-5">
                <div class="col-lg-7 col-xl-6">
                    <span class="hero-label"><span class="dot"></span>INSTRUCTIONAL MATERIALS, MOVING FORWARD</span>
                    <h1>Make every material <span class="accent">review-ready.</span></h1>
                    <p class="lead">IMFlow gives BISU Candijay Campus one clear path for submitting, reviewing, revising, approving, and archiving instructional materials.</p>
                    <div class="d-flex flex-wrap gap-3 mt-4">
                        <a class="btn btn-primary btn-lg" href="<?= e($workspace) ?>">Open Workspace <i class="bi bi-arrow-right"></i></a>
                        <a class="btn btn-ghost-light btn-lg" href="#workflow"><i class="bi bi-play-circle"></i>See How It Works</a>
                    </div>
                    <div class="hero-trust">
                        <span><i class="bi bi-shield-check"></i>Role-based access</span>
                        <span><i class="bi bi-clock-history"></i>Full version history</span>
                        <span><i class="bi bi-bell"></i>Status notifications</span>
                        <span><i class="bi bi-stars"></i>AI-assisted, human-decided</span>
                    </div>
                </div>
                <div class="col-lg-5 col-xl-6 d-none d-lg-block">
                    <div class="d-flex flex-column gap-3 ps-xl-5">
                        <div class="stage" style="padding:1.25rem 1.4rem">
                            <div class="d-flex align-items-center gap-3">
                                <span class="avatar">AS</span>
                                <div class="flex-grow-1"><b class="text-white d-block">Module in Philippine History</b><small class="text-white-50">COS · v2 resubmitted 2 hours ago</small></div>
                                <span class="status-badge tone-primary"><i class="bi bi-arrow-up-circle"></i>Resubmitted</span>
                            </div>
                        </div>
                        <div class="stage" style="padding:1.25rem 1.4rem">
                            <div class="d-flex align-items-center gap-3">
                                <span class="avatar" style="background:#1E9E6A">JR</span>
                                <div class="flex-grow-1"><b class="text-white d-block">Review submitted · 92/100</b><small class="text-white-50">Recommendation: Approve</small></div>
                                <i class="bi bi-check2-circle fs-4" style="color:#7BE0B3"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="preview-wrap">
                <div class="float-card one"><span class="ic tone-success"><i class="bi bi-patch-check"></i></span><div><b>Material approved</b><small>Lab Manual · Fish Processing</small></div></div>
                <div class="float-card two"><span class="ic tone-warning"><i class="bi bi-arrow-repeat"></i></span><div><b>Revision requested</b><small>3 comments from reviewer</small></div></div>
                <div class="preview" aria-hidden="true">
                    <div class="preview-bar"><i></i><i></i><i></i><span class="url">imflow · BISU Candijay · Dashboard</span></div>
                    <div class="preview-body">
                        <div class="pv-side">
                            <div class="pv-brand"><?= logo_mark(26) ?>IMFlow</div>
                            <div class="pv-item on"><i class="bi bi-grid-1x2"></i>Dashboard</div>
                            <div class="pv-item"><i class="bi bi-folder2-open"></i>My Submissions</div>
                            <div class="pv-item"><i class="bi bi-plus-square"></i>New Submission</div>
                            <div class="pv-item"><i class="bi bi-bell"></i>Notifications</div>
                            <div class="pv-item"><i class="bi bi-archive"></i>Archived Materials</div>
                        </div>
                        <div class="pv-main">
                            <div class="pv-head"><div><small class="text-muted d-block" style="font-size:.66rem">Good morning, Ana</small><b>Your submissions</b></div><span class="btn btn-primary btn-sm" style="font-size:.68rem;padding:.3rem .6rem"><i class="bi bi-plus-lg"></i>New</span></div>
                            <div class="pv-stats">
                                <div class="pv-stat"><small>Total</small><b>12</b></div>
                                <div class="pv-stat"><small>Under review</small><b>3</b></div>
                                <div class="pv-stat"><small>For revision</small><b>1</b></div>
                                <div class="pv-stat"><small>Approved</small><b>8</b></div>
                            </div>
                            <div class="pv-card">
                                <div class="d-flex justify-content-between align-items-center"><b style="font-size:.8rem">Module in Data Structures and Algorithms</b><span class="status-badge tone-info" style="font-size:.62rem"><i class="bi bi-eyeglasses"></i>Under Review</span></div>
                                <div class="pv-track"><span class="n d">✓</span><span class="l d"></span><span class="n d">✓</span><span class="l d"></span><span class="n d">✓</span><span class="l d"></span><span class="n c">4</span><span class="l"></span><span class="n">5</span><span class="l"></span><span class="n">6</span></div>
                                <div class="pv-track-labels"><span>Submitted</span><span>Checked</span><span>Assigned</span><span>Review</span><span>Decision</span><span>Archived</span></div>
                            </div>
                            <div class="pv-card">
                                <div class="pv-row"><span class="ic"><i class="bi bi-file-earmark-pdf"></i></span><span class="t"><b>Laboratory Manual in Fish Processing</b><small>CFMS · 1st Semester</small></span><span class="status-badge tone-success"><i class="bi bi-patch-check"></i>Approved</span></div>
                                <div class="pv-row"><span class="ic"><i class="bi bi-file-earmark-word"></i></span><span class="t"><b>Workbook in Principles of Accounting</b><small>CBM · 2nd Semester</small></span><span class="status-badge tone-warning"><i class="bi bi-arrow-repeat"></i>Revision Required</span></div>
                                <div class="pv-row"><span class="ic"><i class="bi bi-file-earmark-pdf"></i></span><span class="t"><b>Learning Guide in Assessment of Learning</b><small>CTE · 1st Semester</small></span><span class="status-badge tone-dark"><i class="bi bi-archive"></i>Archived</span></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FEATURES -->
    <section class="section" id="features">
        <div class="container">
            <div class="text-center mx-auto mb-5" style="max-width:700px">
                <div class="small-caps section-eyebrow mb-2">Features</div>
                <h2 class="section-title">A clearer path for the work behind great teaching.</h2>
                <p class="section-lead mx-auto mt-3">Everything the IMDC process needs — from the first upload to the final archive — in one shared workspace.</p>
            </div>
            <div class="row g-4">
                <div class="col-md-6 col-xl-3">
                    <article class="feature-card">
                        <div class="ic"><i class="bi bi-signpost-split"></i></div>
                        <h3>Know what happens next</h3>
                        <p>See submission status and understand the next required action.</p>
                        <ul><li><i class="bi bi-check2"></i>Visual progress tracker for every material</li><li><i class="bi bi-check2"></i>Clear next-step guidance per role</li><li><i class="bi bi-check2"></i>In-app notifications on every change</li></ul>
                    </article>
                </div>
                <div class="col-md-6 col-xl-3">
                    <article class="feature-card">
                        <div class="ic"><i class="bi bi-layers"></i></div>
                        <h3>Keep every version close</h3>
                        <p>Maintain revision history, reviewer feedback, and updated documents.</p>
                        <ul><li><i class="bi bi-check2"></i>Numbered versions with change notes</li><li><i class="bi bi-check2"></i>Side-by-side version comparison</li><li><i class="bi bi-check2"></i>Feedback kept with each version</li></ul>
                    </article>
                </div>
                <div class="col-md-6 col-xl-3">
                    <article class="feature-card">
                        <div class="ic"><i class="bi bi-people"></i></div>
                        <h3>Work with the right roles</h3>
                        <p>Faculty, reviewers, and administrators collaborate through one organized workflow.</p>
                        <ul><li><i class="bi bi-check2"></i>Role-based dashboards and permissions</li><li><i class="bi bi-check2"></i>Structured, criteria-based evaluation</li><li><i class="bi bi-check2"></i>Audit trail for important actions</li></ul>
                    </article>
                </div>
                <div class="col-md-6 col-xl-3">
                    <article class="feature-card">
                        <div class="ic"><i class="bi bi-stars"></i></div>
                        <h3>Get help from IMFlow AI</h3>
                        <p>AI suggestions that speed up preparation and review, while people make every decision.</p>
                        <ul><li><i class="bi bi-check2"></i>Document analysis and writing suggestions</li><li><i class="bi bi-check2"></i>Preliminary evaluation and revision checks</li><li><i class="bi bi-check2"></i>A chatbot that answers from IMDC guidelines</li></ul>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <!-- WORKFLOW -->
    <section class="section workflow" id="workflow">
        <div class="container">
            <div class="text-center mx-auto mb-5" style="max-width:720px">
                <div class="small-caps mb-2" style="color:var(--purple-500)">How it works</div>
                <h2 class="section-title">From submission to archive, without the guesswork.</h2>
                <p class="section-lead mx-auto mt-3">Three stages, ten clear statuses, and a notification at every hand-off.</p>
            </div>
            <div class="row g-4">
                <div class="col-lg-4 position-relative">
                    <div class="stage">
                        <div class="num">STAGE 01</div>
                        <h3>Submit with context.</h3>
                        <p>Faculty upload the material with its course, department, academic year, semester and supporting documents — saved as a draft until it's ready.</p>
                        <div class="steps"><span>Draft</span><span>Submitted</span></div>
                    </div>
                    <span class="stage-connector"><i class="bi bi-arrow-right"></i></span>
                </div>
                <div class="col-lg-4 position-relative">
                    <div class="stage">
                        <div class="num">STAGE 02</div>
                        <h3>Check and assign.</h3>
                        <p>IMDC staff confirm the submission is complete, then assign the right reviewer with a due date. Incomplete submissions go straight back with notes.</p>
                        <div class="steps"><span>Initial Checking</span><span>Awaiting Assignment</span></div>
                    </div>
                    <span class="stage-connector"><i class="bi bi-arrow-right"></i></span>
                </div>
                <div class="col-lg-4">
                    <div class="stage">
                        <div class="num">STAGE 03</div>
                        <h3>Review, revise, decide.</h3>
                        <p>Reviewers score against IMDC criteria and recommend. Faculty revise and resubmit; authorized personnel decide, and approved materials are archived.</p>
                        <div class="steps"><span>Under Review</span><span>Revision</span><span>Approved</span><span>Archived</span></div>
                    </div>
                </div>
            </div>
            <div class="status-strip" aria-label="All statuses">
                <?php foreach (array_keys(STATUS_META) as $s) echo status_badge($s); ?>
            </div>
        </div>
    </section>

    <!-- STATS -->
    <section class="stats-band" aria-label="IMFlow in numbers">
        <div class="container">
            <div class="row g-4 text-center">
                <div class="col-6 col-md-3 stat-big"><b data-count="<?= (int) $stats['materials'] ?>"><?= (int) $stats['materials'] ?></b><span>Materials submitted</span></div>
                <div class="col-6 col-md-3 stat-big"><b data-count="<?= (int) $stats['archived'] ?>"><?= (int) $stats['archived'] ?></b><span>Approved &amp; archived</span></div>
                <div class="col-6 col-md-3 stat-big"><b data-count="<?= (int) $stats['faculty'] ?>"><?= (int) $stats['faculty'] ?></b><span>Faculty members</span></div>
                <div class="col-6 col-md-3 stat-big"><b data-count="<?= (int) $stats['departments'] ?>"><?= (int) $stats['departments'] ?></b><span>Departments</span></div>
            </div>
        </div>
    </section>

    <!-- ABOUT -->
    <section class="section" id="about">
        <div class="container">
            <div class="row g-5 align-items-center">
                <div class="col-lg-6">
                    <div class="small-caps section-eyebrow mb-2">About IMFlow</div>
                    <h2 class="section-title">Built for the Instructional Materials Development Center.</h2>
                    <p class="section-lead mt-3">IMFlow replaces paper routing slips, scattered e-mails and spreadsheet trackers with one transparent workflow. Every submission has an owner, a status, a history and a next step — so faculty spend less time following up and more time teaching.</p>
                    <div class="row g-3 mt-2">
                        <div class="col-sm-6"><div class="d-flex gap-2"><i class="bi bi-check-circle-fill" style="color:var(--purple-600)"></i><span>No more manual tracking</span></div></div>
                        <div class="col-sm-6"><div class="d-flex gap-2"><i class="bi bi-check-circle-fill" style="color:var(--purple-600)"></i><span>Feedback in one place</span></div></div>
                        <div class="col-sm-6"><div class="d-flex gap-2"><i class="bi bi-check-circle-fill" style="color:var(--purple-600)"></i><span>Searchable IM archive</span></div></div>
                        <div class="col-sm-6"><div class="d-flex gap-2"><i class="bi bi-check-circle-fill" style="color:var(--purple-600)"></i><span>Reports for IMDC planning</span></div></div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="about-panel">
                        <div class="role-row"><span class="ic"><i class="bi bi-person-video3"></i></span><div><h4>Faculty members</h4><p>Submit materials, track progress, read feedback, upload revisions and download approved copies.</p></div></div>
                        <div class="role-row"><span class="ic"><i class="bi bi-clipboard-check"></i></span><div><h4>Reviewers</h4><p>Evaluate assigned materials using configurable criteria, comment and recommend decisions.</p></div></div>
                        <div class="role-row"><span class="ic"><i class="bi bi-building-gear"></i></span><div><h4>IMDC staff &amp; administrators</h4><p>Verify accounts, check completeness, assign reviewers, approve, archive and report.</p></div></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA + CONTACT -->
    <section class="pb-5" id="contact">
        <div class="container">
            <div class="cta">
                <div class="row g-5 align-items-center">
                    <div class="col-lg-7">
                        <h2>Keep the conversation close to campus.</h2>
                        <p class="mt-3 mb-4">Bring instructional materials, feedback, and approval updates into one organized workspace for BISU Candijay Campus.</p>
                        <div class="d-flex flex-wrap gap-3">
                            <a class="btn btn-primary btn-lg" href="<?= e($user ? url('app/dashboard.php') : url('register.php')) ?>"><?= $user ? 'Open Workspace' : 'Request faculty access' ?> <i class="bi bi-arrow-right"></i></a>
                            <?php if (!$user): ?><a class="btn btn-ghost-light btn-lg" href="<?= e(url('login.php')) ?>">Log in</a><?php endif; ?>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="contact-item"><span class="ic"><i class="bi bi-envelope"></i></span><div><small>Email IMDC</small><a href="mailto:<?= e(setting('contact_email', 'imdc.candijay@bisu.edu.ph')) ?>" class="text-white fw-semibold"><?= e(setting('contact_email', 'imdc.candijay@bisu.edu.ph')) ?></a></div></div>
                        <div class="contact-item"><span class="ic"><i class="bi bi-telephone"></i></span><div><small>Phone</small><span><?= e(setting('contact_phone', '(038) 000-0000')) ?></span></div></div>
                        <div class="contact-item mb-0"><span class="ic"><i class="bi bi-geo-alt"></i></span><div><small>Office</small><span>IMDC, <?= e(setting('contact_address', 'Cogtong, Candijay, Bohol')) ?></span></div></div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="lp-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <?= brand() ?>
                <p class="mt-3 mb-0" style="max-width:320px">The Instructional Materials Workflow System of the Instructional Materials Development Center, Bohol Island State University – Candijay Campus.</p>
            </div>
            <div class="col-6 col-lg-2 offset-lg-1">
                <h6>Platform</h6>
                <ul><li><a href="#features">Features</a></li><li><a href="#workflow">Workflow</a></li><li><a href="#about">About</a></li></ul>
            </div>
            <div class="col-6 col-lg-2">
                <h6>Account</h6>
                <ul><li><a href="<?= e(url('login.php')) ?>">Log in</a></li><li><a href="<?= e(url('register.php')) ?>">Register</a></li><li><a href="<?= e(url('forgot-password.php')) ?>">Reset password</a></li></ul>
            </div>
            <div class="col-lg-3">
                <h6>Contact</h6>
                <ul><li><i class="bi bi-envelope me-2"></i><?= e(setting('contact_email', 'imdc.candijay@bisu.edu.ph')) ?></li><li><i class="bi bi-telephone me-2"></i><?= e(setting('contact_phone', '(038) 000-0000')) ?></li><li><i class="bi bi-geo-alt me-2"></i><?= e(setting('contact_address', 'Cogtong, Candijay, Bohol')) ?></li></ul>
            </div>
        </div>
        <div class="bottom">
            <span>&copy; <?= date('Y') ?> Bohol Island State University – Candijay Campus · IMDC</span>
        </div>
    </div>
</footer>
<?= page_scripts() ?>
</body>
</html>
