# DreamHost shared deploy notes

This build is designed for a shared DreamHost account. It uses normal static
files plus PHP endpoints in `api/`; it does not require Node, a reverse proxy, or
a long-running process.

## Command-line deployment

Run from this directory (the Git repository is here, inside the workspace):

```sh
cp deploy.example.json .deploy.local.json
# Edit .deploy.local.json with your SSH username and domain directory.
python3 tools/deploy.py --plan
python3 tools/deploy.py --check
python3 tools/deploy.py
python3 tools/deploy.py --apply
```

If `.deploy.local.json` already exists, keep it rather than copying over it.
The local configuration is Git-ignored. The migrated machine has a known-host
entry for `YOUR_DREAMHOST_HOST`; confirm that it is still your server.
The configured account needs DreamHost shell access and rsync, as well as SSH
key authentication or an available SSH agent. An optional `identity_file` in
the JSON configuration selects an existing private key. Passwords are never
stored by the script. If you have only an SFTP account, enable shell access for
this workflow, or upload the files listed by `--plan` with an SFTP client.

This machine now has a dedicated key at `~/.ssh/gopt_dreamhost_ed25519`, selected
by its local config. Install its public half once from your terminal, entering
the DreamHost account password at the SSH prompt:

```sh
ssh-copy-id -i ~/.ssh/gopt_dreamhost_ed25519.pub YOUR_USERNAME@YOUR_DREAMHOST_HOST
```

The key has no passphrase to support unattended deployments. Keep its private
file on this machine; the `.pub` file is the part installed on the server. The
public key was installed on 2026-10-04. Key-only authentication, the writable
`/home/USERNAME/gopt.poker/` destination, and remote rsync were verified. A full
53-file deployment dry run succeeded; it reported timestamp differences only,
with no file-content differences or missing files. No upload was performed.

`--plan` lists files without connecting. `--check` checks SSH authentication,
directory writability, and remote rsync. With no action flag, the script runs an
rsync dry run; only `--apply` uploads. Host-key verification remains enabled.

Uploads always use `gopt-site-production/`, never `rebrands/` or the workspace
landing page. The manifest includes the PHP API, `.htaccess`, published pages,
JavaScript, CSS, public assets/files, VERSION, and `data/GOPTdatav2.csv`. It
excludes local tools, migration notes, page backups, spreadsheets, night-summary
evidence, Git metadata, private credential files, and runtime stores.
`api/admin-config.php` is a credential-free loader; deployment preserves the
private server configuration outside the web root. Review the dry run first.

The script does not delete remote files. Replaced files are saved outside the
web root under `/home/USERNAME/gopt-code-backups/TIMESTAMP/`. These are code
backups, not backups of live history or matrix data. To restore one, inspect its
contents and copy the desired files back over SSH/SFTP. Deployment updates
files individually; it is not an atomic release switch. Backups need periodic
manual retention cleanup.

After uploading, check the public responses without a browser:

```sh
curl --fail --silent --show-error https://gopt.poker/VERSION
curl --fail --silent --show-error https://gopt.poker/api/history/current
curl --fail --silent --show-error https://gopt.poker/api/matrix
```

## Migration findings (2026-10-04)

The canonical directory retained its original `.git` history (93 commits at
inspection), despite the workspace parent not being a repository. The public
GitHub remote is now `https://github.com/1minus1/gopt.poker.git` (`origin`), with
`main` and release tags pushed. Old deployment ZIPs remain under `deploy/`. Migration
notes and these DreamHost instructions survived, but no old deployment script,
SSH config, or private key file was found in the project or `~/.ssh/`.

## What to upload

Upload the site files into the `gopt.poker` web directory, including:

- `index.html`, `record.html`, `matrix.html`, `upload.html`, `rules.html`, `technote.html`
- `styles.css`, `record.js`, `matrix.js`, `wachs-action.js`
- `.htaccess`
- `router.php` if you want local PHP testing with `php -S`
- `api/`
- `assets/`
- `files/`

Do not upload local-only folders such as `deploy/`, `.history-store/`,
`gopt-history-store/`, or `gopt-matrix-store/`.

## History storage

By default, the PHP backend creates this folder beside the web root:

```text
../gopt-history-store/
```

For a DreamHost domain directory like:

```text
/home/USERNAME/gopt.poker/
```

the default history store becomes:

```text
/home/USERNAME/gopt-history-store/
```

That keeps the version database outside the public web directory. If DreamHost
permissions block automatic creation, create the folder once over SSH/SFTP and
make sure the PHP user can write to it.

The first request seeds the history store from `data/GOPTdatav2.csv`. The live
pages and Admin tools only support that v2 CSV format.

## Matrix storage

The Matrix page creates a separate public-editable JSON store beside the web
root:

```text
/home/USERNAME/gopt-matrix-store/matrices.json
```

If automatic folder creation is blocked, create `/home/USERNAME/gopt-matrix-store/`
over SSH/SFTP and make sure PHP can write to it.

## Admin password

No default admin usernames or password hashes are stored in Git. On production,
`api/admin-config.php` loads `/home/USERNAME/gopt-admin-config.php`, outside the
web root (permissions `0600`). The private file returns an `admins` array of
`username` and `password_hash` pairs. It must never be committed or uploaded as
a public asset. Locally, the loader can use Git-ignored `.admin.local.php`.
`GOPT_ADMIN_CONFIG_FILE` can select another private file. Environment overrides
remain available:

