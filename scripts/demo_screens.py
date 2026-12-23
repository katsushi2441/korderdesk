#!/usr/bin/env python3
"""公開デモ（proto.exbridge.jp/korderdesk）にデモのログインで入り、主な画面を確かめて撮る（2026-12-01）。
使い捨てのブラウザ（Playwright の Chromium）で開く。共有の chrome-profile は使わない。
  /usr/bin/python3 scripts/demo_screens.py [--save] [--try-move]
    --save      説明ページに載せる写真を demo/img/（board.png・case.png・dashboard.png・mcplogs.png）に書く
    --try-move  案件の画面で「段階を変える」を実際に押して、記録が1行増えるかを確かめる（デモは毎時元に戻る）
確認用の写真は outputs/demo_screens/ に置く。"""
import os
import sys

from playwright.sync_api import sync_playwright

BASE = 'https://proto.exbridge.jp/korderdesk'
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
env = {}
for l in open(os.environ.get('KORDERDESK_ENV_FILE') or os.path.expanduser('~/.korderdesk-ssh.env'), encoding='utf-8'):
    if '=' in l and not l.startswith('#'):
        k, v = l.rstrip('\n').split('=', 1); env[k] = v.strip().strip('"').strip("'")
OUT = os.path.join(ROOT, 'outputs', 'demo_screens'); os.makedirs(OUT, exist_ok=True)
IMG = os.path.join(ROOT, 'demo', 'img')
SAVE, MOVE = '--save' in sys.argv, '--try-move' in sys.argv
BAD = ['Server Error', 'Internal Server Error', 'Whoops', 'Exception', 'Fatal error']
ok = True


def check(pg, name, w, errs):
    global ok
    body = pg.inner_text('body')[:30000]
    bad = [x for x in BAD if x in body]
    sw = pg.evaluate('document.documentElement.scrollWidth')
    flag = 'NG' + str(bad) if bad else 'ok'
    if bad or errs:
        ok = False
    print(name, flag, 'js' + str(errs) if errs else '', f'scrollW={sw}' if sw > w + 2 else '')
    return body


with sync_playwright() as p:
    b = p.chromium.launch()
    for label, w, h in [('pc', 1400, 900), ('sp', 390, 844)]:
        ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ja-JP', timezone_id='Asia/Tokyo'); pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)[:150]))
        pg.on('console', lambda m: errs.append('console:' + m.text[:150]) if m.type == 'error' and 'simpletrack' not in m.text and 'Content Security Policy' not in m.text else None)
        # 説明ページ
        r = pg.goto(BASE + '/'); pg.wait_for_load_state('networkidle')
        print(label, 'landing', r.status); check(pg, f'{label} landing', w, errs); pg.screenshot(path=f'{OUT}/{label}_landing.png', full_page=True); errs.clear()
        # ログイン
        pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
        pg.screenshot(path=f'{OUT}/{label}_login.png')
        pg.fill('input[type=email]', env['KORDERDESK_DEMO_EMAIL']); pg.fill('input[type=password]', env['KORDERDESK_DEMO_PASSWORD'])
        pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000); pg.wait_for_load_state('networkidle')
        pages = [('dashboard', '/admin'), ('board', '/admin/board'), ('cases', '/admin/cases'), ('suppliers', '/admin/suppliers'), ('mcplogs', '/admin/mcp-logs'), ('case_create', '/admin/cases/create')]
        for name, path in pages:
            errs.clear(); r = pg.goto(BASE + path); pg.wait_for_load_state('networkidle')
            print(label, name, r.status if r else '-', end=' '); check(pg, '', w, errs)
            pg.screenshot(path=f'{OUT}/{label}_{name}.png', full_page=(name == 'board'))
            if label == 'pc' and SAVE and name in ('dashboard', 'board', 'mcplogs'):
                pg.screenshot(path=f'{IMG}/{name}.png')
        # ボードのカードから 件名 → id（終わっていない案件はすべてボードに出る）
        pg.goto(BASE + '/admin/board'); pg.wait_for_load_state('networkidle')
        rows = pg.eval_on_selector_all('a[href*="/admin/cases/"]', 'els => els.map(e => [e.innerText, e.href])')
        ids = {}
        for text, href in rows:
            tail = href.rstrip('/').split('/')[-1]
            if tail.isdigit():
                for key in ('緑丘電機', '星野精工'):
                    if key in text:
                        ids[key] = tail
        # 案件の画面（AI（見本）が記録を足して段階を進めた案件）
        errs.clear(); cid = ids.get('緑丘電機')
        r = pg.goto(f'{BASE}/admin/cases/{cid}'); pg.wait_for_load_state('networkidle')
        print(label, 'case_view', cid, r.status, end=' '); body = check(pg, '', w, errs)
        pg.screenshot(path=f'{OUT}/{label}_case.png', full_page=True)
        if label == 'pc' and SAVE:
            pg.screenshot(path=f'{IMG}/case.png')
        if label == 'pc' and MOVE:
            pg.goto(f"{BASE}/admin/cases/{ids.get('星野精工')}"); pg.wait_for_load_state('networkidle')
            n0 = len(pg.query_selector_all('table tbody tr'))
            errs.clear()
            pg.get_by_role('button', name='段階を変える').first.click(); pg.wait_for_timeout(1500)
            dlg = pg.locator('.fi-modal-window').last
            dlg.locator('select').first.select_option('ordered') if dlg.locator('select').count() else None
            txt = dlg.locator('input[type=text], textarea').first
            if txt.count():
                txt.fill('デモの確認: 注文の返事が届いた')
            dlg.get_by_role('button', name='送信').or_(dlg.get_by_role('button', name='保存')).or_(dlg.locator('button[type=submit]')).first.click()
            try:   # 開き直したあと、記録の表に足した行が出るまで待つ
                pg.wait_for_function("document.body.innerText.includes('デモの確認: 注文の返事が届いた') && !document.querySelector('.fi-modal-window')", timeout=30000)
            except Exception:
                pass
            pg.wait_for_load_state('networkidle')
            pg.screenshot(path=f'{OUT}/pc_case_after_move.png', full_page=True)
            body2 = pg.inner_text('body')
            n1 = len(pg.query_selector_all('table tbody tr'))
            moved = '注文を受けた' in body2 and 'デモの確認: 注文の返事が届いた' in body2
            print('try-move', 'ok' if moved else 'NG', f'rows {n0}->{n1}', 'js' + str(errs) if errs else '')
            ok = ok and moved
        ctx.close()
    b.close()
print('ALL OK' if ok else 'SOMETHING NG')
