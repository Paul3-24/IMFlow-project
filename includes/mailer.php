<?php
/**
 * Minimal mailer. Every message is written to storage/logs/mail.log so it
 * can be inspected on XAMPP (which usually has no mail server). When the
 * "mail_enabled" setting is on, PHP mail() is also attempted.
 */

function send_mail(string $to, string $subject, string $body): bool
{
    $entry = sprintf("[%s] To: %s\nSubject: %s\n\n%s\n%s\n", date('c'), $to, $subject, $body, str_repeat('-', 60));
    @file_put_contents(config('log_dir') . '/mail.log', $entry, FILE_APPEND | LOCK_EX);

    if (!setting_bool('mail_enabled')) {
        return true;
    }
    $from = setting('contact_email', 'no-reply@localhost');
    $headers = "From: IMFlow <{$from}>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    $safeSubject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
    return @mail($to, $safeSubject, $body, $headers);
}

function absolute_url(string $path, array $query = []): string
{
    $scheme = is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path, $query);
}
