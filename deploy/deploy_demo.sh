#!/usr/bin/env bash
# Kurage Order Desk の公開デモを proto.exbridge.jp/korderdesk/ に置く（2026-12-01）。
#   本体: KORDERDESK_DEMO_APP_DIR（公開フォルダの外。本番とは別）
#   入口: KORDERDESK_DEMO_PUBLIC_DIR（public/ の中身＋ demo/img → demo-img/）
# 置き場所・PHP の場所・SSH の接続先は KORDERDESK_ENV_FILE のファイル（既定は ~/.korderdesk-ssh.env）に書く。
# データは架空の会社「くらげ商事」。毎時 kdeck のゴール korderdesk-demo-reset が `korderdesk:demo-seed --fresh` で元に戻す。
# デモのログイン（公開する）は aixec/.env の KORDERDESK_DEMO_EMAIL・KORDERDESK_DEMO_PASSWORD。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . "${KORDERDESK_ENV_FILE:-$HOME/.korderdesk-ssh.env}"; set +a
: "${KORDERDESK_DEMO_APP_DIR:?KORDERDESK_DEMO_APP_DIR が無い}" "${KORDERDESK_DEMO_PUBLIC_DIR:?KORDERDESK_DEMO_PUBLIC_DIR が無い}"
UP=$(printf '../%.0s' $(seq $(echo "$KORDERDESK_DEMO_PUBLIC_DIR" | tr '/' '\n' | grep -c .)))
: "${KORDERDESK_DEMO_PASSWORD:?aixec/.env に KORDERDESK_DEMO_PASSWORD が無い}"
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
PHP=${KORDERDESK_PHP:-php}
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:$KORDERDESK_DEMO_APP_DIR/"
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/$UP$KORDERDESK_DEMO_APP_DIR/#g" "$TMP/index.php"
# デモの説明ページ（/korderdesk/）は検索に載せる。管理画面（/korderdesk/admin…）だけ noindex
python3 - "$TMP/.htaccess" <<'PY'
import sys
p = sys.argv[1]; s = open(p).read()
s = s.replace('  Header always set X-Robots-Tag "noindex, nofollow"\n',
              '  <If "%{THE_REQUEST} =~ m#^[A-Z]+ /korderdesk/(admin|livewire)#">\n    Header always set X-Robots-Tag "noindex, nofollow"\n  </If>\n')
assert '/korderdesk/(admin|livewire)#' in s
open(p, 'w').write(s)
PY
mkdir -p "$TMP/demo-img"; cp -a ../demo/img/. "$TMP/demo-img/" 2>/dev/null || true
rsync -az -e "$SSH" "$TMP/" "$DEST:$KORDERDESK_DEMO_PUBLIC_DIR/"
rm -rf "$TMP"
$SSH "$DEST" bash -s <<REMOTE
set -e
cd ~/$KORDERDESK_DEMO_APP_DIR
mkdir -p storage/logs storage/framework/sessions storage/framework/cache/data storage/framework/views bootstrap/cache
if [ ! -f .env ]; then
  cat > .env <<ENV
APP_NAME="Kurage Order Desk"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://proto.exbridge.jp/korderdesk
APP_TIMEZONE=Asia/Tokyo
APP_LOCALE=ja
APP_FALLBACK_LOCALE=ja
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=sqlite
SESSION_DRIVER=file
SESSION_PATH=/korderdesk
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
KORDERDESK_DEMO=true
KORDERDESK_ADMIN_EMAILS=
KORDERDESK_MCP_TOKEN=
ENV
  $PHP artisan key:generate --force >/dev/null
fi
# 鍵が空のまま残っていたら作る（初回が途中で止まったときのため）
grep -q '^APP_KEY=base64:' .env || { $PHP artisan config:clear >/dev/null; $PHP artisan key:generate --force >/dev/null; }
# デモのログインと販売ページの URL は毎回 aixec/.env の値に合わせる
grep -v -E '^(KORDERDESK_DEMO_EMAIL|KORDERDESK_DEMO_PASSWORD|KORDERDESK_STORE_URL)=' .env > .env.tmp
printf 'KORDERDESK_DEMO_EMAIL=%s\nKORDERDESK_DEMO_PASSWORD=%s\nKORDERDESK_STORE_URL="%s"\n' '${KORDERDESK_DEMO_EMAIL:-demo@example.com}' '${KORDERDESK_DEMO_PASSWORD}' '${KORDERDESK_STORE_URL:-https://kappstore.exbridge.jp/app.php?id=ab68ca1cf490658b#ref=korderdesk-demo}' >> .env.tmp
mv .env.tmp .env; chmod 600 .env
touch database/database.sqlite
$PHP artisan migrate --force >/dev/null
$PHP artisan korderdesk:demo-seed --fresh
$PHP artisan optimize >/dev/null
REMOTE
code=$(curl -s -o /dev/null -w '%{http_code}' https://proto.exbridge.jp/korderdesk/)
echo "published: https://proto.exbridge.jp/korderdesk/ (HTTP $code)"
