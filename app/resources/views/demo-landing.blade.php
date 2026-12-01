@php
    $url = 'https://proto.exbridge.jp/korderdesk/';
    $title = '見積り管理システムをオンプレミスで｜Kurage Order Desk デモ（見積から出荷まで誰待ちか分かる）';
    $desc = '見積依頼から出荷まで、案件ごとに「いま誰待ちか」（当社・お客様・仕入先）と止まっている日数が分かる受発注システム。届いたメール・見積・入金・発注・出荷を時刻つきで残し、MCPでAIが案件を作って段階を進めます。PHPとSQLiteのレンタルサーバーで動きます。架空の会社のデータで実物を触れるデモです。';
    $share = "【Kurage Order Desk】見積依頼から出荷まで、案件ごとに「いま誰待ちか」と止まっている日数が分かる受発注システムです。MCPでAIとつながり、PHPのレンタルサーバーで動きます。\n".$url;
    $store = config('korderdesk.store_url', 'https://kappstore.exbridge.jp/');
@endphp
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kurage Order Desk">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $url }}demo-img/og.png">
<meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="https://exbridge.jp/images/logo-mark-128.png">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'Kurage Order Desk', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'PHP が動くサーバー', 'description' => $desc, 'url' => $url, 'image' => $url.'demo-img/og.png', 'inLanguage' => 'ja', 'publisher' => ['@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>
<style>
:root{--ink:#1f2937;--sub:#4b5563;--line:#e5e7eb;--acc:#d97706;--teal:#0f766e;--bg:#fafaf9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:-apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.8}
a{color:var(--teal)}
header.top{background:#fff;border-bottom:1px solid var(--line)}
.wrap{max-width:1040px;margin:0 auto;padding:0 16px}
header.top .wrap{display:flex;align-items:center;gap:10px;height:58px}
header.top img{width:32px;height:32px}
header.top a.brand{font-weight:700;color:var(--ink);text-decoration:none;font-size:17px}
header.top .by{margin-left:auto;font-size:12.5px;color:var(--sub)}
.hero{background:#fff;border-bottom:1px solid var(--line)}
.hero .wrap{display:grid;grid-template-columns:1fr 200px;gap:24px;align-items:center;padding:34px 16px 30px}
.hero h1{font-size:clamp(23px,4vw,34px);line-height:1.35;margin:0 0 12px}
.hero p{margin:0;color:var(--sub);font-size:15.5px}
.hero img.mascot{width:100%;max-width:200px;height:auto;object-fit:contain}
.share{display:flex;flex-wrap:wrap;gap:8px;padding:12px 0}
.share a,.share button{font:inherit;font-size:13px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 14px;color:var(--ink);text-decoration:none;cursor:pointer}
.login{background:#fff;border:2px solid var(--acc);border-radius:12px;padding:18px 20px;margin:8px 0 26px;display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center}
.login h2{margin:0 0 4px;font-size:18px}
.login dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:6px 0 0;font-size:14.5px}
.login dt{color:var(--sub)} .login dd{margin:0;font-family:ui-monospace,Menlo,monospace;word-break:break-all}
.btn{display:inline-block;background:var(--acc);color:#fff;font-weight:700;border-radius:8px;padding:12px 22px;text-decoration:none;white-space:nowrap}
section.s{margin:0 0 34px}
section.s h2{font-size:21px;margin:0 0 12px;padding-left:10px;border-left:5px solid var(--acc);line-height:1.4}
.shot{background:#fff;border:1px solid var(--line);border-radius:10px;padding:8px;margin:12px 0}
.shot img{width:100%;height:auto;display:block;border-radius:6px}
.shot figcaption{font-size:13px;color:var(--sub);padding:6px 4px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.card h3{margin:0 0 6px;font-size:16px}
.card p{margin:0;font-size:14.5px;color:var(--sub)}
.flow{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 4px;padding:0;list-style:none}
.flow li{background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px 10px;font-size:13.5px}
.flow li b{font-weight:600;color:var(--teal)}
ol.steps{padding-left:1.3em;margin:0} ol.steps li{margin:0 0 6px}
.note{font-size:13.5px;color:var(--sub)}
footer{border-top:1px solid var(--line);background:#fff;font-size:13px;color:var(--sub);padding:18px 0;margin-top:20px}
@media (max-width:720px){header.top .by{display:none}header.top a.brand{white-space:nowrap}.hero .wrap{grid-template-columns:1fr}.hero img.mascot{max-width:120px}.login{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <img src="https://exbridge.jp/images/logo-mark-128.png" alt="エクスブリッジ" width="32" height="32">
  <a class="brand" href="{{ $url }}">Kurage Order Desk</a>
  <span class="by">株式会社エクスブリッジ（名古屋）</span>
</div></header>

<div class="hero"><div class="wrap">
  <div>
    <h1>見積り管理システムをオンプレミスで。見積から出荷まで、いま誰待ちかが分かる</h1>
    <p>Kurage Order Desk は、見積依頼・注文・仕入先への確認を案件にして、「いま誰待ちか」（当社・お客様・仕入先）と、最後の記録から何日止まっているかを並べる受発注システムです。Claude などの AI と MCP でつながり、PHP と SQLite のレンタルサーバーで動きます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png" alt="Kurage のマスコット" width="200" height="200">
</div></div>

<main class="wrap">
  <div class="share">
    <a href="https://x.com/intent/post?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">Xで共有</a>
    <button type="button" data-copy="{{ $share }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='コピーしました'})">紹介文とURLをコピー</button>
  </div>

  <div class="login">
    <div>
      <h2>デモを触る</h2>
      <div class="note">架空の会社「くらげ商事」（工具・消耗品の卸）の案件が18件入っています。お客様・仕入先・金額はすべて作りものです。中身は1時間ごとに元に戻ります。メールは送りません。</div>
      <dl><dt>メール</dt><dd>{{ config('korderdesk.demo_email') }}</dd><dt>パスワード</dt><dd>{{ config('korderdesk.demo_password') }}</dd></dl>
    </div>
    <a class="btn" href="{{ url('/admin') }}">デモを開く</a>
  </div>

  <section class="s">
    <h2>ボード：段階ごとの列に、止まっている案件から並ぶ</h2>
    <figure class="shot"><img src="demo-img/board.png" alt="Kurage Order Desk のボード。見積依頼を受けた・仕入先に確認中・見積を送った・注文を受けた・入金待ち・仕入先に発注した・出荷の連絡をする の列に案件のカードが並び、3日以上止まっているカードは赤い" width="1400" height="900"><figcaption>終わっていない案件を段階の列に並べます。列の中は止まっている日数の長い順で、3日以上は赤くなります。</figcaption></figure>
  </section>

  <section class="s">
    <h2>段階が決まれば、誰待ちかが決まる</h2>
    <ul class="flow">
      <li>見積依頼を受けた <b>当社</b></li><li>仕入先に確認中 <b>仕入先</b></li><li>見積を送った <b>お客様</b></li><li>注文を受けた <b>当社</b></li>
      <li>入金待ち <b>お客様</b></li><li>仕入先に発注した <b>仕入先</b></li><li>出荷の連絡をする <b>当社</b></li><li>出荷した</li>
    </ul>
    <p class="note">見送り・キャンセルでも終わりにできます。</p>
    <div class="grid">
      <div class="card"><h3>止まっている日数</h3><p>最後の記録の日から、開くたびに数えます。日数を保存しないので、古い数字のまま止まっている案件を見落としません。</p></div>
      <div class="card"><h3>記録が時刻つきで残る</h3><p>届いたメール・送ったメール・メモ・入金・発注・出荷を、案件ごとに時刻つきで残します。段階を変えると必ず1行残ります。</p></div>
      <div class="card"><h3>ダッシュボードの数字</h3><p>当社待ち・お客様待ち・仕入先待ちの件数と、3日以上止まっている件数。押すとその案件だけの一覧になります。</p></div>
      <div class="card"><h3>AI がメールを処理する（MCP）</h3><p>AI が届いたメールを読んで、進行中の案件を探し、無ければ作り、記録を足して段階を進めます。AI がしたことは「AI」と記録に残り、案件は消せません。金額はメールに書かれた数字だけを入れます。</p></div>
      <div class="card"><h3>通販サイトの注文も</h3><p>通販サイトの注文を読むだけで取り込み、キャンセル・入金・発注・出荷の印で段階を先へ進めます（当社の通販サイトの形に合わせたつなぎです）。</p></div>
      <div class="card"><h3>レンタルサーバーで動く</h3><p>Laravel と Filament（どちらも MIT ライセンス）で作っています。PHP 8.3 と SQLite が使えれば動き、データは自社のサーバーに置けます。</p></div>
    </div>
    <figure class="shot"><img src="demo-img/case.png" alt="案件の画面。段階・誰待ち・最後の記録から何日・期日・お客様・合計・次にやること・仕入先・明細と、時刻つきの記録" width="1400" height="900"><figcaption>案件の画面。段階・誰待ち・止まっている日数・次にやること・明細と、その下に時刻つきの記録が並びます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>デモで試せること</h2>
    <ol class="steps">
      <li>「ボード」で、赤くなっている（3日以上止まっている）案件を開く</li>
      <li>案件の画面で「段階を変える」を押し、次の段階と何をしたかを入れる。誰待ちかが変わり、記録に1行残ります</li>
      <li>「案件」の一覧を「誰待ち」や「段階」で絞る</li>
      <li>「AIの操作記録」で、AI（見本）が見積依頼のメールから案件を作り、仕入先の返事を記録して段階を進めた流れを見る</li>
    </ol>
    <p class="note">デモでは、メールは送りません。AI からつなぐ MCP と通販サイトの取り込みは、お使いのサーバーに置いたときに使えます。</p>
  </section>

  <section class="s">
    <h2>関連するページ</h2>
    <ul>
      <li><a href="{{ $store }}">Kurage Order Desk の販売ページ（Kurage App Store・ソースコード一式）</a></li>
      <li><a href="https://proto.exbridge.jp/kbibase/#ref=korderdesk-demo">Kurage BI Base のデモ（AIが集計して、確かめた数字だけを共有する BI）</a></li>
    </ul>
  </section>
</main>
<footer><div class="wrap">Kurage Order Desk ・ 株式会社エクスブリッジ（名古屋） ・ <a href="https://exbridge.jp/#ref=korderdesk-demo">exbridge.jp</a></div></footer>
</body>
</html>
