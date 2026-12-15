<?php
require __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    // Logging out requires a POST with a CSRF token (prevents logout CSRF via <img> tags).
    redirect(current_user() ? 'app/dashboard.php' : 'login.php');
}
verify_csrf();
logout_user();
session_start();
flash('success', 'You have been signed out.');
redirect('login.php');
