# The Hatua site: hatua.okjtech.co.ke

The same code as genalpha.okjtech.co.ke runs a second site with Hatua's own look (DECISIONS 123):

- **genalpha.okjtech.co.ke** stays Lawyers Hub's site. It keeps the Toto Tech Fest logo and colours, the partner logos, the
  festival wording and its own database. Nothing in its `.env` changes.
- **hatua.okjtech.co.ke** is the product's own site, with its own database, logins and organisation. It has the Hatua logo
  in the header, Hatua's colours, and no Toto Tech Fest partners, "/ALTF" wording or TOTO watermark. The footer still
  says "Powered by OKJTechnologies".

The setting `HATUA_INSTALL=hatua` in that site's `.env` is what makes it the Hatua site. Leaving it out means GenAlpha.

Until the event builder is in (ROADMAP-V5 B3), the Hatua site's event is the same sample event (the Toto Tech Fest
hackathon copy), shown in Hatua's look. Its organisers can rename it and change its settings from Event settings.

The logo in `public/brand/hatua-logo.png` is the owner's first design (14 Dec) and may still change. To replace it, swap the three
files (`hatua-logo.png` for white pages, `hatua-logo-white.png` for dark ones, `hatua-favicon.png`, 512×512) and push.
An organiser can also upload logos on the Branding page without a deploy.

Secrets are never in this file. Wherever it says `<…>`, make a new value; do not reuse GenAlpha's.

The steps are the ones in `docs/SERVER_SETUP.md`, with `hatua` in place of `genalpha`. Machines:
**VPS** = `ssh root@vps1.okjtech.co.ke`.

## 1. DNS

In **Truehost cPanel → Zone Editor → okjtech.co.ke → + A Record**: Name `hatua`, TTL `300`, Address: the same VPS IP as
`genalpha`. Check: `dig +short hatua.okjtech.co.ke`.

## 2. Web domain, SSL and database (VPS, root)

```bash
v-add-web-domain dev hatua.okjtech.co.ke
v-add-letsencrypt-domain dev hatua.okjtech.co.ke
v-add-database dev hatua hatua '<DB_PASSWORD>' mysql
```
The database and its user are `dev_hatua`. Give the web domain the same PHP-FPM template as GenAlpha's
(SERVER_SETUP step 2.4) so PHP can read the release folders:
```bash
v-list-web-domain dev genalpha.okjtech.co.ke | grep -i backend
v-change-web-domain-backend-tpl dev hatua.okjtech.co.ke <the same template name>
```

## 3. Release folders and the shared `.env` (VPS, root)

```bash
D=/home/dev/web/hatua.okjtech.co.ke
mkdir -p $D/app/releases/initial/public $D/app/shared/storage/app/public \
  $D/app/shared/storage/framework/cache/data $D/app/shared/storage/framework/sessions \
  $D/app/shared/storage/framework/views $D/app/shared/storage/logs
echo '<!doctype html><title>Hatua</title><p>Deploying soon.</p>' > $D/app/releases/initial/public/index.html
ln -sfn $D/app/releases/initial $D/app/current
```

Write `$D/app/shared/.env`. Start from GenAlpha's (`/home/dev/web/genalpha.okjtech.co.ke/app/shared/.env`), then change:

```dotenv
APP_NAME="Hatua"
APP_KEY=<a new key: php8.3 -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'>
APP_URL=https://hatua.okjtech.co.ke

HATUA_INSTALL=hatua
HATUA_BASE_DOMAIN=hatua.okjtech.co.ke
HATUA_ORGANISATION_NAME="Hatua"
HATUA_ORGANISATION_SLUG=hatua
# Where "Talk to us" on the product page writes to (DECISIONS 127). Left out: okjtech.co.ke's contact page.
HATUA_SALES_EMAIL=<the address for hackathon enquiries>
# Organisations sign themselves up at /start (DECISIONS 131): on by default on the Hatua site. false closes it.
# HATUA_SIGNUP=false
# Paying for plans through Paystack (DECISIONS 132). Left out: no Pay buttons, plans are "Talk to us". Start with the
# test key (sk_test_...) from the Paystack dashboard; swap in the live key once a test payment has gone through.
# In the Paystack dashboard, set the webhook URL to https://hatua.okjtech.co.ke/paystack/webhook.
PAYSTACK_SECRET_KEY=<from the Paystack dashboard, Settings, API keys>

DB_DATABASE=dev_hatua
DB_USERNAME=dev_hatua
DB_PASSWORD=<DB_PASSWORD>

MAIL_FROM_NAME="Hatua"

WALL_TOKEN=<new>
DEPLOY_HOOK_TOKEN=<new>
BACKUP_PASSWORD=<new, or leave out>

DEMO_ORGANISER_PASSWORD=<new>
DEMO_SAFEGUARDING_PASSWORD=<new>
DEMO_JUDGE_PASSWORD=<new>
DEMO_MENTOR_PASSWORD=<new>
```

