# Server setup runbook: genalpha.okjtech.co.ke

One-time setup of the Truehost VPS (`vps1.okjtech.co.ke`, Debian 12, Hestia) for this app.
After this, every push to `main` builds in GitHub Actions and deploys over SSH as `dev`.

Secrets (APP_KEY, database password, tokens, demo passwords) are **never** in this file or the repo.
They are pasted to the owner in chat; wherever this file says `<…>`, use the value from that chat message.

Commands were checked against the HestiaCP source (`bin/v-*`, `func/domain.sh`).

Machines:
- **LAPTOP** = your Windows laptop, in **PowerShell**.
- **VPS** = `ssh root@vps1.okjtech.co.ke`, as `root`.

---

## 1. DNS (do this first, it takes time to propagate)

1. **VPS**: find the public IPv4.
   ```bash
   curl -4 ifconfig.me
   ```
   Expect one IP, for example `203.0.113.10`. Note it as `<VPS_IP>`.
2. In **Truehost cPanel → Zone Editor → okjtech.co.ke → + A Record**:
   - Name: `genalpha` (cPanel shows `genalpha.okjtech.co.ke.`)
   - TTL: `300`
   - Address: `<VPS_IP>`
3. **LAPTOP** or **VPS**: check that it resolves (can take 5 to 30 minutes).
   ```bash
   dig +short genalpha.okjtech.co.ke
   ```
   On Windows: `Resolve-DnsName genalpha.okjtech.co.ke -Type A`. Expect `<VPS_IP>`.

## 2. Web domain and PHP 8.3 (VPS, root)

1. Create the web domain for user `dev`:
   ```bash
   v-add-web-domain dev genalpha.okjtech.co.ke
   ```
   No output means success.
2. Check that PHP 8.3 is installed as a backend:
   ```bash
   v-list-web-templates-backend | grep PHP-8_3 || v-add-web-php 8.3
   ```
   Expect `PHP-8_3` in the list (the second command installs it if it is missing).
3. Check the PHP extensions Laravel needs. Expect 8 lines:
   ```bash
   php8.3 -m | grep -i -x -E 'mbstring|xml|curl|zip|bcmath|intl|gd|pdo_mysql'
   ```
   Only if fewer than 8 lines appear:
   ```bash
   apt-get update && apt-get install -y php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd php8.3-mysql
   ```
   Also make sure `rsync` is installed (the deploy uses it):
   ```bash
   command -v rsync || apt-get install -y rsync
   ```
4. Create a PHP-FPM template that lets PHP read the release folders under `app/`, and that keeps the
   path cache short so a new release is picked up straight away. The name must end in `PHP-8_3`
   (Hestia reads the PHP version from the end of the name).
   ```bash
   cd /usr/local/hestia/data/templates/web/php-fpm
   cp PHP-8_3.tpl laravel-PHP-8_3.tpl
   sed -i 's#/home/%user%/web/%domain%/public_html:#/home/%user%/web/%domain%/public_html:/home/%user%/web/%domain%/app:#' laravel-PHP-8_3.tpl
   printf '\nphp_admin_value[realpath_cache_ttl] = 2\n' >> laravel-PHP-8_3.tpl
   grep -E 'open_basedir|realpath' laravel-PHP-8_3.tpl
   ```
   Expect the `open_basedir` line to contain `/web/%domain%/app:`, plus the `realpath_cache_ttl` line.
5. Use it for this domain:
   ```bash
   v-change-web-domain-backend-tpl dev genalpha.okjtech.co.ke laravel-PHP-8_3
   ```

## 3. SSL (VPS, root, only once DNS resolves to the VPS)

```bash
v-add-letsencrypt-domain dev genalpha.okjtech.co.ke
```
No output means success. If it fails with a DNS or validation error, wait for step 1.3 to show the IP and retry.

## 4. Database (VPS, root)

```bash
v-add-database dev genalpha genalpha '<DB_PASSWORD>' mysql
```
Hestia adds the user prefix: the database is `dev_genalpha` and the user is `dev_genalpha`.

