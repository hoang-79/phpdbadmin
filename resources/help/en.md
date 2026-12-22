## Signing in {#anmelden}

phpdbadmin has no passwords for accounts. You sign in with a **passkey** (fingerprint, face or device PIN) or with a **code by email** that is valid for 10 minutes. Type the code digit by digit or paste it in one go — as soon as all six digits are in, phpdbadmin signs you in. Manage your passkeys under _Account → Security_. Your installation may require a passkey: you then create it the first time you sign in, and the code by email is no longer enough after that.

New accounts are created only by **invitation** from an administrator.

## Connections {#verbindungen}

A connection leads to a database server (MariaDB, MySQL, PostgreSQL) or to an SQLite file. When you create one, phpdbadmin tests it and warns if the database account may do more than necessary (superuser, files on the server).

- **Environment** — _local_, _test_ or _production_: colour, symbol and word in the header always show where you are working.
- **Read-only** — phpdbadmin writes nothing through this connection, not even in the SQL editor.
- **Password for this session only** — phpdbadmin does not store it and asks again after every sign-in.
- Only servers and folders allowed by the installation can be reached (`PHPDBADMIN_ALLOWED_HOSTS`, `PHPDBADMIN_SQLITE_PATHS`).
- **Driver** — MySQL and MariaDB look the same when signing in but do not understand all of each other’s commands. If phpdbadmin reports “Wrong driver”, choose the driver the message names (Laravel Cloud’s MySQL databases, for example, are MySQL, not MariaDB).

## Workspace {#arbeitsbildschirm}

On the left, the **navigator** with databases or schemas, tables and views — `/` puts the focus in its filter. Databases or schemas whose names start the same up to the first `_` are grouped, as in phpMyAdmin: `shop_test` and `shop_live` sit under the folder “shop”. The group holding the open database is expanded; open the others with a click. Create a new database or schema from the **Database** or **Schema** menu above the overview — with MySQL and MariaDB only through a connection without a fixed database name. Hover over a database or schema and a bin appears on the right: it drops it with everything inside — after a preview and only once you type its name. At the top, the **tabs** of open objects and queries. **⌘K** (Windows/Linux: Ctrl+K) opens the command palette: search objects, connections and actions. A schema's **overview** shows tables and views as tiles, as a list with rows and size, or compact; filter, sort and page through them there — phpdbadmin remembers your choice for your account, and the filter per schema.

## Viewing data {#daten}

The grid loads more as you scroll. Combine **filters** with _+ Filter_; the search looks through text columns. For large tables the row count is estimated (≈) — _count exactly_ asks the server. `NULL` is shown in italics and is not the same as empty text.

Foreign keys are links: to the row they point to and, in the row detail, to the rows that point to this one. Clicking the row number or pressing **Space** opens the row detail.

## Changing data {#bearbeiten}

Double-click, **Enter** or **F2** edits a cell; in the row detail you edit the whole row. Nothing is written right away: changed cells are marked and a bar at the bottom counts the changes.

1. **Preview** shows every statement with its values — and which rows `ON DELETE CASCADE` would delete as well.
2. **Apply** writes everything in one transaction: if a statement does not hit exactly one row, nothing is written.
3. **Undo** restores the previous state — as long as nobody has changed the rows in the meantime.

On **production** you confirm by typing the name of the connection. Tables without a primary key and views are read-only.

## Temporary write access {#schreibschutz}

A read-only connection can be unlocked for **15 minutes** — in the connection menu, with a reason. Reason and end are recorded in the audit log. This requires the _write_ permission; _lock again_ ends it immediately.

## SQL editor {#sql}

**⌘↩** runs the statement under the cursor, **⇧⌘↩** runs all. Every statement has a time limit (30 seconds by default) and a row limit (1,000); _Cancel_ stops it on the server. Statements that destroy data or structure (`DROP`, `TRUNCATE`, `DELETE` without `WHERE` …) need a confirmation.

The **history** keeps your queries for 90 days; saved queries stay until you delete them.

**⌘E** explains the statement under the cursor: the plan appears as a tree with estimated rows and costs, plus hints such as «full scan of a large table». _Measure with ANALYZE_ actually runs a reading statement for this.

With **Ask AI**, Claude writes a statement from your question — if the installation has turned it on and you have added your own key under _Account → AI help_. Only your question and the schema (tables, columns, types, keys) are sent, never data. The suggestion lands in the editor; it only runs when you run it.

## Views, routines and diagram {#objekte}

