<?php
declare(strict_types=1);

const UNITS = ['day' => 'Tage', 'week' => 'Wochen', 'month' => 'Monate', 'year' => 'Jahre'];

function page_unterhalt(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = q('SELECT * FROM tasks WHERE id=?', [(int)post('id')])->fetch();
        // "due" verhindert doppeltes Erledigen durch Doppeltipp oder zweites Gerät
        if ($t && post('due') === $t['next_due']) {
            $today = date('Y-m-d');
            q('INSERT INTO task_log (task_id,user_id,done_on) VALUES (?,?,?)', [$t['id'], user()['id'], $today]);
            q('UPDATE tasks SET next_due=?, last_reminded=NULL WHERE id=?', [add_interval($today, (int)$t['interval_value'], $t['interval_unit']), $t['id']]);
            flash('Erledigt: ' . $t['title']);
        }
        redirect('unterhalt');
    }
    $today = date('Y-m-d');
    $rows = q('SELECT t.*, u.name AS who, (SELECT MAX(done_on) FROM task_log l WHERE l.task_id=t.id) AS last_done
               FROM tasks t LEFT JOIN users u ON u.id=t.assigned_to ORDER BY t.next_due, t.title')->fetchAll();
    $h = '<a class="button" href="' . url('unterhalt_edit') . '">+ Neue Aufgabe</a>';
    if (!$rows) $h .= '<p>Noch keine Aufgaben erfasst.</p>';
    $group = '';
    foreach ($rows as $t) {
        $g = $t['next_due'] < $today ? 'Überfällig' : ($t['next_due'] === $today ? 'Heute' : 'Später');
        if ($g !== $group) { $h .= "<h2>$g</h2>"; $group = $g; }
        $h .= '<div class="card' . ($g === 'Überfällig' ? ' late' : '') . '"><a href="' . url('unterhalt_edit', ['id' => $t['id']]) . '"><strong>' . e($t['title']) . '</strong></a>'
            . '<small>Fällig ' . fmt_date($t['next_due']) . ($t['who'] ? ' · ' . e($t['who']) : '')
            . ($t['last_done'] ? ' · zuletzt ' . fmt_date($t['last_done']) : '') . '</small>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$t['id'] . '"><input type="hidden" name="due" value="' . e($t['next_due']) . '"><button>Erledigt</button></form></div>';
    }
    layout('Unterhalt', $h);
}

function page_unterhalt_edit(): void {
    $id = (int)($_GET['id'] ?? 0);
    $t = $id ? q('SELECT * FROM tasks WHERE id=?', [$id])->fetch() : null;
    if ($id && !$t) redirect('unterhalt');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('action') === 'delete') { q('DELETE FROM tasks WHERE id=?', [$id]); flash('Gelöscht.'); redirect('unterhalt'); }
        $title = post('title', 150); $n = (int)post('interval_value'); $unit = post('interval_unit'); $due = post('next_due');
        $d = DateTimeImmutable::createFromFormat('Y-m-d', $due);
        if ($title === '' || $n < 1 || $n > 999 || !isset(UNITS[$unit]) || !$d || $d->format('Y-m-d') !== $due) {
            flash('Bitte Titel, Intervall und Datum prüfen.'); redirect('unterhalt_edit', $id ? ['id' => $id] : []);
        }
        $who = (int)post('assigned_to');
        if (!q('SELECT 1 FROM users WHERE id=?', [$who])->fetch()) $who = null;
        $data = [$title, post('notes'), $n, $unit, $due, $who];
        if ($id) q('UPDATE tasks SET title=?,notes=?,interval_value=?,interval_unit=?,next_due=?,assigned_to=?,last_reminded=NULL WHERE id=?', [...$data, $id]);
        else q('INSERT INTO tasks (title,notes,interval_value,interval_unit,next_due,assigned_to) VALUES (?,?,?,?,?,?)', $data);
        flash('Gespeichert.'); redirect('unterhalt');
    }
    $h = '<form method="post">' . csrf_field()
       . '<label>Aufgabe<input name="title" required maxlength="150" value="' . e($t['title'] ?? '') . '"></label>'
       . '<label>Alle<input type="number" name="interval_value" min="1" max="999" required value="' . (int)($t['interval_value'] ?? 1) . '"></label>'
       . '<label>Einheit<select name="interval_unit">';
    foreach (UNITS as $k => $v) $h .= "<option value=\"$k\"" . (($t['interval_unit'] ?? 'month') === $k ? ' selected' : '') . ">$v</option>";
    $h .= '</select></label><label>Nächste Fälligkeit<input type="date" name="next_due" required value="' . e($t['next_due'] ?? date('Y-m-d')) . '"></label>'
        . '<label>Zuständig<select name="assigned_to"><option value="0">Alle</option>';
    foreach (q('SELECT id,name FROM users ORDER BY name') as $u) $h .= '<option value="' . (int)$u['id'] . '"' . (($t['assigned_to'] ?? null) == $u['id'] ? ' selected' : '') . '>' . e($u['name']) . '</option>';
    $h .= '</select></label><label>Notizen<textarea name="notes" rows="4">' . e($t['notes'] ?? '') . '</textarea></label><button>Speichern</button></form>';
    if ($id) $h .= '<details><summary>Löschen</summary><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="delete"><button class="danger">Wirklich löschen</button></form></details>';
    layout($id ? 'Aufgabe bearbeiten' : 'Neue Aufgabe', $h);
}