```text
GOPT_ADMIN_USERNAME
GOPT_ADMIN_PASSWORD_HASH
GOPT_SECONDARY_ADMIN_USERNAME
GOPT_SECONDARY_ADMIN_PASSWORD_HASH
```

With no private configuration or environment settings, admin authentication
is disabled. Tests generate temporary random credentials each run.

`GOPT_ADMIN_PASSWORD_HASH` may be either the supported `pbkdf2_sha256$...` format
or a PHP `password_hash()` value. Use HTTPS for the public site because Admin and
Record submit credentials.

## Verify after upload

Open these URLs:

```text
https://gopt.poker/
https://gopt.poker/api/history/current
https://gopt.poker/api/history/versions
https://gopt.poker/record.html
https://gopt.poker/matrix.html
https://gopt.poker/api/matrix
https://gopt.poker/upload.html
```

The direct PHP files such as `/api/history-current.php` also work, but the site
uses the cleaner API routes above.

## Credential cleanup

Embedded admin settings and shared test logins were removed from all branches
and release tags. DreamHost connection details were replaced with placeholders.
Existing clones must be replaced with a fresh clone of the rewritten history
before contributing, to avoid restoring removed credentials. Production admin
settings live only in the private server configuration. GitHub may retain old
commit URLs or cached copies after a rewrite; rotate affected admin passwords
if those hashes have been shared, and contact GitHub Support for cached sensitive
data removal when needed.

### PROBABLE maximum attendance migration (issue #3)

Deploy `api/matrix-lib.php` first: legacy `IN` is accepted as an input alias,
while all reads, imports, writes and attendance exports use `PROBABLE` with
weight 1. Then deploy `matrix.js`, `matrix.html`, `styles.css`, `index.html` and `rules.html`.
The Matrix HTML cache versions ensure browsers fetch the new selector and styles.
Browser previews retain `gopt.matrix.localPreview.v1` and migrate its saved
responses in place; their matrix metadata and unanswered entries are preserved.

Install `tools/migrate-matrix-statuses.php` in a maintenance directory **outside
the public site**. Set `GOPT_SITE_ROOT` to the site's absolute server path and
optionally `GOPT_MATRIX_STORE_DIR` to the existing store directory. Run with PHP
without arguments for a dry run, then with `--apply` to persist the conversion.
It reads under the same exclusive `matrices.lock` as normal writes, creates a
private byte-for-byte `.before-probable-*.bak` beside `matrices.json`, and replaces
the store atomically. It changes only legacy IN response values, including closed
and locked matrices. Re-running after conversion changes nothing. The result
reports counts and the backup path, without printing player data.

For rollback, pause Matrix writes, take the same exclusive lock and atomically
restore that backup; restoring a backup after later edits would discard those
edits. Roll back site code from its deployment backup if restoring the old status
model. History stores and archival backups are never rewritten by this migration.

Validate with `node tools/test-matrix-page.js`,
`php tools/test-matrix-status-migration.php`, and
`python3 tools/test-matrix-api.py`. These cover real client calculations and saved
previews, import normalization, stale HTTP requests and persisted output, invalid
status rejection, metadata preservation, backup integrity, idempotence and a
concurrent writer holding the existing store lock.

### Shared Matrix visibility (issue #5)

Matrices now include `hiddenDateIds` and `hiddenPlayers`. Older stores and
backups default to empty lists; exports and restores retain these settings.
No runtime-store migration is required. Deploy both `api/matrix-lib.php` and
`api/matrix.php` before the updated Matrix client, HTML and stylesheet.

Any visitor may hide or restore dates and players. Dates can be hidden only in
matrices with more than two proposed dates, and one must remain visible. The
`update_visibility` API applies individual hide/restore operations under the
existing exclusive store lock, preserving concurrent changes. Visibility may
be changed on closed matrices and never changes attendance timestamps, responses,
or delta locks. All totals, best dates, Standings projections and attendance CSV
exports continue to include hidden rows and columns.

`update_response` now patches submitted dates: omitted dates remain unchanged;
an explicit empty status clears that date. This preserves hidden and past-date
responses while the client submits only changed draft values. Shared visibility
errors remain errors, rather than silently falling back to browser-only saving.

Validation: run the existing Matrix page, migration and HTTP tests plus
`php tools/test-matrix-visibility.php` and `node tools/test-matrix-visibility.js`.
Browser verification should cover hiding to one column, hiding players, restoring
all, persisted visibility on reload, and unsaved drafts surviving hide/restore.

## ChatGOPT configuration

Deploy includes `chat.html`, `chat.css`, `chat.js`, and the chat PHP endpoints.
Keep `gopt-chat-config.php` and `gopt-chat-store/` beside the domain directory,
outside its web root. See [CHATGOPT.md](CHATGOPT.md). The loader can also use
`OPENAI_API_KEY`; the browser never receives that credential.

### Event-day Matrix editing (issue #7)

Matrix dates were treated as closed from the start of their own day, so a
matrix could not be edited, delta-locked or usefully created on the day of
the event. Today (America/New_York) is now open on both the server
(`api/matrix-lib.php`) and the client (`matrix.js`); dates close the following
day. Deploy `api/matrix-lib.php`, `matrix.js` and `matrix.html` together (the
script cache version changed). No store migration is needed.

Validation: `php tools/test-matrix-event-day.php` and
`node tools/test-matrix-event-day.js`, plus the existing Matrix tests.
