# Kurage Order Desk（korderdesk）

見積依頼から出荷まで、案件ごとに「いま誰待ちか」が分かる受発注システムです。
Laravel 13 ＋ Filament 5（どちらも MIT）で作り、PHP のレンタルサーバーで動きます（Kurage BI Base・Kurage Price Book と同じ作り）。

- 本番（社内用・ログイン必須・noindex）: https://exbridge.jp/korderdesk/admin
- 作り始め: 2026-12-01（ユーザー指示「見積・受発注・入金待ちの管理…順番につくって」。名前はユーザーが korderdesk／Kurage Order Desk に決定）
- 商談の段階は Kurage Deal Desk（kdealdesk）、受注から出荷までがこの Order Desk

## できること

| | |
|---|---|
| 案件 | 見積依頼・注文・仕入先への確認。お客様・仕入先・お支払い・合計・明細・次にやること・期日・送り状番号を持つ |
| 段階と誰待ち | 見積依頼を受けた（当社）→ 仕入先に確認中（仕入先）→ 見積を送った（お客様）→ 注文を受けた（当社）→ 入金待ち（お客様）→ 仕入先に発注した（仕入先）→ 出荷の連絡をする（当社）→ 出荷した。見送り・キャンセルで終わり |
| 記録 | 届いたメール・送ったメール・メモ・段階の変更・入金・発注・出荷を時刻つきで残す。段階を変えると必ず1行残る |
| ボード | 終わっていない案件を段階の列に、止まっている日数の長い順に並べる。3日以上は赤 |
| 通販サイトの注文 | kvcart（X-Direct）の注文を読むだけで取り込む。キャンセル・出荷・発注書・「お振込先のご案内」・入金の印で段階を決め、先へ進めるだけ（戻さない）。仕入先も読み込む |
| MCP | AI がメールを処理したら、案件を探して作る・記録を足す・段階を進める。AI がしたことは記録に AI と残る。案件は消せない。金額は渡された数字だけ |

止まっている日数は保存しない。表示のたびに最後の記録の日から数える（保存すると古くなり、止まっている案件を見落とす）。

## コマンド

```sh
php artisan korderdesk:sync-kvcart [--since=2026-11-16]   # 通販サイトの注文を案件に取り込む（KORDERDESK_KVCART_DB・読むだけ）
```

## 置き方（heteml）

- 本体 `~/korderdesk_app`（公開フォルダの外）、入口 `~/web/exbridge_jp/korderdesk/`。`bash deploy/deploy.sh` で送る（.env・storage の中身・データベースは送らない）
- 部品は手元の Docker（`composer:2`）で揃える。手元の PHP は 8.1 なので、artisan も `docker run … composer:2 php artisan …` で動かす
- 画面の確認: `/usr/bin/python3 scripts/screens.py`（使い捨てのブラウザでログインして主な画面を撮る → outputs/screens/）

## MCP（Claude Code）

```sh
claude mcp add korderdesk -s user -- php /home/kojima/work/korderdesk/mcp/korderdesk_mcp_ssh.php
```

道具: list_cases・get_case・create_case・add_event・move_case。SSH で heteml の `php artisan korderdesk:mcp-call` を呼ぶ。AI の操作は「AIの操作記録」に残る。

## いまのデータ（2026-12-01）

- X-Direct の注文 18件（11/16〜）・仕入先 3。入金待ち 1（023793）・仕入先に発注した 4・ほかは出荷済みかキャンセル
- メールで来る見積依頼・仕入先への確認は、これから案件にする（MCP か画面の「案件を作る」）
