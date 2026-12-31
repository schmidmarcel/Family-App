<?php
declare(strict_types=1);

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $page, array $params = []): string { return '?' . http_build_query(['p' => $page] + $params); }
function redirect(string $page, array $params = []): never { header('Location: ' . url($page, $params)); exit; }
function post(string $key, int $max = 10000): string {
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}
function flash(?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'; }
function user(): ?array {
    static $u = false;
    if ($u === false) $u = isset($_SESSION['uid']) ? (q('SELECT * FROM users WHERE id=?', [$_SESSION['uid']])->fetch() ?: null) : null;
    return $u;
}
function fmt_date(string $d): string { return date('d.m.Y', strtotime($d)); }

// Nächstes Fälligkeitsdatum; bei Monaten/Jahren wird auf das Monatsende begrenzt (31.01. + 1 Monat = 28./29.02.)
function add_interval(string $from, int $n, string $unit): string {
    $d = new DateTimeImmutable($from);
    if ($unit === 'day' || $unit === 'week') return $d->modify("+$n $unit")->format('Y-m-d');
    $months = $unit === 'year' ? 12 * $n : $n;
    $first = $d->modify('first day of this month')->modify("+$months month");
    $day = min((int)$d->format('j'), (int)$first->format('t'));
    return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), $day)->format('Y-m-d');
}

function layout(string $title, string $body): void {
    $u = user(); $m = flash(); $p = $_GET['p'] ?? 'unterhalt';
    echo '<!doctype html><html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex"><title>' . e($title) . '</title><link rel="stylesheet" href="assets/style.css"></head><body><main>';
    if ($m) echo '<p class="flash">' . e($m) . '</p>';
    echo '<h1>' . e($title) . '</h1>' . $body . '</main>';
    if ($u) {
        echo '<nav>';
        foreach (['unterhalt' => 'Unterhalt', 'rezepte' => 'Rezepte', 'konto' => 'Konto'] as $k => $label)
            echo '<a href="' . url($k) . '"' . (str_starts_with($p, $k) ? ' class="on"' : '') . ">$label</a>";
        echo '</nav>';
    }
    echo '</body></html>';
}
