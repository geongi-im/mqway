<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMqPushLogRecipientsTable extends Migration
{
    /**
     * 앱 푸시 발송 이력의 회원별 결과. 발송 한 건(mq_push_logs) 아래 받는 회원 한 명이 한 행이다.
     *
     * 설계 메모
     *
     * - 관리자 페이지 발송 이력 상세에서 "누구에게 보냈고 누가 받았는지" 를 보려고 둔다.
     *   발송이 끝날 때(PushService::deliver) 회원별로 기기 수 / 성공 / 실패를 모아 한 번에 넣는다.
     *
     * - 회원 지정 / 자동 규칙 발송에서 대상이었지만 받지 못한 회원(비활성, 마케팅 미동의,
     *   알림 켠 기기 없음, 없는 아이디)도 skipped 로 남긴다.
     *
     * - 회원이 탈퇴해 지워져도 이력은 남아야 하므로 외래키는 걸지 않고, 보낸 시점의
     *   아이디와 이름을 함께 적어 둔다.
     *
     * - 실패한 발송을 같은 중복 방지 키로 다시 보내면 이전 결과 행은 지우고 새로 쓴다.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('mq_push_log_recipients')) {
            Schema::create('mq_push_log_recipients', function (Blueprint $table) {
                $table->bigIncrements('idx')->comment('고유 식별자');
                $table->unsignedBigInteger('log_idx')->comment('발송 이력 (mq_push_logs.idx)');
                $table->unsignedInteger('member_idx')->nullable()->comment('회원 (mq_member.idx, 없는 아이디면 NULL)');
                $table->string('mq_user_id', 255)->comment('보낸 시점의 회원 아이디');
                $table->string('mq_user_name', 255)->nullable()->comment('보낸 시점의 회원 이름');
                $table->enum('mq_result', ['sent', 'failed', 'skipped'])->comment('결과 (sent: 한 기기 이상 받음, failed: 모든 기기 실패, skipped: 대상에서 빠짐)');
                $table->unsignedSmallInteger('mq_device_count')->default(0)->comment('보낸 기기 수');
                $table->unsignedSmallInteger('mq_success_count')->default(0)->comment('받은 기기 수');
                $table->unsignedSmallInteger('mq_failure_count')->default(0)->comment('실패한 기기 수');
                $table->string('mq_reason', 255)->nullable()->comment('빠진 이유 또는 첫 번째 실패 사유');

                $table->index(['log_idx', 'mq_result'], 'idx_push_recipient_log_result');
                $table->index('member_idx', 'idx_push_recipient_member');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('mq_push_log_recipients');
    }
}
