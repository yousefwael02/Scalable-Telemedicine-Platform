#!/bin/sh
# One-shot job: waits for OpenEMR's installer to finish, then applies
# register-jitsi-module.sql. Safe to run repeatedly.
set -eu

mysql() {
  mariadb -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "${DB_ROOT_USER:-root}" -p"$MYSQL_ROOT_PASSWORD" "$@"
}

echo "emr-init: waiting for the OpenEMR schema..."
i=0
until [ "$(mysql -N -s openemr -e "SELECT COUNT(*) FROM users WHERE username = '$OPENEMR_ADMIN_USER'" 2>/dev/null || echo 0)" = "1" ]; do
  i=$((i + 1))
  if [ "$i" -gt 180 ]; then
    echo "emr-init: OpenEMR did not finish installing within 15 minutes" >&2
    exit 1
  fi
  sleep 5
done

echo "emr-init: registering Jitsi telehealth module"
{
  printf "SET @portal_url = '%s';\n" "$PORTAL_URL"
  cat /init/register-jitsi-module.sql
} | mysql openemr

mysql -N openemr -e "SELECT CONCAT('emr-init: module active=', mod_active) FROM modules WHERE mod_directory = 'oe-module-jitsi-telehealth'"
echo "emr-init: done"
