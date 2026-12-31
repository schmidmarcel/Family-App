# Family-App

Private Familien-Webapp (PHP 8.1+, MariaDB). Module: Unterhalt, Rezepte.

## Installation (Metanet / Plesk)
1. Subdomain anlegen, Let's-Encrypt-Zertifikat aktivieren, "HTTP auf HTTPS umleiten" einschalten.
2. Datenbank mit eigenem Benutzer anlegen.
3. Git: dieses Repo verbinden, Bereitstellung in den Subdomain-Ordner (nicht in `public`).
4. Dokumentenstamm der Subdomain auf `<ordner>/public` setzen.
5. `config.example.php` auf dem Server nach `config.php` kopieren und ausfüllen.
6. PHP 8.1 oder neuer mit pdo_mysql, mbstring, gd, exif wählen.
7. Seite öffnen: Tabellen entstehen automatisch, dann Admin-Konto mit `setup_key` erstellen.
8. Geplante Aufgabe, täglich: PHP-Skript `<ordner>/cron/reminders.php`.

## Ausbau
- Neues Modul: `modules/<name>.php`, Routen in `public/index.php`, Navigation in `src/helpers.php`.
- Schema ändern: in `src/migrations.php` eine **neue** Nummer anfügen. Eine Anweisung pro Eintrag,
  möglichst wiederholbar (`IF NOT EXISTS`).

## Backup
Datenbank und `storage/uploads/` sichern. Beides liegt nicht im Git.

## Rezepte importieren
Eine Datei pro Rezept: `import/rezepte/<name>.json` mit `title`, `category`, `servings`,
`ingredients` (Liste), `steps` (Liste), `source`. Wird beim Öffnen der Rezeptliste einmalig
übernommen. Spätere Änderungen an der Datei werden ignoriert, bearbeiten in der App.
