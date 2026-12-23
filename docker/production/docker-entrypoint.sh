#!/bin/bash

# -----------------------------------------------------------------------------
# Easy!Appointments - Online Appointment Scheduler
#
# @package     EasyAppointments
# @author      A.Tselegidis <alextselegidis@gmail.com>
# @copyright   Copyright (c) Alex Tselegidis
# @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
# @link        https://easyappointments.org
# -----------------------------------------------------------------------------

# Outgoing links are rooted at BASE_URL. If it has no absolute URL, use the one that Coolify provides to the container.
for base_url_candidate in "${BASE_URL:-}" "${COOLIFY_URL:-}" "${COOLIFY_FQDN:-}"; do
    base_url_candidate="${base_url_candidate%%,*}"

    if [[ "${base_url_candidate}" =~ ^https?://[^/] ]]; then
        BASE_URL="${base_url_candidate}"
        break
    fi
done

if ! [[ "${BASE_URL:-}" =~ ^https?://[^/] ]]; then
    echo "BASE_URL is not an absolute URL; emails and invites will not contain any links." >&2
fi

cat <<EOF >/var/www/html/config.php
<?php
class Config {
    const BASE_URL              = '${BASE_URL}';
    const LANGUAGE              = '${LANGUAGE}';
    const DEBUG_MODE            = ${DEBUG_MODE};
    const DB_HOST               = '${DB_HOST}';
    const DB_NAME               = '${DB_NAME}';
    const DB_USERNAME           = '${DB_USERNAME}';
    const DB_PASSWORD           = '${DB_PASSWORD}';
    const GOOGLE_SYNC_FEATURE   = ${GOOGLE_SYNC_FEATURE};
    const GOOGLE_CLIENT_ID      = '${GOOGLE_CLIENT_ID}';
    const GOOGLE_CLIENT_SECRET  = '${GOOGLE_CLIENT_SECRET}';
}
EOF

if [ -n "${EMBED_ALLOWED_ORIGINS:-}" ]; then
    embed_origins_escaped=$(printf '%s' "${EMBED_ALLOWED_ORIGINS}" | sed "s/'/\\\\'/g")
    printf "%s\n" "define('EMBED_ALLOWED_ORIGINS', '${embed_origins_escaped}');" >>/var/www/html/config.php
fi

cat <<EOF >/var/www/html/application/config/email.php
<?php defined('BASEPATH') or exit('No direct script access allowed');

\$config['useragent'] = 'Easy!Appointments';
\$config['protocol'] = '${MAIL_PROTOCOL}';
\$config['mailtype'] = 'html';
\$config['smtp_debug'] = '${MAIL_SMTP_DEBUG}';
\$config['smtp_auth'] = ${MAIL_SMTP_AUTH};
\$config['smtp_host'] = '${MAIL_SMTP_HOST}';
\$config['smtp_user'] = '${MAIL_SMTP_USER}';
\$config['smtp_pass'] = '${MAIL_SMTP_PASS}';
\$config['smtp_crypto'] = '${MAIL_SMTP_CRYPTO}';
\$config['smtp_port'] = ${MAIL_SMTP_PORT};
\$config['from_name'] = '${MAIL_FROM_NAME}';
\$config['from_address'] = '${MAIL_FROM_ADDRESS}';
\$config['reply_to'] = '${MAIL_REPLY_TO_ADDRESS}';
\$config['crlf'] = "\r\n";
\$config['newline'] = "\r\n";
EOF

chmod -R 777 /var/www/html/storage

if ! /usr/local/bin/migrate-if-installed.sh; then
    echo "Database migration failed; aborting container startup." >&2
    exit 1
fi

exec apache2-foreground
