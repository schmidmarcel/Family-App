<?php
declare(strict_types=1);

function page_setup(): void {
    if ((int)q('SELECT COUNT(*) FROM users')->fetchColumn()) redirect('login');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (strlen(config('setup_key')) < 12 || !hash_equals(config('setup_key'), post('setup_key'))) flash('Setup-Schlüssel falsch (oder in config.php kürzer als 12 Zeichen).');
        elseif (create_user(true)) { flash('Admin-Konto erstellt. Bitte anmelden.'); redirect('login'); }
        redirect('setup');
    }
    layout('Einrichtung', '<form method="post">' . csrf_field()
        . '<label>Setup-Schlüssel aus config.php<input type="password" name="setup_key" required></label>'
        . user_fields() . '<button>Admin-Konto erstellen</button></form>');
}

function user_fields(): string {
    return '<label>Name<input name="name" required maxlength="80"></label>'
         . '<label>E-Mail<input type="email" name="email" required maxlength="190"></label>'
         . '<label>Passwort (mind. 10 Zeichen)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>';
}

function create_user(bool $admin): bool {
    $name = post('name', 80); $email = mb_strtolower(post('email', 190)); $pw = (string)($_POST['password'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 10) { flash('Bitte Name, gültige E-Mail und mind. 10 Zeichen Passwort angeben.'); return false; }
    if (q('SELECT 1 FROM users WHERE email=?', [$email])->fetch()) { flash('Diese E-Mail ist schon erfasst.'); return false; }
    q('INSERT INTO users (name,email,password_hash,is_admin) VALUES (?,?,?,?)', [$name, $email, password_hash($pw, PASSWORD_DEFAULT), (int)$admin]);
    return true;
}

function page_login(): void {
    if (user()) redirect('unterhalt');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $u = q('SELECT * FROM users WHERE email=?', [mb_strtolower(post('email', 190))])->fetch();
        $locked = $u && $u['locked_until'] && strtotime($u['locked_until']) > time();
        if ($u && !$locked && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            q('UPDATE users SET failed_logins=0, locked_until=NULL WHERE id=?', [$u['id']]);
            session_regenerate_id(true);
            $_SESSION['uid'] = $u['id'];
            redirect('unterhalt');
        }
        if ($u && !$locked) {
            $fails = $u['failed_logins'] + 1;
            q('UPDATE users SET failed_logins=?, locked_until=? WHERE id=?',
              [$fails >= 5 ? 0 : $fails, $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $u['id']]);
        }
        sleep(1);
        flash('Anmeldung fehlgeschlagen. Nach 5 Fehlversuchen ist das Konto 15 Minuten gesperrt.');
        redirect('login');
    }
    layout('Anmelden', '<form method="post">' . csrf_field()
        . '<label>E-Mail<input type="email" name="email" required autocomplete="username"></label>'
        . '<label>Passwort<input type="password" name="password" required autocomplete="current-password"></label>'
        . '<button>Anmelden</button></form>');
}

function page_konto(): void {
    $me = user();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'logout') { $_SESSION = []; session_destroy(); header('Location: ?p=login'); exit; }
        if ($action === 'password') {
            $new = (string)($_POST['new'] ?? '');
            if (!password_verify((string)($_POST['old'] ?? ''), $me['password_hash'])) flash('Altes Passwort stimmt nicht.');
            elseif (strlen($new) < 10) flash('Mindestens 10 Zeichen.');
            else { q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]); flash('Passwort geändert.'); }
        }
        if ($action === 'add' && $me['is_admin'] && create_user(false)) flash('Benutzer erstellt.');
        if ($action === 'delete' && $me['is_admin'] && (int)post('id') !== (int)$me['id']) { q('DELETE FROM users WHERE id=?', [(int)post('id')]); flash('Benutzer gelöscht.'); }
        redirect('konto');
    }
    $h = '<p>Angemeldet als ' . e($me['name']) . '</p><h2>Passwort ändern</h2><form method="post">' . csrf_field()
       . '<input type="hidden" name="action" value="password"><label>Altes Passwort<input type="password" name="old" required></label>'
       . '<label>Neues Passwort<input type="password" name="new" required minlength="10" autocomplete="new-password"></label><button>Ändern</button></form>';
    if ($me['is_admin']) {
        $h .= '<h2>Familie</h2>';
        foreach (q('SELECT * FROM users ORDER BY name') as $u) {
            $h .= '<div class="card"><strong>' . e($u['name']) . '</strong><small>' . e($u['email']) . '</small>';
            if ($u['id'] != $me['id']) $h .= '<details><summary>Löschen</summary><form method="post">' . csrf_field()
                . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int)$u['id'] . '"><button class="danger">Wirklich löschen</button></form></details>';
            $h .= '</div>';
        }
        $h .= '<details><summary>Benutzer hinzufügen</summary><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="add">' . user_fields() . '<button>Hinzufügen</button></form></details>';
    }
    $h .= '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="logout"><button class="secondary">Abmelden</button></form>';
    layout('Konto', $h);
}