## 5. SSH deploy access

1. **LAPTOP (PowerShell)**: make a deploy key with no passphrase.
   ```powershell
   ssh-keygen -t ed25519 -C "genalpha-deploy" -f $env:USERPROFILE\.ssh\genalpha_deploy -N '""'
   Get-Content $env:USERPROFILE\.ssh\genalpha_deploy.pub
   ```
   Copy the single line that starts with `ssh-ed25519`.
2. **VPS**: give `dev` a shell and add the key (paste the line between the single quotes):
   ```bash
   v-change-user-shell dev bash
   v-add-user-ssh-key dev 'ssh-ed25519 AAAA…paste…the…line genalpha-deploy'
   grep -E '^Port' /etc/ssh/sshd_config || echo "Port 22 (default)"
   ```
   Note the SSH port (`<SSH_PORT>`).
3. **LAPTOP (PowerShell)**: test it.
   ```powershell
   ssh -i $env:USERPROFILE\.ssh\genalpha_deploy -p <SSH_PORT> dev@vps1.okjtech.co.ke "whoami; php8.3 -v | head -1"
   ```
   Expect `dev` and `PHP 8.3.x`.

## 6. Release folders and the shared `.env` (VPS, root)

1. Create the zero-downtime layout and a placeholder release:
   ```bash
   D=/home/dev/web/genalpha.okjtech.co.ke
   mkdir -p $D/app/releases/initial/public $D/app/shared/storage/app/public \
     $D/app/shared/storage/framework/cache/data $D/app/shared/storage/framework/sessions \
     $D/app/shared/storage/framework/views $D/app/shared/storage/logs
   echo '<!doctype html><title>GenAlpha</title><p>Deploying soon.</p>' > $D/app/releases/initial/public/index.html
   ln -sfn $D/app/releases/initial $D/app/current
   ```
2. Write the shared `.env`. The full file, with the secrets filled in, is in the chat message. The template is below:
   ```bash
   cat > /home/dev/web/genalpha.okjtech.co.ke/app/shared/.env <<'EOF'
   APP_NAME="GenAlpha Hackathon"
   APP_ENV=production
   APP_KEY=<APP_KEY>
   APP_DEBUG=false
   APP_URL=https://genalpha.okjtech.co.ke
   APP_TIMEZONE=Africa/Nairobi

   LOG_CHANNEL=stack
   LOG_STACK=daily
   LOG_LEVEL=warning

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=dev_genalpha
   DB_USERNAME=dev_genalpha
   DB_PASSWORD=<DB_PASSWORD>

   SESSION_DRIVER=database
   SESSION_LIFETIME=480
   SESSION_SECURE_COOKIE=true
   CACHE_STORE=database
   QUEUE_CONNECTION=database
   MAIL_MAILER=log

   SMS_DRIVER=log
   AFRICASTALKING_USERNAME=
   AFRICASTALKING_API_KEY=
   AFRICASTALKING_FROM=
   SHOW_CONSENT_LINK_ON_SCREEN=true

   WALL_TOKEN=<WALL_TOKEN>
   DEPLOY_HOOK_TOKEN=<DEPLOY_HOOK_TOKEN>

   DEMO_ORGANISER_PASSWORD=<DEMO_ORGANISER_PASSWORD>
   DEMO_SAFEGUARDING_PASSWORD=<DEMO_SAFEGUARDING_PASSWORD>
   DEMO_JUDGE_PASSWORD=<DEMO_JUDGE_PASSWORD>
   DEMO_MENTOR_PASSWORD=<DEMO_MENTOR_PASSWORD>
   EOF
   ```
3. Hand everything to `dev` and lock the `.env`:
   ```bash
   chown -R dev:dev /home/dev/web/genalpha.okjtech.co.ke/app
   chmod 640 /home/dev/web/genalpha.okjtech.co.ke/app/shared/.env
   ```
   Composer is **not** needed on the server: `vendor/` and the built assets come from GitHub Actions.

## 7. Document root and cron (VPS, root)

