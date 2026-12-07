<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 앱 푸시 발송 이력 한 건.
 */
class PushLog extends Model
{
    const STATUS_PENDING = 'pending';
    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';

    protected $table = 'mq_push_logs';
    protected $primaryKey = 'idx';

    public $timestamps = false;

    protected $fillable = [
        'mq_dedupe_key',
        'mq_source',
        'mq_rule_idx',
        'mq_target',
        'mq_target_users',
        'mq_title',
        'mq_body',
        'mq_link',
        'mq_target_count',
        'mq_success_count',
        'mq_failure_count',
        'mq_status',
        'mq_error',
        'mq_reg_date',
        'mq_send_date',
    ];

    protected $casts = [
        'mq_target_count'  => 'integer',
        'mq_success_count' => 'integer',
        'mq_failure_count' => 'integer',
        'mq_reg_date'      => 'datetime',
        'mq_send_date'     => 'datetime',
    ];

    /**
     * 자동 발송 규칙이 보낸 이력이면 그 규칙. (규칙을 지웠으면 null)
     */
    public function rule()
    {
        return $this->belongsTo(PushRule::class, 'mq_rule_idx', 'idx');
    }

    /**
     * 회원별 발송 결과. (2026-12-07 이전 발송은 비어 있다)
     */
    public function recipients()
    {
        return $this->hasMany(PushLogRecipient::class, 'log_idx', 'idx');
    }

    /**
     * 회원 지정 / 자동 규칙 발송에서 요청한 아이디 목록. 전체 발송이면 빈 배열.
     *
     * @return string[]
     */
    public function targetUserIds()
    {
        $ids = json_decode((string) $this->mq_target_users, true);

        return is_array($ids) ? array_values($ids) : [];
    }
}