Keep the mail settings (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_FROM_ADDRESS` …) as GenAlpha's, so mail still passes the
domain's SPF and DKIM. Set `SEED_DEMO_DATA=false` if the Hatua site should start without the sample teens and teams
(the four demo logins are still made, from the passwords above).

```bash
chown -R dev:dev /home/dev/web/hatua.okjtech.co.ke/app
chmod 640 /home/dev/web/hatua.okjtech.co.ke/app/shared/.env
```

## 4. Document root and cron (VPS, root)

```bash
D=/home/dev/web/hatua.okjtech.co.ke
mv $D/public_html $D/public_html.hestia-default
ln -s $D/app/current/public $D/public_html
chown -h dev:dev $D/public_html
v-rebuild-web-domain dev hatua.okjtech.co.ke
v-add-cron-job dev '*' '*' '*' '*' '*' 'cd /home/dev/web/hatua.okjtech.co.ke/app/current && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1'
v-add-cron-job dev '*' '*' '*' '*' '*' 'cd /home/dev/web/hatua.okjtech.co.ke/app/current && /usr/bin/php8.3 artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1'
```

## 5. Turn on the second deploy (GitHub)

The SSH secrets are the same (same server, same `dev` user). Add one **variable**, not a secret:
**Settings → Secrets and variables → Actions → Variables → New repository variable**

| Name | Value |
|---|---|
| `DEPLOY_SITES` | `genalpha.okjtech.co.ke hatua.okjtech.co.ke` |

Every push to `main` then deploys to GenAlpha first, then to Hatua. If GenAlpha's deploy fails, Hatua's is not tried.
Without the variable, only GenAlpha is deployed, as before. To deploy now, use **Actions → Deploy → Run workflow**.

## 6. Check

```bash
curl -I https://hatua.okjtech.co.ke
```
Expect `HTTP/2 200`. The header shows the Hatua logo; genalpha.okjtech.co.ke still shows Toto Tech Fest's.

## 7. Organisations' own addresses (DECISIONS 124)

With `HATUA_BASE_DOMAIN=hatua.okjtech.co.ke`, each organisation's events open at `{its slug}.hatua.okjtech.co.ke`,
and an organisation can add a domain of its own on **Branding → Web address**. Each address shows only that
organisation's events, in its brand. The site's own address works as before.

### Subdomains

1. **DNS** (Truehost cPanel → Zone Editor): one A record, Name `*.hatua`, the same VPS IP. Every subdomain then reaches
   the server.
2. **Hestia** (VPS, root): send them to the Hatua site.
   ```bash
   v-add-web-domain-alias dev hatua.okjtech.co.ke '*.hatua.okjtech.co.ke'
   ```
3. **Certificate**: a certificate for `*.hatua.okjtech.co.ke` needs a DNS check, which Hestia only does for zones it
   manages itself, and okjtech.co.ke is managed at Truehost. Until that moves, add each organisation's subdomain to the
   certificate when it joins:
   ```bash
   v-add-web-domain-alias dev hatua.okjtech.co.ke stmarys.hatua.okjtech.co.ke
   v-add-letsencrypt-domain dev hatua.okjtech.co.ke 'stmarys.hatua.okjtech.co.ke'
   ```
   (`v-add-letsencrypt-domain` takes every alias to cover, comma-separated: list them all each time.)

### An organisation's own domain

On **Branding → Web address**, the organiser types the domain and is shown two records to add where it is managed:

- a **CNAME** from their domain to `hatua.okjtech.co.ke`;
- a **TXT** record at `_hatua.{their domain}` with a code only their organisation has.

**Check the records** looks up the TXT record. Only once it is found is the domain used, so nobody can claim a domain
that is not theirs. Then, on the VPS, add it and its certificate the same way:
```bash
v-add-web-domain-alias dev hatua.okjtech.co.ke hackathon.school.ac.ke
v-add-letsencrypt-domain dev hatua.okjtech.co.ke 'stmarys.hatua.okjtech.co.ke,hackathon.school.ac.ke'
```

### Later: certificates without a step on the server

A web server with on-demand certificates (Caddy's `on_demand_tls`) can get each certificate the first time an
address is opened. Before asking Let's Encrypt, it asks the app whether the address is one of ours:
`https://hatua.okjtech.co.ke/_domains/tls-check?domain=…` answers 200 for the site's own addresses, an
organisation's subdomain and a checked domain, and 404 for anything else. Moving off Hestia's nginx for this is a
server change of its own, for when there are more organisations than adding aliases by hand can keep up with.
