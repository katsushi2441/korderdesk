# Kurage Order Desk 導入の手順

見積依頼から出荷まで、案件ごとに「いま誰待ちか」（当社・お客様・仕入先）と、最後の記録から何日止まっているかが分かる受発注システムです。
Laravel 13 と Filament 5（どちらも MIT ライセンス）で作っています。

## 動作環境

- PHP 8.3 以上（pdo_sqlite・mbstring・openssl・intl・fileinfo）
- 共有レンタルサーバーで動きます。Java や Node.js のサーバーは要りません
- 案件・記録・仕入先は SQLite に入ります

配布物の `app/` には、本番に必要な部品（vendor・画面の css と js）が入っています。composer は要りません。

## 1. 置く

`app/` の中身を、公開フォルダの**外**に置きます（例: `~/korderdesk_app`）。

公開フォルダには `app/public/` の中身だけを置きます（例: `~/www/korderdesk/`）。その `index.php` の中の `__DIR__.'/../` を、本体の場所に書き換えます。

```php
// 例: 公開フォルダが ~/www/korderdesk/ で、本体が ~/korderdesk_app のとき
require __DIR__.'/../../korderdesk_app/vendor/autoload.php';
$app = require_once __DIR__.'/../../korderdesk_app/bootstrap/app.php';
```

サーバーのドキュメントルートを `app/public` にできる場合は、書き換えは要りません。

## 2. 設定

```sh
cd ~/korderdesk_app
cp .env.example .env
php artisan key:generate
```

`.env` で次を決めます。

| 項目 | 内容 |
|---|---|
| `APP_URL` | 公開するURL（例: `https://example.com/korderdesk`） |
| `SESSION_PATH` | 公開するパス（例: `/korderdesk`）。同じドメインのほかのページと Cookie を分けます |
| `KORDERDESK_ADMIN_EMAILS` | 管理画面に入れる人のメールアドレス（カンマ区切り） |
| `KORDERDESK_MCP_TOKEN` | HTTP で MCP を使うときの合言葉（使わないなら空のまま） |
| `KORDERDESK_KVCART_DB` | 通販サイトの注文を取り込むときの SQLite のパス（使わないなら空のまま。下の 6 を読んでください） |

```sh
touch database/database.sqlite
php artisan migrate --force
php artisan make:filament-user        # 管理者を作る（メールは KORDERDESK_ADMIN_EMAILS に入れたもの）
php artisan optimize
```

`https://example.com/korderdesk/admin` を開いてログインします。

## 3. 見本で試す（任意）

```sh
php artisan korderdesk:demo-seed
```

架空の会社「くらげ商事」（工具・消耗品の卸）の案件 18件・仕入先 4社と、その記録・AIの操作記録の見本が入ります。お客様・仕入先・金額はすべて作りものです。
案件が1件でもあるときは、混ざらないように止まります。見本を消して入れ直すときは `--fresh` を付けます（**案件・記録・仕入先・AIの操作記録をすべて消します**。本番のデータが入ったあとでは使わないでください）。

## 4. 使い方

- **案件**: 見積依頼・注文・仕入先への確認を1件ずつ作ります（「案件を作る」）。お客様・仕入先・お支払い・合計・明細・次にやること・期日・送り状番号を持ちます
- **段階を変える**: 案件の画面のボタンで、次の段階と「何をしたか」を入れます。段階が決まると誰待ちかが決まり、記録に1行残ります

| 段階 | 誰待ち |
|---|---|
| 見積依頼を受けた | 当社 |
| 仕入先に確認中 | 仕入先 |
| 見積を送った | お客様 |
| 注文を受けた | 当社 |
| 入金待ち | お客様 |
| 仕入先に発注した | 仕入先 |
| 出荷の連絡をする | 当社 |
| 出荷した・見送り・キャンセル | 終わり |

- **記録を足す**: 届いたメール・送ったメール・メモ・入金・発注・出荷を時刻つきで残します
- **ボード**: 終わっていない案件を段階の列に、止まっている日数の長い順に並べます。3日以上は赤くなります
- **ダッシュボード**: 当社待ち・お客様待ち・仕入先待ちの件数と、3日以上止まっている件数

止まっている日数は保存しません。開くたびに、最後の記録の日から数えます。

## 5. AI をつなぐ（MCP）

MCP でできる操作は5つです（案件の一覧・案件の中身・案件を作る・記録を足す・段階を変える）。AI がメールを読んで、進行中の案件を探し、無ければ作り、記録を足して段階を進めます。AI がしたことは記録に「AI」と残り、「AIの操作記録」でも見られます。AI から案件を消すことはできません。

AI が渡した値が受け取れないときは、案件を作らず・書き換えずに、理由を返します（登録の無い仕入先の記号・無い段階・`YYYY-MM-DD` の形でない期日や、2月30日のような無い日付）。仕入先は、先に画面の「仕入先」で登録してください。

- **SSH で（おすすめ）**: 手元のパソコンで `mcp/korderdesk_mcp_ssh.php` を MCP のサーバーとして登録します。SSH でサーバーに入り `php artisan korderdesk:mcp-call` を動かします。接続先は環境変数 `KORDERDESK_ENV_FILE`（`SSH_HOST`・`SSH_PORT`・`SSH_USER`・`SSH_PASS` を書いたファイル。前の版の `HETEML_SSH_*` の名前もそのまま読めます）、`KORDERDESK_APP_DIR`、`KORDERDESK_PHP` で変えられます
  ```sh
  claude mcp add korderdesk -s user -- php /path/to/mcp/korderdesk_mcp_ssh.php
  ```
- **HTTP で**: `POST https://example.com/korderdesk/mcp`（`Authorization: Bearer <KORDERDESK_MCP_TOKEN>`）

## 6. 通販サイトの注文を取り込む（任意）

```sh
php artisan korderdesk:sync-kvcart [--since=2026-11-16]
```

当社の通販システム（kvcart）の SQLite（orders・order_items・order_mails・purchase_orders・suppliers の表）を**読むだけで**開き、注文を案件にします。キャンセル・出荷・発注書・「お振込先のご案内」・入金の印で段階を決め、先へ進めるだけで戻しません。
ほかの通販システムの注文を取り込むときは、`app/Services/KvcartSync.php` を、お使いのシステムの表に合わせて直してください。

## レンタルサーバーで気をつけること

- サイト全体の Content-Security-Policy が `unsafe-eval` を許さないと、管理画面（Livewire・Alpine.js）が動きません。`public/.htaccess` でこのフォルダだけ置き換えています。お使いのサーバーに合わせて直してください
- `public/.htaccess` は検索エンジンに載せない設定（noindex）にしています

## ライセンス

MIT ライセンス（`LICENSE`）。Laravel・Filament ほか同梱の部品は、それぞれのライセンスに従います。
