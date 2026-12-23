#!/usr/bin/env bash
# Kurage Order Desk をサーバーに置く。
#   本体: KORDERDESK_APP_DIR（公開フォルダの外）
#   入口: KORDERDESK_PUBLIC_DIR（public/ の中身。index.php だけ本体の場所を指すように書き換える）
# 置き場所と SSH の接続先は KORDERDESK_ENV_FILE のファイル（既定は ~/.korderdesk-ssh.env）に書く。
# .env・storage の中身・データベースは送らない（サーバー側のものを使う）。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . "${KORDERDESK_ENV_FILE:-$HOME/.korderdesk-ssh.env}"; set +a
: "${KORDERDESK_APP_DIR:?KORDERDESK_APP_DIR が無い}" "${KORDERDESK_PUBLIC_DIR:?KORDERDESK_PUBLIC_DIR が無い}"
UP=$(printf '../%.0s' $(seq $(echo "$KORDERDESK_PUBLIC_DIR" | tr '/' '\n' | grep -c .)))
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:$KORDERDESK_APP_DIR/"
# 入口（public の中身）。index.php は本体を公開フォルダからの相対の場所で読む
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/$UP$KORDERDESK_APP_DIR/#g" "$TMP/index.php"
rsync -az -e "$SSH" "$TMP/" "$DEST:$KORDERDESK_PUBLIC_DIR/"
rm -rf "$TMP"
echo "deployed"
