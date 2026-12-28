# Deploying Choosology to DreamHost

Flow: commit -> `deploy/deploy.sh staging` -> check https://staging.choosology.com -> `deploy/deploy.sh production`.
Production only ever receives the exact commit that is on staging.

What a deploy does:
1. `git archive` of one commit (uncommitted edits never ship; `export-ignore` paths in `.gitattributes`, such as tests, SQL dumps, docs and dev tooling, are left out).
2. Uploads it over SSH and checks every PHP file with **DreamHost's PHP** (`PHP_BIN`). Any syntax error stops the deploy before anything changes.
3. Shows what would be new / changed / **deleted** on the server and asks you to confirm (type `yes` for staging, `production` for production).
4. Snapshots the live code, upgrades the database (`scripts/upgrade_database.php` from the new release: it only adds, so the live code keeps working; if it fails, the deploy stops there), then applies the changes. Protected paths are never touched: `pics/ storage/ .well-known/ .dh-diag stats/ connect.local.php` plus `PROTECT_EXTRA`.
5. Records the commit (`deploy/deploy.sh status`) and, for production, tags it `deploy-YYYYMMDD-HHMM`.

`deploy/deploy.sh rollback production` restores the snapshot taken before the last deploy (the last 10 are kept in `~/choosology-deploy/snapshots/`).
`deploy/deploy.sh diff staging` shows what would change without changing anything.
Run all commands from Git Bash in the repo folder.

## One-time setup

### 1. SSH access from this PC
- DreamHost panel -> Websites -> Manage Websites -> choosology.com -> confirm the **SFTP/SSH user** (the one whose home holds `choosology.com/`), and make sure its type is **Shell**.
- In Git Bash: `ssh-keygen -t ed25519 -f ~/.ssh/dreamhost -C choosology-deploy` (a passphrase is fine: `deploy.sh` asks for it once per run, and forgets the key when it ends).
- Install the key: `cat ~/.ssh/dreamhost.pub | ssh USER@choosology.com "mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"`
- Add to `~/.ssh/config`:
  ```
  Host choosology.com
      User USER
      IdentityFile ~/.ssh/dreamhost
  ```
- Check: `ssh choosology.com 'ls; ls /usr/local/bin/php-*'`. Note which `php-8.x` matches the PHP version the panel shows for choosology.com.

### 2. Production config file (outside the web root), with the CURRENT password
The new code has no credentials in it, so this file must exist before the first deploy. Keep the current database password in it for now (step 6 rotates it without downtime).
```
ssh choosology.com
mkdir -p ~/choosology-config && chmod 700 ~/choosology-config
nano ~/choosology-config/choosology.com.php      # contents below
chmod 600 ~/choosology-config/choosology.com.php
```
```php
<?php
return [
	'env' => 'production',
	'host' => 'mysql.cyocyoa.com',
	'user' => 'luser',
	'password' => 'CURRENT-PASSWORD',
	'pics_root' => '/home/USER/choosology.com/pics',
];
```

### 3. Staging site + database
- Panel -> Websites -> **Add website** -> `staging.choosology.com`, same SSH user, **same PHP version** as production. Add the free Let's Encrypt certificate.
- Panel -> MySQL Databases -> create database `choosology_staging` with its **own** database user and password (on the same MySQL hostname or a new one).
- `nano ~/choosology-config/staging.choosology.com.php`, then `chmod 600` it:
```php
<?php
return [
	'env' => 'staging',
	'host' => 'MYSQL-HOSTNAME',
	'user' => 'STAGING-DB-USER',
	'password' => 'STAGING-DB-PASSWORD',
	'database' => 'choosology_staging',
	'pics_root' => '/home/USER/staging.choosology.com/pics',
	'staging_key' => 'LONG-RANDOM-STRING',          // visit once with ?staging_key=... (sets a 90-day cookie)
	'mail_redirect_to' => 'YOUR-EMAIL',             // staging emails go here instead of to users
];
```

Both sites keep their sign-ins in a folder of their own beside these files (`sessions-<site dir>`), made by itself on the first visit; `'session_dir'` in the config moves it. If the error log says `cannot use the session folder`, sign-ins still work but end after about 24 idle minutes.

### 4. Local deploy settings
`cp deploy/deploy.conf.example deploy/deploy.local.conf` (git-ignored) and set `DEPLOY_SSH` (e.g. `choosology.com` if you used the ssh config above), `PHP_BIN` (e.g. `/usr/local/bin/php-8.3`), and the two directory names. Then `deploy/deploy.sh check`.

### 5. First deploys
1. `deploy/deploy.sh refresh-staging`: copies the production database and pictures into staging (production is only read).
2. `deploy/deploy.sh staging`, then open `https://staging.choosology.com/?staging_key=...` and click through: log in, play, edit, upload a picture, request a password reset (the email should arrive at `mail_redirect_to`).
3. `deploy/deploy.sh production`. **On this first run, read the DELETED list carefully**: it removes everything in the web root that is not part of the release (old manual uploads such as `phpinfo.php`, `oldstuff/`, SQL dumps, the backup zip). If anything listed must stay on the server, add it to `PROTECT_EXTRA` and run again.

### 6. Rotate the exposed database password (no downtime)
The old password is in public git history, so treat it as compromised. Once production runs the new code (step 5):
1. Panel -> MySQL Databases -> user `luser` -> change the password.
2. Immediately update `'password'` in `~/choosology-config/choosology.com.php`.
3. Check https://choosology.com loads. Check MySQL's allowed hosts for that user too: restrict them to DreamHost if it allows `%`.

## Notes
- Server layout: `~/choosology-config/` (secrets, mode 700/600), `~/choosology-deploy/` (releases, snapshots, history), `~/choosology.com/` and `~/staging.choosology.com/` (web roots).
- Scripts in `scripts/*.php` refuse web requests; run them over SSH with the same PHP, e.g. `/usr/local/bin/php-8.3 ~/choosology.com/scripts/run_digests.php`.
- Database changes are one step, listed in `lib/schema-upgrade.php`. The deploy runs it before the new code goes live and prints what it did; read any `WARNING` line (for example two accounts with the same name). If the database is ever behind anyway (an older copy was imported), run `scripts/upgrade_database.php --force`. Staging catches problems first because it runs on a copy of production data (`refresh-staging` before testing a database change).
