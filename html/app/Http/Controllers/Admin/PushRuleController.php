<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\PushLog;
use App\Models\PushLogRecipient;
use App\Models\PushRule;
use App\Services\PushRuleService;
use App\Services\PushService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * 관리자 페이지 앱 푸시관리. 자동 발송 규칙 목록 / 편집과 발송 이력 (목록 / 상세).
 *
 * 실제 발송은 스케줄러(php artisan push:run-rules)가 한다. 이 화면은 규칙을 저장만 한다.
 */
class PushRuleController extends Controller
{
    const LOGS_PER_PAGE = 30;

    /** 발송 이력 상세의 회원 목록 한 쪽 수 */
    const RECIPIENTS_PER_PAGE = 50;

    /** 발송 이력 상세의 회원별 결과 이름 */
    const RECIPIENT_RESULT_LABELS = [
        PushLogRecipient::RESULT_SENT    => '받음',
        PushLogRecipient::RESULT_FAILED  => '실패',
        PushLogRecipient::RESULT_SKIPPED => '빠짐',
    ];

    /** 규칙 편집 화면에 보여줄 예상 대상자 수 */
    const AUDIENCE_PREVIEW_LIMIT = 100;

    /** @var PushRuleService */
    protected $rules;

    public function __construct(PushRuleService $rules)
    {
        $this->rules = $rules;
    }

    public function index()
    {
        $now = Carbon::now();
        $rules = PushRule::with('lastLog')->orderBy('idx')->get();

        foreach ($rules as $rule) {
            $rule->audience = $this->rules->countAudience($rule->mq_target, $rule->mq_target_days);
            $rule->next_run = $rule->nextRunAt($now);
        }

        return view('admin.push.rules', [
            'rules'       => $rules,
            'targets'     => PushRule::TARGET_LABELS,
            'weekdays'    => PushRule::WEEKDAY_LABELS,
            'sendTimes'   => PushRule::sendTimeOptions(),
            'placeholder' => PushService::NAME_PLACEHOLDER,
        ]);
    }

    public function logs()
    {
        $logs = PushLog::with('rule')->orderByDesc('idx')->paginate(self::LOGS_PER_PAGE);

        return view('admin.push.logs', compact('logs'));
    }

    /**
     * 발송 이력 상세. 알림 내용과 회원별 결과(받음 / 실패 / 빠짐)를 보여준다.
     *
     * 회원별 결과를 남기기 전(mq_push_log_recipients 가 없던 때)의 발송은 요청한 아이디 목록만 보여준다.
     */
    public function logShow(Request $request, $idx)
    {
        $log = PushLog::with('rule')->findOrFail((int) $idx);

        $result = (string) $request->query('result', '');
        if (!isset(self::RECIPIENT_RESULT_LABELS[$result])) {
            $result = '';
        }
        $q = trim((string) $request->query('q', ''));
        $like = $q !== '' ? '%' . addcslashes($q, '%_\\') . '%' : null;

        $counts = PushLogRecipient::where('log_idx', $log->idx)
            ->selectRaw('mq_result, COUNT(*) AS cnt')
            ->groupBy('mq_result')
            ->pluck('cnt', 'mq_result')
            ->map(function ($n) { return (int) $n; })
            ->all();
        $recorded = array_sum($counts) > 0;

        if ($recorded) {
            $query = PushLogRecipient::where('log_idx', $log->idx);
            if ($result !== '') {
                $query->where('mq_result', $result);
            }
            if ($like !== null) {
                $query->where(function ($w) use ($like) {
                    $w->where('mq_user_id', 'like', $like)->orWhere('mq_user_name', 'like', $like);
                });
            }
            $recipients = $query->orderBy('idx')->paginate(self::RECIPIENTS_PER_PAGE)->appends($request->query());
        } else {
            $recipients = $this->requestedRecipients($log, $q, $request);
        }

        return view('admin.push.log_show', [
            'log'          => $log,
            'recorded'     => $recorded,
            'recipients'   => $recipients,
            'counts'       => $counts,
            'resultLabels' => self::RECIPIENT_RESULT_LABELS,
            'filters'      => compact('result', 'q'),
        ]);
    }

    /**
     * 회원별 결과가 없는 이전 발송: 이력에 남은 요청 아이디 목록을 지금의 회원 정보와 붙여 보여준다.
     *
     * @return LengthAwarePaginator|null 전체 발송이라 아이디 목록이 없으면 null
     */
    protected function requestedRecipients(PushLog $log, $q, Request $request)
    {
        $userIds = $log->targetUserIds();
        if (!$userIds) {
            return null;
        }

        $members = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            foreach (Member::whereIn('mq_user_id', $chunk)->get(['idx', 'mq_user_id', 'mq_user_name']) as $m) {
                $members[mb_strtolower($m->mq_user_id, 'UTF-8')] = $m;
            }
        }

        $rows = [];
        foreach ($userIds as $userId) {
            $m = $members[mb_strtolower((string) $userId, 'UTF-8')] ?? null;
            $row = (object) [
                'mq_user_id'   => $m ? $m->mq_user_id : (string) $userId,
                'mq_user_name' => $m ? $m->mq_user_name : null,
                'exists'       => $m !== null,
            ];
            if ($q !== '' && mb_stripos($row->mq_user_id . ' ' . $row->mq_user_name, $q, 0, 'UTF-8') === false) {
                continue;
            }
            $rows[] = $row;
        }

