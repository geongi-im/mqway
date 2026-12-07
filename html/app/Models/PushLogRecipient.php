<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 앱 푸시 발송 이력 한 건에서 회원 한 명의 결과.
 */
class PushLogRecipient extends Model
{
    const RESULT_SENT = 'sent';
    const RESULT_FAILED = 'failed';
    const RESULT_SKIPPED = 'skipped';

    protected $table = 'mq_push_log_recipients';
    protected $primaryKey = 'idx';

    public $timestamps = false;

    protected $fillable = [
        'log_idx',
        'member_idx',
        'mq_user_id',
        'mq_user_name',
        'mq_result',
        'mq_device_count',
        'mq_success_count',
        'mq_failure_count',
        'mq_reason',
    ];

    protected $casts = [
        'log_idx'          => 'integer',
        'member_idx'       => 'integer',
        'mq_device_count'  => 'integer',
        'mq_success_count' => 'integer',
        'mq_failure_count' => 'integer',
    ];
}
