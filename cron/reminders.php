<?php
// Täglich z.B. um 07:00 als geplante Aufgabe ausführen.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../src/bootstrap.php';

$today = date('Y-m-d');
$weekAgo = date('Y-m-d', strtotime('-7 days'));
// Am Fälligkeitstag, danach alle 7 Tage, solange offen
$tasks = q('SELECT * FROM tasks WHERE next_due<=? AND (last_reminded IS NULL OR last_reminded<=?) ORDER BY next_due', [$today, $weekAgo])->fetchAll();
if (!$tasks) exit;

$sent = [];
foreach (q('SELECT * FROM users')->fetchAll() as $u) {
    $mine = array_filter($tasks, fn($t) => $t['assigned_to'] === null || $t['assigned_to'] == $u['id']);
    if (!$mine) continue;
    $body = 'Hallo ' . $u['name'] . "\n\nFällig:\n";
    foreach ($mine as $t) $body .= '- ' . $t['title'] . ' (seit ' . fmt_date($t['next_due']) . ")\n";
    $body .= "\n" . config('base_url') . "\n";
    $headers = ['From' => config('mail_from'), 'Content-Type' => 'text/plain; charset=UTF-8'];
    if (mail($u['email'], mb_encode_mimeheader('Unterhalt: ' . count($mine) . ' fällig', 'UTF-8'), $body, $headers)) {
        foreach ($mine as $t) $sent[$t['id']] = true;
    } else fwrite(STDERR, "Mail an {$u['email']} fehlgeschlagen\n");
}
foreach (array_keys($sent) as $id) q('UPDATE tasks SET last_reminded=? WHERE id=?', [$today, $id]);
