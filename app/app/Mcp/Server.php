<?php

namespace App\Mcp;

use App\Models\McpLog;

/**
 * MCP の処理（JSON-RPC 1通ぶん）。2026-11-28
 * 入口は2つあり、どちらもここを通る:
 *  - HTTP: POST /mcp（McpController。合言葉で守る）
 *  - SSH : php artisan korderdesk:mcp-call（手元の mcp/korderdesk_mcp_ssh.php が SSH で呼ぶ。当社の Claude Code はこちらを使う）
 */
class Server
{
    public static function handle(array $m, string $client = 'AI', ?string $ip = null): ?array
    {
        $id = $m['id'] ?? null;
        $method = (string) ($m['method'] ?? '');
        $params = (array) ($m['params'] ?? []);
        if ($id === null && str_starts_with($method, 'notifications/')) {
            return null;
        }
        switch ($method) {
            case 'initialize':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'protocolVersion' => (string) ($params['protocolVersion'] ?? '2025-06-18'),
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'Kurage Order Desk', 'version' => '0.2'],
                    'instructions' => '見積依頼から出荷までの案件を、いま誰待ちかで追う受発注の窓口です。メールを処理したら、同じお客様の進行中の案件を list_cases で探し、無ければ create_case、あれば add_event と move_case で記録と段階を進めてください。金額はメールや注文に書かれた数字だけを入れ、推測で入れないでください。',
                ]];
            case 'ping':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) []];
            case 'tools/list':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => Tools::definitions()]];
            case 'tools/call':
                $name = (string) ($params['name'] ?? '');
                $args = (array) ($params['arguments'] ?? []);
                try {
                    [$result, $summary] = Tools::call($name, $args, $client);
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => true, 'message' => $summary, 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]];
                } catch (\Throwable $e) {
                    // 部品の出す文に、日本語の途中で切れた文字が混ざることがある（そのままだと返事の JSON を作れず 500 になる）
                    $message = mb_scrub($e->getMessage(), 'UTF-8');
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => false, 'message' => $message, 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]]];
                }
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'その操作はありません: '.$method]];
    }
}
