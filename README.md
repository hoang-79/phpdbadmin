# phpdbadmin

Datenbanken im Browser verwalten — **MariaDB, MySQL, PostgreSQL und SQLite** in einer Oberfläche. Selbst gehostet, Anmeldung ohne Passwort (Code per Mail und Passkey), Deutsch und Englisch.

Website: **[phpdbadmin.net](https://phpdbadmin.net)**

- **Ansehen:** Navigator über Datenbanken, Schemas und Objekte (Tabellen, Sichten, Routinen, Trigger, Sequenzen, Typen); Datenraster mit Filtern, Suche, Fremdschlüsseln in beide Richtungen und Zeilen-Detail; Struktur mit Indizes, Fremdschlüsseln, Triggern und DDL; Beziehungsdiagramm als SVG; Suche über ein ganzes Schema.
- **Ändern ohne Angst:** jede Änderung zuerst als SQL-Vorschau (mit den Zeilen, die `ON DELETE CASCADE` mitlöscht), dann in einer Transaktion angewendet und rückgängig zu machen — im Raster, in Ergebnissen des SQL-Editors und beim Suchen und Ersetzen. Verbindungen sind nach Umgebung markiert (lokal, Test, Produktion); Produktion verlangt den Namen der Verbindung, schreibgeschützte Verbindungen lassen sich mit Grund für 15 Minuten freigeben.
- **Struktur ändern:** Tabellen anlegen und ändern, Sichten und Routinen bearbeiten — je Treiber richtig angewendet (SQLite nach dem Umbauverfahren, PostgreSQL in einer Transaktion), mit Vorschau des genauen SQL. Tabellen umbenennen, kopieren und in eine andere Datenbank bzw. ein anderes Schema verschieben; bei MySQL und MariaDB Engine, Sortierung und Zählerstand einer Tabelle sowie Zeichensatz und Sortierung einer Datenbank ändern.
- **SQL-Editor** mit Vervollständigung aus dem Katalog, Zeit- und Zeilengrenze, Abbrechen auf dem Server, EXPLAIN als Baum mit Hinweisen, Verlauf und gespeicherten Abfragen; Befehlspalette mit ⌘K; auf Wunsch SQL-Hilfe mit KI (nur mit eigenem Schlüssel, nur das Schema wird gesendet).
- **Export, Import, Sicherung:** CSV, JSON, SQL und Excel im Hintergrund; Sicherung und Wiederherstellung über `mysqldump`, `pg_dump` und `sqlite3`; Statistik nach Importen.
- **Vergleichen:** zwei Schemas gegenüberstellen — auch zwischen verschiedenen Datenbanken — mit Änderungsskript im Dialekt des Ziels; Laravel-Migration aus einer Tabelle.
- **Verbinden:** direkt oder über einen SSH-Tunnel; lokal mit Laravel Herd schlägt das Formular die Herd-Dienste und Sites vor.
- **Server-Verwaltung:** Prozesse, Variablen, Konten und Rechte; Wartung je Treiber (ANALYZE, OPTIMIZE, CHECK, REPAIR, CHECKSUM, VACUUM, REINDEX) — auch direkt aus den Menüs von Datenbank und Tabelle, die ebenso zu Export, Import und Sicherung führen.
- **Mehrere Konten:** Rechte je Verbindung (lesen, schreiben, verwalten), Teilen, Einladungen, aktive Sitzungen und ein Protokoll jeder schreibenden Aktion — ohne Werte.

## Voraussetzungen

|               |                                                                                                                                                               |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP           | 8.5 mit `pdo`, `mbstring`, `openssl`, `ctype`, `fileinfo`, `tokenizer`; je nach Datenbank `pdo_mysql`, `pdo_pgsql`, `pdo_sqlite`; `zip` für Excel             |
| Composer      | 2                                                                                                                                                             |
| Node.js       | 22 oder neuer (nur zum Bauen der Oberfläche)                                                                                                                  |
| Webserver     | beliebig mit PHP-FPM, Dokumentenwurzel `public/` — oder Laravel Herd, Valet, `php artisan serve`                                                              |
| App-Datenbank | SQLite (Vorgabe), MariaDB, MySQL oder PostgreSQL — getrennt von den Datenbanken, die Sie verwalten                                                            |
| HTTPS         | für Passkeys nötig (ausser auf `localhost`)                                                                                                                   |
| Optional      | `ssh` für SSH-Tunnel; `mysqldump`/`mariadb-dump`, `pg_dump`/`pg_restore`/`psql`, `sqlite3` für Sicherung und Wiederherstellung (Pfade in `PHPDBADMIN_TOOL_*`) |

## Installation

### Mit dem Web-Installer (Webhosting ohne Konsole)

1. [`phpdbadmin-installer.php`](https://github.com/hoang-79/phpdbadmin/releases/latest/download/phpdbadmin-installer.php) aus dem [neuesten Release](https://github.com/hoang-79/phpdbadmin/releases/latest) herunterladen.
2. Eine eigene (Sub-)Domain anlegen, z. B. `db.ihre-domain.ch`, ein Zertifikat einschalten (Passkeys brauchen HTTPS) und die Datei in deren leeren Ordner hochladen.
3. `https://db.ihre-domain.ch/phpdbadmin-installer.php` öffnen.

Der Installer prüft den Server (PHP-Version und Erweiterungen, Datenbanktreiber, Speicher, Platz, HTTPS, Webserver, Inhalt des Ordners), erkennt rund 20 Hoster und Verwaltungsoberflächen und erklärt jeden Befund in Klartext. Was er selbst lösen kann, löst er nach Rückfrage: die PHP-Version per `.htaccess` (erst in einem Testordner ausprobiert, mit Sicherung), fremde Dateien beiseitelegen, den Namen des Datenbank-Servers finden, eine fehlende Datenbank anlegen. Für den Rest zeigt er die Schritte im Verwaltungsbereich des Hosters und eine fertige Nachricht an dessen Support. Danach lädt er das Release, prüft Grösse, SHA-256 und die Ed25519-Signatur, legt das Programm wenn möglich ausserhalb des Webordners ab, richtet App-Datenbank (SQLite, MariaDB/MySQL oder PostgreSQL), Mail (mit Test-Mail) und das erste Konto ein, prüft die Installation von aussen und löscht sich selbst. Am Ende steht der Einrichtungslink (Passkey) und die Zeile für den Cronjob.

Öffentlicher Schlüssel der Releases (Ed25519): `2wyjL2KumyQ6vlmUvcv4NydLkoxJXr8U8OG9B+iYz/M=`

### Mit Konsole

```bash
git clone https://github.com/hoang-79/phpdbadmin.git phpdbadmin
cd phpdbadmin
composer setup
```

`composer setup` installiert die Abhängigkeiten, legt `.env` an, baut die Oberfläche, richtet die App-Datenbank ein, prüft das System (`php artisan phpdbadmin:check`) und fragt nach Name und Mail-Adresse des ersten Kontos. Am Ende steht ein **Einrichtungslink** (30 Minuten gültig): Er meldet Sie an und legt gleich Ihren Passkey an.

Mit Composer geht es ebenso, sobald das Paket veröffentlicht ist: `composer create-project nguyen-development/phpdbadmin` und danach im neuen Ordner `composer setup`.

**Ohne Konsole und ohne Web-Installer** (Hosting mit Dateimanager): Code hochladen, Webserver auf `public/` zeigen lassen und die Seite öffnen. Die Ersteinrichtung im Browser verlangt einen Einrichtungsschlüssel, den phpdbadmin in `storage/app/private/einrichtungsschluessel.txt` ablegt — nur wer Zugriff auf die Dateien hat, kann das erste Konto anlegen.

### Danach einstellen (`.env`)

| Einstellung                             | Wozu                                                                                                       |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `APP_URL`                               | die Adresse, unter der phpdbadmin läuft (`https://…`)                                                      |
| `APP_ENV=production`, `APP_DEBUG=false` | für den Betrieb                                                                                            |
| `MAIL_MAILER=smtp`, `MAIL_*`            | Anmeldecodes und Einladungen; mit `log` stehen sie in `storage/logs/laravel.log`                           |
| `PHPDBADMIN_ALLOWED_HOSTS`              | zu welchen Datenbank-Servern phpdbadmin verbinden darf (Namen, Adressen, Netze) — schützt das interne Netz |
| `PHPDBADMIN_SQLITE_PATHS`               | Ordner, in denen SQLite-Dateien liegen dürfen (`~/…` erlaubt)                                              |
| `PHPDBADMIN_ALLOWED_IPS`                | Adressen und Netze, aus denen phpdbadmin erreichbar ist, z. B. `203.0.113.7,10.8.0.0/24` (leer: überall)   |
| `PHPDBADMIN_TRUSTED_PROXIES`            | Adresse des Reverse Proxys, falls einer davorsteht — sonst steht im Protokoll nur dessen Adresse           |
| `PHPDBADMIN_REQUIRE_PASSKEY=true`       | nur noch Passkeys; der Code per Mail reicht dann bloss, um den ersten anzulegen (braucht HTTPS)            |

Weitere Grenzen (Zeit je Anweisung, Zeilen im Editor, Exporte und Abrufe je Konto, Rückgängig) stehen kommentiert in [`config/phpdbadmin.php`](config/phpdbadmin.php). Der Schlüssel `APP_KEY` verschlüsselt gespeicherte Passwörter der Verbindungen — **nie ändern**, sonst sind sie verloren.

### Für den Betrieb

```bash
# Scheduler (löscht abgelaufene Exporte und alte Protokolleinträge)
* * * * * cd /pfad/zu/phpdbadmin && php artisan schedule:run >> /dev/null 2>&1

# Worker für grosse Exporte und Importe im Hintergrund (als Dienst, z. B. systemd oder Supervisor)
php artisan queue:work --tries=1 --timeout=3600
```

Ohne Worker laufen Exporte und Importe in der Anfrage, bis zu einer Grenze (Vorgabe 100'000 Zeilen bzw. 20 MB). `php artisan phpdbadmin:check` zeigt jederzeit, was fehlt.

### Aktualisieren

Installiert mit dem Web-Installer oder als Archiv (ab Version 1.5.0): Gibt es eine neue Version, zeigt das Kontomenü der Administratoren einen Punkt — unter _Verwaltung → Aktualisierung_ genügt ein Knopf. phpdbadmin prüft Signatur und Prüfsumme, tauscht das Programm aus (einige Sekunden Wartungsmodus) und passt die App-Datenbank an; `.env`, `storage/` und die App-Datenbank bleiben, die bisherige Version bleibt als Sicherung. Scheitert ein Schritt, läuft die bisherige Version weiter. Nach neuen Versionen sieht phpdbadmin höchstens alle 12 Stunden bei GitHub nach; `PHPDBADMIN_UPDATE_CHECK=false` schaltet das ab. Von Version 1.4.0 und älter geht es einmal von Hand — siehe [Deployment](dokumentationen/05-deployment/README.md#aktualisieren).

Installiert mit Git:

```bash
git pull
composer upgrade
```

## Sicherheit

phpdbadmin speichert keine Passwörter von Konten. Zugangsdaten der Verbindungen liegen verschlüsselt in der App-Datenbank — oder gar nicht («nur für diese Sitzung»). Empfehlung: für jede Verbindung ein Datenbankkonto mit genau den nötigen Rechten; phpdbadmin warnt bei Superuser-Konten und Dateirechten. Wer phpdbadmin im Internet betreibt, beschränkt es am besten auf das eigene Netz oder VPN (`PHPDBADMIN_ALLOWED_IPS`) und verlangt Passkeys. Was nach einem Vorfall zu tun ist, steht unter [Betrieb und Sicherheit](dokumentationen/05-deployment/README.md#betrieb-und-sicherheit). Das Bedrohungsmodell steht in [`dokumentationen/02-feasibility/sicherheit-und-bedrohungen.md`](dokumentationen/02-feasibility/sicherheit-und-bedrohungen.md).

## Entwicklung

```bash
composer install && npm ci
composer dev                # Server, Vite und weitere Entwicklungsprozesse
composer ci:local           # Prüfkette wie in der CI, dazu die App-Datenbank auf MariaDB, MySQL, PostgreSQL
```

Die Tests gegen echte Datenbanken erwarten MySQL (Port 3307), MariaDB (3306) und PostgreSQL (5432) mit `root` ohne Passwort, wie in Laravel Herd. Projekt-Dokumentation nach DSDM unter [`dokumentationen/`](dokumentationen/README.md).

## Lizenz

MIT — siehe [LICENSE](LICENSE). © Nguyen Development.
