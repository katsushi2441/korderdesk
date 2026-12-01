<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kurage Order Desk の表（2026-12-01）。
 * - suppliers: 仕入先（型番の頭の記号・会社名・担当・メール）
 * - cases: 案件（見積依頼・注文・仕入先への確認）。段階（stage）と、いま誰待ちか（waiting_on）を持つ
 * - case_lines: 案件の明細（品番・品名・数量・売価・仕入れ値・仕入先）
 * - case_events: 案件の記録（届いたメール・送ったメール・メモ・段階の変更・入金・発注・出荷）
 * 止まっている日数は保存しない。表示のたびに最後の記録の日から数える（保存すると古くなる）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('contact')->nullable();
            $t->string('email')->nullable();
            $t->string('cc')->nullable();
            $t->string('tel')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('cases', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 16)->default('quote');            // quote 見積依頼 / order 注文 / supplier 仕入先への確認
            $t->string('title');
            $t->string('stage', 24)->default('inquiry');
            $t->string('waiting_on', 12)->default('us');         // us 当社 / customer お客様 / supplier 仕入先 / none
            $t->string('customer_name')->nullable();
            $t->string('customer_company')->nullable();
            $t->string('customer_email')->nullable();
            $t->string('source', 12)->default('mail');           // mail / web / tel / fax
            $t->string('store_order_ref')->nullable()->unique(); // 通販サイトの受注番号（023792 など）
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('payment', 16)->nullable();               // bank 銀行振込 / card カード / invoice 請求書払い
            $t->integer('amount')->nullable();                   // 合計（税込）
            $t->string('next_action')->nullable();               // 次にやること
            $t->date('due_on')->nullable();                      // 期日（お客様に伝えた納期・回答の期限など）
            $t->string('tracking')->nullable();                  // 送り状番号
            $t->string('result', 12)->nullable();                // won / lost / cancelled（終わった案件）
            $t->timestamp('last_event_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('memo')->nullable();
            $t->timestamps();
            $t->index(['stage', 'waiting_on']);
        });
        Schema::create('case_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $t->string('code')->nullable();
            $t->string('name');
            $t->integer('qty')->default(1);
            $t->integer('price')->nullable();                    // 売価（税抜・1つ）
            $t->integer('cost')->nullable();                     // 仕入れ値（税抜・1つ）
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
        });
        Schema::create('case_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $t->timestamp('at');
            $t->string('type', 16);                              // mail_in / mail_out / note / stage / payment / po / shipped / web
            $t->string('summary');
            $t->text('body')->nullable();
            $t->string('mail_ref')->nullable();                  // メールの手がかり（フォルダ・UID・Message-ID）
            $t->string('from_stage', 24)->nullable();
            $t->string('to_stage', 24)->nullable();
            $t->string('by')->nullable();
            $t->index(['case_id', 'at']);
        });
    }

    public function down(): void
    {
        foreach (['case_events', 'case_lines', 'cases', 'suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
