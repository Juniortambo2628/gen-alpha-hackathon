#!/usr/bin/env bash
# Lets the app send email (staff email check, password confirmations) through the server's own mail
# program, signed with DKIM, at no cost. Run as root on the VPS:
#   bash /home/dev/web/genalpha.okjtech.co.ke/app/current/scripts/server-mail-setup.sh [your@email for a test]
# It is safe to run again. At the end it prints the three DNS records to add at Truehost.
# Mail goes to sendmail with -t (no SMTP dialogue): Hestia's exim refuses the "-bs" mode's
# HELO [127.0.0.1] ("HELO contains an IP address and does not match PTR").
set -euo pipefail
DOMAIN=genalpha.okjtech.co.ke
HUSER=dev
APP=/home/dev/web/$DOMAIN/app
export PATH="$PATH:/usr/local/hestia/bin"
[ "$(id -u)" -eq 0 ] || { echo "Run this as root."; exit 1; }

echo "1. Mail program"
if ! systemctl is-active --quiet exim4; then
  echo "   exim4 is not running. Hestia installs it with mail support; without it this cannot work." ; exit 1
fi
echo "   exim4 is running."

echo "2. Hestia mail domain with DKIM signing"
if v-list-mail-domain "$HUSER" "$DOMAIN" >/dev/null 2>&1; then
  echo "   $DOMAIN already exists as a mail domain."
else
  v-add-mail-domain "$HUSER" "$DOMAIN" no no yes
  echo "   Added $DOMAIN."
fi
# Makes the key if the domain has none yet; says so and carries on if it already has one.
v-add-mail-domain-dkim "$HUSER" "$DOMAIN" >/dev/null 2>&1 && echo "   DKIM key made." || echo "   DKIM key already there."

echo "3. App settings"
bash "$APP/current/scripts/server-env.sh" \
  MAIL_MAILER sendmail \
  MAIL_SENDMAIL_PATH "/usr/sbin/sendmail -t -i" \
  MAIL_FROM_ADDRESS "no-reply@$DOMAIN" \
  MAIL_FROM_NAME "Toto Tech Fest Hackathon"

IP=$(curl -4 -s --max-time 5 https://api.ipify.org || hostname -I | awk '{print $1}')
DKIM=$(v-list-mail-domain-dkim-dns "$HUSER" "$DOMAIN" plain 2>/dev/null | grep '^mail\._domainkey' | sed -e 's/^.*TXT[[:space:]]*//' -e 's/"//g')

cat <<DNS

4. Add these at Truehost: cPanel > Zone Editor > okjtech.co.ke > + Add Record (type TXT for all three)

   Name:  $DOMAIN.
   Value: v=spf1 a ip4:$IP ~all

   Name:  mail._domainkey.$DOMAIN.
   Value: $DKIM

   Name:  _dmarc.$DOMAIN.
   Value: v=DMARC1; p=none

   If the DKIM value above is empty, run:  v-list-mail-domain-dkim-dns $HUSER $DOMAIN
DNS

if [ "${1:-}" != "" ]; then
  echo
  echo "5. Test email to $1"
  cd "$APP/current" && sudo -u dev /usr/bin/php8.3 artisan genalpha:mail-test "$1"
fi