        $page = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * self::RECIPIENTS_PER_PAGE, self::RECIPIENTS_PER_PAGE),
            count($rows),
            self::RECIPIENTS_PER_PAGE,
            $page,
            ['path' => $request->url()]
        ))->appends($request->query());
    }

    /**
     * 편집 화면에서 대상 조건을 바꿀 때 지금 기준 대상 수와 예상 대상자 목록(앞쪽 일부)을 돌려준다.
     */
    public function audience(Request $request)
    {
        $data = $request->validate([
            'target' => ['required', Rule::in(array_keys(PushRule::TARGET_LABELS))],
            'days'   => 'nullable|integer|min:1|max:365',
        ]);

        return response()->json(
            $this->rules->previewAudience($data['target'], $data['days'] ?? null, self::AUDIENCE_PREVIEW_LIMIT)
        );
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        PushRule::create($data + [
            'mq_reg_user_id' => Auth::user()->mq_user_id,
            'mq_reg_date'    => Carbon::now(),
        ]);

        return redirect()->route('admin.push.index')->with('admin_message', '규칙 "' . $data['mq_name'] . '" 을 만들었습니다.');
    }

    public function update(Request $request, $idx)
    {
        $rule = PushRule::findOrFail((int) $idx);
        $data = $this->validated($request);

        $rule->fill($data + ['mq_update_date' => Carbon::now()])->save();

        return redirect()->route('admin.push.index')->with('admin_message', '규칙 "' . $rule->mq_name . '" 을 저장했습니다.');
    }

    public function updateStatus(Request $request, $idx)
    {
        $rule = PushRule::findOrFail((int) $idx);
        $data = $request->validate(['mq_status' => 'required|in:0,1']);

        $rule->mq_status = (int) $data['mq_status'];
        $rule->mq_update_date = Carbon::now();
        $rule->save();

        return redirect()->route('admin.push.index')->with(
            'admin_message',
            '규칙 "' . $rule->mq_name . '" 을 ' . ($rule->isOn() ? '켰습니다.' : '껐습니다.')
        );
    }

    public function destroy($idx)
    {
        $rule = PushRule::findOrFail((int) $idx);
        $rule->delete();

        return redirect()->route('admin.push.index')->with('admin_message', '규칙 "' . $rule->mq_name . '" 을 삭제했습니다.');
    }

    /**
     * 규칙 입력값 검사. 화면의 편집 모달이 보내는 이름 그대로 받는다.
     *
     * @return array mq_push_rules 에 바로 넣을 값
     */
    protected function validated(Request $request)
    {
        $data = $request->validate([
            'mq_name'        => 'required|string|max:100',
            'mq_target'      => ['required', Rule::in(array_keys(PushRule::TARGET_LABELS))],
            'mq_target_days' => 'required_unless:mq_target,' . PushRule::TARGET_ALL . '|nullable|integer|min:1|max:365',
            'mq_frequency'   => ['required', Rule::in([PushRule::FREQ_DAILY, PushRule::FREQ_WEEKLY, PushRule::FREQ_MONTHLY])],
            'mq_weekdays'    => 'required_if:mq_frequency,' . PushRule::FREQ_WEEKLY . '|array',
            'mq_weekdays.*'  => 'integer|between:1,7',
            'mq_month_day'   => 'required_if:mq_frequency,' . PushRule::FREQ_MONTHLY . '|nullable|integer|between:1,31',
            'mq_send_time'   => ['required', Rule::in(PushRule::sendTimeOptions())],
            'mq_title'       => 'required|string|max:100',
            'mq_body'        => 'nullable|string|max:500',
            // 사이트 안의 경로만 받는다. (예: /board-scrap/create)
            'mq_link'        => ['nullable', 'string', 'max:500', 'regex:#^/(?!/)#'],
            'mq_status'      => 'nullable|in:0,1',
        ], [
            'mq_link.regex' => '누르면 열 주소는 / 로 시작하는 사이트 안의 경로로 적어주세요. (예: /board-scrap/create)',
        ], [
            'mq_name'        => '규칙 이름',
            'mq_target'      => '대상',
            'mq_target_days' => '기간(일)',
            'mq_frequency'   => '주기',
            'mq_weekdays'    => '요일',
            'mq_month_day'   => '날짜',
            'mq_send_time'   => '발송 시각',
            'mq_title'       => '제목',
            'mq_body'        => '본문',
            'mq_link'        => '누르면 열 주소',
        ]);

        $frequency = $data['mq_frequency'];
        $weekdays = array_values(array_unique(array_map('intval', $data['mq_weekdays'] ?? [])));
        sort($weekdays);

        return [
            'mq_name'        => $data['mq_name'],
            'mq_target'      => $data['mq_target'],
            'mq_target_days' => $data['mq_target'] === PushRule::TARGET_ALL ? null : (int) $data['mq_target_days'],
            'mq_frequency'   => $frequency,
            'mq_weekdays'    => $frequency === PushRule::FREQ_WEEKLY ? implode(',', $weekdays) : null,
            'mq_month_day'   => $frequency === PushRule::FREQ_MONTHLY ? (int) $data['mq_month_day'] : null,
            'mq_send_time'   => $data['mq_send_time'],
            'mq_title'       => $data['mq_title'],
            'mq_body'        => $data['mq_body'] ?? null,
            'mq_link'        => $data['mq_link'] ?? null,
            'mq_status'      => (int) ($data['mq_status'] ?? 0),
        ];
    }
}