1. Point the site at `app/current/public` by replacing `public_html` with a symlink.
   (Hestia's `v-change-web-domain-docroot` resolves symlinks and stores the real path, so it would
   stick to one release. Hestia's rebuild does not recreate `public_html`, so a symlink survives it.)
   ```bash
   D=/home/dev/web/genalpha.okjtech.co.ke
   mv $D/public_html $D/public_html.hestia-default
   ln -s $D/app/current/public $D/public_html
   chown -h dev:dev $D/public_html
   v-rebuild-web-domain dev genalpha.okjtech.co.ke
   ls -la $D/public_html && curl -sk https://genalpha.okjtech.co.ke | head -3
   ```
   Expect `public_html -> …/app/current/public` and the "Deploying soon" placeholder.
2. Add the cron jobs for `dev` (the scheduler, and a queue worker that exits when the queue is empty):
   ```bash
   v-add-cron-job dev '*' '*' '*' '*' '*' 'cd /home/dev/web/genalpha.okjtech.co.ke/app/current && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1'
   v-add-cron-job dev '*' '*' '*' '*' '*' 'cd /home/dev/web/genalpha.okjtech.co.ke/app/current && /usr/bin/php8.3 artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1'
   v-list-cron-jobs dev
   ```

## 8. GitHub Secrets

Go to **github.com/Juniortambo2628/gen-alpha-hackathon → Settings → Secrets and variables → Actions → New repository secret**, and add:

| Name | Value |
|---|---|
| `SSH_HOST` | `vps1.okjtech.co.ke` |
| `SSH_PORT` | `<SSH_PORT>` from step 5.2 (usually `22`) |
| `SSH_USER` | `dev` |
| `SSH_PRIVATE_KEY` | The whole private key. **LAPTOP**: `Get-Content $env:USERPROFILE\.ssh\genalpha_deploy -Raw \| Set-Clipboard`, then paste. It starts with `-----BEGIN OPENSSH PRIVATE KEY-----`. |

## 9. Final check

1. Go to **Actions → Deploy → Run workflow** (branch `main`), or push any commit.
2. When it is green:
   ```bash
   curl -I https://genalpha.okjtech.co.ke
   ```
   Expect `HTTP/2 200`.
3. If it fails, the log is in the Actions run. On the VPS: `tail -50 /home/dev/web/genalpha.okjtech.co.ke/app/shared/storage/logs/laravel-*.log`.

## Rollback

```bash
ssh dev@vps1.okjtech.co.ke
cd /home/dev/web/genalpha.okjtech.co.ke/app && ls releases
ln -sfn "$PWD/releases/<previous>" current.tmp && mv -T current.tmp current
```

## Email (staff email check), free through the server's own mail program

1. On the VPS as root (safe to run again; the address at the end gets a test email):
   ```bash
   bash /home/dev/web/genalpha.okjtech.co.ke/app/current/scripts/server-mail-setup.sh you@example.com
   ```
2. Add the three TXT records it prints (SPF, DKIM, DMARC) at Truehost: cPanel → Zone Editor → okjtech.co.ke.
   Use the Zone Editor screen. If you use `uapi DNS mass_edit_zone` in cPanel's Terminal instead, every `+` in the
   DKIM key must be written `%2B`, because the command line decodes `+` as a space and breaks the key (Gmail then
   reports "dkim=neutral (invalid public key)").
   Done 6 Dec 2026: SPF, DKIM and DMARC all pass at Gmail, and the test email lands in the inbox.
3. After about 30 minutes, test again:
   ```bash
   cd /home/dev/web/genalpha.okjtech.co.ke/app/current && sudo -u dev php8.3 artisan genalpha:mail-test you@example.com
   ```
   In Gmail, open the email, then **Show original**: SPF, DKIM and DMARC should say PASS.

Any other `.env` value: `bash …/app/current/scripts/server-env.sh KEY value [KEY value …]` sets it and reloads the config.
For Google sign-in: `server-env.sh GOOGLE_CLIENT_ID '…' GOOGLE_CLIENT_SECRET '…'`.
