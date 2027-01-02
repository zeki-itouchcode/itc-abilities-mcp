#!/bin/bash
# Single-use, synthetic MySQL or MariaDB installation. Never uses the local database service.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
root=$PWD
: "${MYSQL_BASE:?Set MYSQL_BASE to the MySQL 8 or MariaDB 11 software directory}"
: "${WP_CLI_PHAR:?Set WP_CLI_PHAR to the approved wp-cli.phar}"
test -f vendor/autoload.php
(cd dist/lab && shasum -c "$root/playground/inputs.sha256")
lab=$(mktemp -d /private/tmp/itc-mysql.XXXXXX)
socket="$lab/mysql.sock"
bin="$MYSQL_BASE/bin"
cleanup() {
  if [[ -n ${server:-} ]]; then
    kill -TERM "$server" 2>/dev/null || true
    wait "$server" || true
  fi
  rm -rf -- "$lab"
}
trap cleanup EXIT
export WP_CLI_CONFIG_PATH=/dev/null
common=( --no-defaults --basedir="$MYSQL_BASE" --datadir="$lab/data" --log-error="$lab/mysql.log" --skip-log-bin --skip-networking --tmpdir="$lab" )
if [[ -x "$bin/mariadbd" ]]; then
  mkdir "$lab/files"
  db=( "$bin/mariadbd" "${common[@]}" --secure-file-priv="$lab/files" )
  "$bin/mariadb-install-db" "${common[@]}" --auth-root-authentication-method=normal --skip-test-db
  admin="$bin/mariadb-admin"
  client="$bin/mariadb"
else
  db=( "$bin/mysqld" "${common[@]}" --secure-file-priv=NULL --mysqlx=OFF )
  "${db[@]}" --initialize-insecure || { tail "$lab/mysql.log"; exit 1; }
  admin="$bin/mysqladmin"
  client="$bin/mysql"
fi
"${db[@]}" --socket="$socket" --pid-file="$lab/pid" &
server=$!
for i in {1..120}; do
  [[ -S "$socket" ]] && "$admin" --no-defaults --socket="$socket" -uroot ping 2>/dev/null && break
  sleep .1
done
"$client" --no-defaults --socket="$socket" -uroot -e 'CREATE DATABASE itclab; SELECT VERSION();'
unzip -qq dist/lab/wordpress.zip -d "$lab"
wp="$lab/wordpress"
plugins="$wp/wp-content/plugins"
p="$plugins/itc-abilities-mcp"
unzip -qq dist/lab/mcp-adapter.0.7.4.zip -d "$plugins"
unzip -qq dist/lab/itc-abilities-mcp.1.4.0.zip -d "$lab"
if [[ -n ${ITC_TEST_ARCHIVE:-} ]]; then
  (cd "$(dirname "$ITC_TEST_ARCHIVE")" && shasum -a 256 -c "$(basename "$ITC_TEST_ARCHIVE").sha256")
  unzip -qq "$ITC_TEST_ARCHIVE" -d "$plugins"
  diff -qr includes "$p/includes"
  diff -qr assets "$p/assets"
else
  mkdir "$p"
  cp -R assets includes vendor itc-abilities-mcp.php "$p/"
fi
touch "$wp/.itc-lab"
cat > "$wp/wp-config.php" <<'PHP'
<?php
define('ITC_TEST_SOCKET', dirname(__DIR__).'/mysql.sock');
define('DB_NAME','itclab');
define('DB_HOST','localhost:'.ITC_TEST_SOCKET);
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_CHARSET','utf8mb4');
define('WP_ENVIRONMENT_TYPE','local');
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('DISALLOW_FILE_MODS',true);
$_SERVER['HTTPS']='on';
$table_prefix='wp_';
require __DIR__.'/wp-settings.php';
PHP
# All PHP network access is restricted to the private Unix socket.
cli() {
  HOME="$lab" sandbox-exec -p "(version 1)(allow default)(deny network*)(allow network-outbound (remote unix-socket (path \"$socket\")))(deny process-fork)" \
    "$(command -v php)" -d memory_limit=512M "$WP_CLI_PHAR" --path="$wp" --url=https://pilot.invalid --skip-packages --skip-themes "$@"
}
cli core install --url=https://pilot.invalid --title=Lab --admin_user=pilot --admin_email=qa@pilot.invalid --skip-email --admin_password="$(openssl rand -hex 24)"
cli plugin activate mcp-adapter itc-abilities-mcp
cli option update permalink_structure '/%postname%/'
cli eval 'update_option(\ItouchCode\AbilitiesMcp\ConnectionPolicy::ENABLED,1);'
for path in /.well-known/oauth-authorization-server /.well-known/oauth-protected-resource '/oauth/authorize?client_id=https%3A%2F%2Fclient.invalid%2Fmetadata&state=AbC' '/oauth/authorize-callback?state=trial'; do
  cli eval-file "$root/tests/oauth-routing-live.php" "$path" | grep '^PASS No canonical detour'
done
cli eval-file "$root/tests/draft-access-live.php" | tee "$lab/draft-results"
test "$(grep -c '^PASS .* draft preview and execution ' "$lab/draft-results")" = 6
cli eval-file "$root/tests/access-save-live.php" | tee "$lab/save-results"
grep -Fxq 'Access save checks passed.' "$lab/save-results"
python3 -B tests/access-editor.py "$lab"
cli eval-file "$root/tests/work-live.php"
cli eval-file "$root/tests/work-live.php" timed
cli eval-file "$root/tests/work-live.php" seed
race() { cli eval-file "$root/tests/transaction-lab.php" "$@"; }
race a > "$lab/first" &
first=$!
race b > "$lab/second" &
second=$!
wait "$first"
wait "$second"
test "$(sort "$lab/first" "$lab/second")" = $'APPLIED\nREFUSED'
race verify
for condition in active revoked; do
  if [[ $condition == revoked ]]; then race close; fi
  mv "$p" "$lab/new"
  mv "$lab/itc-abilities-mcp" "$p"
  race legacy
  mv "$p" "$lab/itc-abilities-mcp"
  mv "$lab/new" "$p"
done
