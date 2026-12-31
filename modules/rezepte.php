<?php
declare(strict_types=1);

const UPLOADS = ROOT . '/storage/uploads';

// Neue Dateien aus import/rezepte/*.json genau einmal übernehmen. Gelöschte Rezepte kommen nicht zurück.
function import_recipes(): void {
    $done = array_flip(q('SELECT file FROM recipe_imports')->fetchAll(PDO::FETCH_COLUMN));
    foreach (glob(ROOT . '/import/rezepte/*.json') ?: [] as $path) {
        $file = basename($path);
        if (isset($done[$file])) continue;
        $r = json_decode((string)file_get_contents($path), true);
        if (!is_array($r) || empty($r['title'])) { error_log("Rezept-Import ungültig: $file"); continue; }
        try {
            db()->beginTransaction();
            q('INSERT INTO recipe_imports (file) VALUES (?)', [$file]);
            q('INSERT INTO recipes (title,category,servings,ingredients,steps,source) VALUES (?,?,?,?,?,?)', [
                mb_substr((string)$r['title'], 0, 150),
                mb_substr((string)($r['category'] ?? ''), 0, 60),
                isset($r['servings']) ? (int)$r['servings'] : null,
                implode("\n", (array)($r['ingredients'] ?? [])),
                implode("\n\n", (array)($r['steps'] ?? [])),
                mb_substr((string)($r['source'] ?? ''), 0, 255),
            ]);
            db()->commit();
        } catch (PDOException $ex) {
            if (db()->inTransaction()) db()->rollBack();
            error_log("Rezept-Import fehlgeschlagen: $file: " . $ex->getMessage());
        }
    }
}