Besides tables, the navigator lists views, routines, triggers, events, sequences and types. You can view, copy and open their definition in the editor and — with the _write_ permission — change or drop them; with a preview first, as when changing data.

The **relationship diagram** of a schema shows the tables with their foreign keys. Boxes can be moved and the view zoomed; _As SVG_ downloads the picture. With very many tables you choose which ones appear.

## Changing structure {#struktur}

_Alter table_ on the Structure page: add, change, rename and drop columns; indexes and foreign keys. The preview shows the SQL exactly as it will run. MySQL and MariaDB run structure changes statement by statement and cannot roll them back — the preview says so. Dropping, emptying and removing columns with data require the table name. _More actions_ renames, copies, empties or drops a table.

_More actions_ of a table: rename and **move to another database or schema**, copy (also there), empty, drop. For MySQL and MariaDB also **table options** (engine, character set and collation — optionally converting the existing columns —, next counter value) and, in the _Database_ menu, the **character set and collation** of the whole database. Everything with a preview of the exact SQL.

## Comparing and migrations {#vergleich}

_Compare schemas_ (in the connection overview) sets two schemas side by side — also between MySQL, MariaDB, PostgreSQL and SQLite — and creates a change script in the target's dialect. Nothing runs: you copy the script or open it in the target's SQL editor.

_Laravel migration_ on the Structure page creates a migration file for a Laravel project from a table.

## Export and import {#export-import}

From the _Database_ menu of a database, under _More actions_ of a table, from the connection menu or with _Export_ in a table's header: **CSV**, **JSON** or **SQL**. Large exports run in the background; the file is ready to download for 24 hours. The number of exports and backups an account can start per hour and day is limited; every export appears in the log.

When **importing** a CSV file you map the columns and do a **dry run** first — it lists failing rows with their line number and writes nothing. An SQL file is executed statement by statement.

**Back up and restore** (_Database_ menu) uses the server’s own tools — `mysqldump` or `mariadb-dump`, `pg_dump` and `sqlite3` — and restores such a backup.

## Server administration {#server}

In the connection menu under _Server_: overview, running **processes** (end them), **variables**, **accounts and privileges** and **maintenance**: update statistics (`ANALYZE`), rebuild tables (`OPTIMIZE TABLE`), free space (`VACUUM`), check integrity (`CHECK TABLE`, `PRAGMA integrity_check`), repair (`REPAIR TABLE` — only MyISAM, Aria, ARCHIVE and CSV; InnoDB reports this as a note), checksum (`CHECKSUM TABLE`) and rebuild indexes (`REINDEX`). Quicker via the _Maintenance_ submenu in the _Database_ menu or on each table — the kind, database and table are then already chosen. Every change shows its SQL first and is recorded in the audit log afterwards. Changes need the _manage_ permission and a connection that is not read-only.

## Connections over SSH {#ssh}

A database server that can only be reached through an SSH server: turn on _SSH tunnel_ in the connection form and enter the SSH host, user and private key (pasted and stored encrypted, or as a file in an allowed folder). On the first connection phpdbadmin remembers the host key and shows its fingerprint; if it changes later, phpdbadmin no longer connects.

If phpdbadmin runs locally with Laravel Herd, the form suggests the Herd services and the databases of your Herd sites.

## Accounts, permissions and audit log {#konten}

Each connection has three permissions that build on each other: **read**, **write**, **manage**. Personal connections are visible only to their owner; administrators share connections with other accounts.

The **audit log** (administration) records every writing action — who, when, on which connection, with which SQL. Values appear there only as placeholders.

Under _Account → Sessions_ you see where your account is signed in and end other sessions — for example on a lost device.

## Updating {#aktualisieren}

When a new version is out, the account menu of administrators shows a dot. _Administration → Update_ tells you what is new, and **Update to …** does the rest: phpdbadmin downloads the new version, verifies its signature and checksum, replaces the program and updates the app database. While the program is being replaced, phpdbadmin is unavailable to everyone else for a few seconds; keep the page open until all four steps are done.

The settings in `.env`, the app database and the files under `storage` stay as they are. If a step fails, the previous version keeps running; after a successful update it is kept as a backup under `storage/app/private/aktualisierung`. If you installed phpdbadmin with Git, update on the console with `git pull` and `composer upgrade`.

## Keyboard shortcuts {#kuerzel}

**?** shows all shortcuts. The most important: **⌘K** command palette, **/** filter the navigator, **⌘↩** run statement, **⌘E** explain statement, **Enter** or **F2** edit a cell, **Esc** cancel.
