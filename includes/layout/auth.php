<?php
/**
 * Split-screen auth layout helpers (login, register, password reset).
 */

function auth_start(string $title, string $variant = 'login', bool $wide = false): void
{
    $asides = [
        'login' => [
            'eyebrow' => 'IMDC WORKSPACE',
            'title'   => 'Every material, <span class="accent">one clear path.</span>',
            'text'    => 'Sign in to submit instructional materials, follow their review, and keep every version and comment together.',
            'points'  => [
                ['signpost-split', 'Know what happens next', 'Live status and next steps for every submission'],
                ['layers', 'Keep every version close', 'Revision history and reviewer feedback in one place'],
                ['bell', 'Stay in the loop', 'Notifications when your material moves forward'],
            ],
        ],
        'register' => [
            'eyebrow' => 'FACULTY ACCESS',
            'title'   => 'Join the IMDC <span class="accent">workflow.</span>',
            'text'    => 'Create your faculty account to submit instructional materials to the BISU Candijay Instructional Materials Development Center.',
            'points'  => [
                ['person-plus', '1. Request access', 'Register with your campus email and faculty ID'],
                ['shield-check', '2. IMDC verifies', 'Staff confirm your faculty record'],
                ['rocket-takeoff', '3. Start submitting', 'You will be notified once your account is active'],
            ],
        ],
        'reset' => [
            'eyebrow' => 'ACCOUNT RECOVERY',
            'title'   => 'Back to work in <span class="accent">a minute.</span>',
            'text'    => 'Reset links are single-use and expire after one hour to keep your account safe.',
            'points'  => [],
        ],
    ];
    $a = $asides[$variant] ?? $asides['login'];
    ?><!doctype html>
<html lang="en">
<head><?= page_head($title) ?></head>
<body>
<a href="#main" class="visually-hidden-focusable">Skip to form</a>
<div class="auth-wrap<?= $wide ? ' wide' : '' ?>">
    <aside class="auth-aside">
        <?= brand() ?>
        <div class="pitch">
            <span class="hero-label"><span class="dot"></span><?= e($a['eyebrow']) ?></span>
            <h2><?= $a['title'] ?></h2>
            <p><?= e($a['text']) ?></p>
            <?php if ($a['points']): ?>
                <ul class="auth-points">
                    <?php foreach ($a['points'] as [$ic, $b, $s]): ?>
                        <li><span class="ic"><i class="bi bi-<?= e($ic) ?>"></i></span><span><b><?= e($b) ?></b><small><?= e($s) ?></small></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($variant === 'login'): ?>
                <div class="auth-quote">“Make every material review-ready.”</div>
            <?php endif; ?>
        </div>
        <div class="foot">&copy; <?= date('Y') ?> BISU Candijay Campus · Instructional Materials Development Center</div>
    </aside>
    <main class="auth-main" id="main">
        <div class="auth-top">
            <a href="<?= e(url('index.php')) ?>" class="text-muted"><i class="bi bi-arrow-left me-1"></i>Back to home</a>
            <?php if ($variant === 'login'): ?>
                <span class="d-none d-sm-inline">New faculty member? <a href="<?= e(url('register.php')) ?>" class="fw-semibold">Register</a></span>
            <?php else: ?>
                <span class="d-none d-sm-inline">Already have an account? <a href="<?= e(url('login.php')) ?>" class="fw-semibold">Sign in</a></span>
            <?php endif; ?>
        </div>
        <div class="auth-center">
            <div class="auth-card<?= $wide ? ' wide' : '' ?>">
    <?php
}

function auth_end(): void
{
    ?>
            </div>
        </div>
    </main>
</div>
<?= page_scripts() ?>
</body>
</html>
    <?php
}