function page_rezepte(): void {
    import_recipes();
    $s = is_string($_GET['s'] ?? null) ? trim($_GET['s']) : '';
    $c = is_string($_GET['c'] ?? null) ? $_GET['c'] : '';
    $where = []; $args = [];
    if ($s !== '') { $like = '%' . addcslashes($s, '%_\\') . '%'; $where[] = '(title LIKE ? OR ingredients LIKE ?)'; array_push($args, $like, $like); }
    if ($c !== '') { $where[] = 'category=?'; $args[] = $c; }
    $rows = q('SELECT * FROM recipes' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY title', $args)->fetchAll();
    $h = '<a class="button" href="' . url('rezepte_edit') . '">+ Neues Rezept</a><form method="get"><input type="hidden" name="p" value="rezepte">'
       . '<input type="search" name="s" placeholder="Titel oder Zutat" value="' . e($s) . '"><select name="c"><option value="">Alle Kategorien</option>';
    foreach (q("SELECT DISTINCT category FROM recipes WHERE category<>'' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN) as $cat)
        $h .= '<option' . ($cat === $c ? ' selected' : '') . '>' . e($cat) . '</option>';
    $h .= '</select><button class="secondary">Suchen</button></form>';
    if (!$rows) $h .= '<p>Keine Rezepte gefunden.</p>';
    foreach ($rows as $r) {
        $h .= '<a class="card" href="' . url('rezepte_view', ['id' => $r['id']]) . '">'
            . ($r['image'] ? '<img loading="lazy" alt="" src="' . url('rezepte_bild', ['id' => $r['id']]) . '">' : '')
            . '<strong>' . e($r['title']) . '</strong><small>' . e($r['category']) . '</small></a>';
    }
    layout('Rezepte', $h);
}

function find_recipe(): array {
    $r = q('SELECT * FROM recipes WHERE id=?', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$r) redirect('rezepte');
    return $r;
}

function page_rezepte_view(): void {
    $r = find_recipe();
    $h = $r['image'] ? '<img alt="" src="' . url('rezepte_bild', ['id' => $r['id']]) . '">' : '';
    $h .= '<p><small>' . e($r['category']) . '</small></p>';
    $factor = 1.0;
    if ($r['servings']) {
        $n = (int)($_GET['n'] ?? 0);
        if ($n < 1 || $n > 100) $n = (int)$r['servings'];
        $factor = $n / (int)$r['servings'];
        $h .= '<form method="get"><input type="hidden" name="p" value="rezepte_view"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'
            . '<label>Portionen<input type="number" name="n" min="1" max="100" value="' . $n . '"></label><button class="secondary">Umrechnen</button></form>';
    }
    $h .= '<h2>Zutaten</h2><ul>';
    foreach (array_filter(array_map('trim', explode("\n", $r['ingredients']))) as $line) $h .= '<li>' . e(scale_line($line, $factor)) . '</li>';
    $h .= '</ul><h2>Zubereitung</h2><p class="pre">' . e($r['steps']) . '</p>';
    if ($r['source']) $h .= '<p><small>Quelle: ' . (preg_match('~^https?://~i', $r['source']) ? '<a rel="noopener noreferrer" target="_blank" href="' . e($r['source']) . '">' . e($r['source']) . '</a>' : e($r['source'])) . '</small></p>';
    $h .= '<a class="button" href="' . url('rezepte_edit', ['id' => $r['id']]) . '">Bearbeiten</a>';
    layout($r['title'], $h);
}

function page_rezepte_bild(): void {
    $r = find_recipe();
    $file = UPLOADS . '/' . basename((string)$r['image']);
    if (!$r['image'] || !is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=86400');
    header('Content-Length: ' . filesize($file));
    readfile($file);
}

// Bild neu kodieren: verkleinert, entfernt EXIF/GPS-Daten und eingeschmuggelte Inhalte
function save_image(array $f): ?string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
    if (!$info || $info[0] * $info[1] > 50_000_000 || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true))
        throw new RuntimeException('Bild nicht lesbar oder zu gross (JPG, PNG oder WebP).');
    ini_set('memory_limit', '384M');
    $img = @imagecreatefromstring(file_get_contents($f['tmp_name']));
    if (!$img) throw new RuntimeException('Bild nicht lesbar.');
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = @exif_read_data($f['tmp_name'])['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) $img = imagerotate($img, $angle, 0);
    }
    $w = imagesx($img); $h = imagesy($img); $scale = min(1, 1400 / max($w, $h));
    $out = imagecreatetruecolor(max(1, (int)($w * $scale)), max(1, (int)($h * $scale)));
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
    $name = bin2hex(random_bytes(16)) . '.jpg';
    if (!imagejpeg($out, UPLOADS . '/' . $name, 82)) throw new RuntimeException('Bild konnte nicht gespeichert werden (Schreibrechte storage/uploads).');
    return $name;
}

function page_rezepte_edit(): void {
    $id = (int)($_GET['id'] ?? 0);
    $r = $id ? find_recipe() : null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($id && post('action') === 'delete') {
            q('DELETE FROM recipes WHERE id=?', [$id]);
            if ($r['image']) @unlink(UPLOADS . '/' . $r['image']);
            flash('Gelöscht.'); redirect('rezepte');
        }
        $title = post('title', 150);
        try {
            if ($title === '') throw new RuntimeException('Titel fehlt.');
            $new = save_image($_FILES['image'] ?? []);
        } catch (RuntimeException $ex) { flash($ex->getMessage()); redirect('rezepte_edit', $id ? ['id' => $id] : []); }
        $data = [$title, post('category', 60), ((int)post('servings')) > 0 ? min(1000, (int)post('servings')) : null,
                 post('ingredients'), post('steps', 15000), post('source', 255), $new ?? ($r['image'] ?? null)];
        if ($id) q('UPDATE recipes SET title=?,category=?,servings=?,ingredients=?,steps=?,source=?,image=? WHERE id=?', [...$data, $id]);
        else { q('INSERT INTO recipes (title,category,servings,ingredients,steps,source,image,created_by) VALUES (?,?,?,?,?,?,?,?)', [...$data, user()['id']]); $id = (int)db()->lastInsertId(); }
        if ($new && !empty($r['image'])) @unlink(UPLOADS . '/' . $r['image']);
        flash('Gespeichert.'); redirect('rezepte_view', ['id' => $id]);
    }
    $v = fn(string $k) => e((string)($r[$k] ?? ''));
    $h = '<form method="post" enctype="multipart/form-data">' . csrf_field()
       . '<label>Titel<input name="title" required maxlength="150" value="' . $v('title') . '"></label>'
       . '<label>Kategorie<input name="category" maxlength="60" value="' . $v('category') . '"></label>'
       . '<label>Portionen<input type="number" name="servings" min="1" max="1000" value="' . $v('servings') . '"></label>'
       . '<label>Zutaten (eine pro Zeile)<textarea name="ingredients" rows="8">' . $v('ingredients') . '</textarea></label>'
       . '<label>Zubereitung<textarea name="steps" rows="10">' . $v('steps') . '</textarea></label>'
       . '<label>Quelle / Link<input name="source" maxlength="255" value="' . $v('source') . '"></label>'
       . '<label>Foto<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><button>Speichern</button></form>';
    if ($id) $h .= '<details><summary>Löschen</summary><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="delete"><button class="danger">Wirklich löschen</button></form></details>';
    layout($id ? 'Rezept bearbeiten' : 'Neues Rezept', $h);
}
