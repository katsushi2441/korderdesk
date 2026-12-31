<?php

namespace Tests\Feature;

use App\Models\CaseEvent;
use App\Models\McpLog;
use App\Models\OrderCase;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** AI（MCP）の入口が、受け取れない値を黙って変えたり、途中まで書いたりしないこと */
class McpToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['korderdesk.mcp_token' => 'test-token']);
        Supplier::create(['code' => 'ABC', 'name' => '見本の仕入先']);
    }

    /** @return array{0:bool,1:mixed} [エラーか, 中身] */
    private function tool(string $name, array $args): array
    {
        $r = $this->withToken('test-token')->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]]);
        $r->assertStatus(200);
        $text = $r->json('result.content.0.text');
        return (bool) $r->json('result.isError') ? [true, $text] : [false, json_decode($text, true)];
    }

    private function newCase(array $extra = []): int
    {
        [$err, $c] = $this->tool('create_case', $extra + ['kind' => 'quote', 'title' => '見本', 'summary' => '届いた', 'next_action' => '確認する', 'due_on' => '2027-01-20']);
        $this->assertFalse($err, is_string($c) ? $c : '');
        return $c['id'];
    }

    public function test_登録した仕入先は入り_無い記号は案件を作らずに知らせる(): void
    {
        $id = $this->newCase(['supplier_code' => 'ABC', 'lines' => [['name' => '品物', 'qty' => 2]]]);
        $this->assertSame('ABC', $this->tool('get_case', ['case_id' => $id])[1]['supplier']['code']);
        [$err, $msg] = $this->tool('create_case', ['kind' => 'quote', 'title' => '見本2', 'summary' => '届いた', 'supplier_code' => 'ZZZ']);
        $this->assertTrue($err);
        $this->assertStringContainsString('ZZZ', $msg);
        $this->assertStringContainsString('ABC', $msg);
        $this->assertSame(1, OrderCase::count());
    }

    public function test_無い段階を渡したら何も書き換えない(): void
    {
        $id = $this->newCase();
        [$err] = $this->tool('move_case', ['case_id' => $id, 'stage' => 'nai', 'summary' => 'x', 'next_action' => '別', 'due_on' => '2027-02-01', 'tracking' => '123']);
        $this->assertTrue($err);
        $c = OrderCase::find($id);
        $this->assertSame(['確認する', '2027-01-20', null, 'inquiry'], [$c->next_action, $c->due_on->toDateString(), $c->tracking, $c->stage]);
        $this->assertSame(1, CaseEvent::count());
    }

    public static function badDates(): array
    {
        return [['来週'], ['2027-02-30'], ['2027/01/20'], ['2027-1-5'], ['tomorrow'], ['2027-13-01']];
    }

    #[DataProvider('badDates')]
    public function test_読めない期日は断って何も書き換えない(string $d): void
    {
        $id = $this->newCase();
        foreach ([['move_case', ['case_id' => $id, 'stage' => 'quoted', 'summary' => 'x', 'due_on' => $d]], ['create_case', ['kind' => 'quote', 'title' => 'y', 'summary' => 'y', 'due_on' => $d]]] as [$n, $a]) {
            [$err, $msg] = $this->tool($n, $a);
            $this->assertTrue($err, $n);
            $this->assertStringContainsString('YYYY-MM-DD', $msg);
        }
        $this->assertSame(1, OrderCase::count());
        $this->assertSame(['inquiry', '2027-01-20'], [OrderCase::find($id)->stage, OrderCase::find($id)->due_on->toDateString()]);
    }

    public function test_正しい期日は入り_空か渡さなければ残る(): void
    {
        $id = $this->newCase();
        $this->assertSame('2028-02-29', $this->tool('move_case', ['case_id' => $id, 'stage' => 'quoted', 'summary' => 'x', 'due_on' => '2028-02-29'])[1]['due_on']);
        $this->assertSame('2028-02-29', $this->tool('move_case', ['case_id' => $id, 'stage' => 'ordered', 'summary' => 'x'])[1]['due_on']);
        $this->assertSame('2028-02-29', $this->tool('move_case', ['case_id' => $id, 'stage' => 'po_sent', 'summary' => 'x', 'due_on' => ''])[1]['due_on']);
    }

    public function test_記録の時刻は日本の時刻で返る(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-20 08:30:00', 'Asia/Tokyo'));
        $id = $this->newCase();
        $this->assertSame('2027-01-20T08:30:00+09:00', $this->tool('get_case', ['case_id' => $id])[1]['events'][0]['at']);
    }

    public function test_途中で失敗したら案件ごと残らない(): void
    {
        [$err] = $this->tool('create_case', ['kind' => 'quote', 'title' => 'y', 'summary' => 'y', 'lines' => [['name' => ['配列']]]]);
        $this->assertTrue($err);
        $this->assertSame(0, OrderCase::count());
        $this->assertSame(1, McpLog::where('ok', false)->count());
    }
}
