<?php

// Kurage Order Desk の設定（2026-12-01）
return [
    // 管理画面に入れる人のメールアドレス（カンマ区切り）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KORDERDESK_ADMIN_EMAILS', ''))))),

    // MCP の入口の合言葉（Authorization: Bearer で渡す）
    'mcp_token' => (string) env('KORDERDESK_MCP_TOKEN', ''),

    // 通販サイトの注文の読み込み先: kvcart の SQLite（読むだけで開く）
    'kvcart_db' => (string) env('KORDERDESK_KVCART_DB', ''),

    // 公開デモのときだけ true
    'demo' => (bool) env('KORDERDESK_DEMO', false),
    'demo_email' => (string) env('KORDERDESK_DEMO_EMAIL', 'demo@example.com'),
    'demo_password' => (string) env('KORDERDESK_DEMO_PASSWORD', ''),
    // デモの説明ページから販売ページ（Kurage App Store）へのリンク
    'store_url' => (string) env('KORDERDESK_STORE_URL', 'https://kappstore.exbridge.jp/'),
];
