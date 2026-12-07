@extends('admin.layouts.app')

@section('title', '앱 푸시관리')

@php
    $resultChip = [
        'sent'    => 'bg-emerald-50 text-emerald-700',
        'failed'  => 'bg-red-50 text-red-600',
        'skipped' => 'bg-gray-100 text-gray-500',
    ];
    $total = array_sum($counts);
@endphp

@section('content')
@include('admin.push.tabs', ['active' => 'logs'])

<a href="{{ route('admin.push.logs') }}" class="inline-flex items-center gap-1 text-[13px] text-gray-400 hover:text-ink mb-3">
    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m15 6-6 6 6 6"/></svg>발송 이력
</a>

{{-- 알림 내용 --}}
<div class="bg-white rounded-xl border border-gray-200 p-6 mb-5">
    <div class="flex flex-wrap items-center gap-2 mb-3">
        @include('admin.partials.push_source', ['log' => $log])
        @include('admin.partials.push_status', ['log' => $log])
        <span class="text-[12px] text-gray-400 font-outfit">#{{ $log->idx }}</span>
    </div>
    <h2 class="text-lg font-bold break-all">{{ $log->mq_title }}</h2>
    @if($log->mq_body !== null && $log->mq_body !== '')
        <p class="text-[13px] text-gray-600 mt-1 whitespace-pre-line break-all">{{ $log->mq_body }}</p>
    @endif

    <dl class="mt-5 grid sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-3 text-[13px]">
        <div><dt class="text-[12px] text-gray-400">대상</dt><dd class="mt-0.5">@include('admin.partials.push_target', ['log' => $log])</dd></div>
        <div><dt class="text-[12px] text-gray-400">요청 시각</dt><dd class="mt-0.5 font-outfit">{{ optional($log->mq_reg_date)->format('Y-m-d H:i:s') ?: '-' }}</dd></div>
        <div><dt class="text-[12px] text-gray-400">발송 완료 시각</dt><dd class="mt-0.5 font-outfit">{{ optional($log->mq_send_date)->format('Y-m-d H:i:s') ?: '-' }}</dd></div>
        <div><dt class="text-[12px] text-gray-400">기기 (대상 / 성공 / 실패)</dt>
            <dd class="mt-0.5 font-outfit">{{ number_format($log->mq_target_count) }} / <span class="text-emerald-600">{{ number_format($log->mq_success_count) }}</span> / <span class="{{ $log->mq_failure_count ? 'text-point1' : 'text-gray-400' }}">{{ number_format($log->mq_failure_count) }}</span></dd></div>
        <div class="sm:col-span-2 lg:col-span-4"><dt class="text-[12px] text-gray-400">누르면 열 주소</dt><dd class="mt-0.5 break-all text-gray-600">{{ $log->mq_link ?: '-' }}</dd></div>
        @if($log->mq_error)
            <div class="sm:col-span-2 lg:col-span-4"><dt class="text-[12px] text-gray-400">오류</dt><dd class="mt-0.5 break-all text-red-600">{{ $log->mq_error }}</dd></div>
        @endif
    </dl>
</div>

{{-- 받는 회원 --}}
<div class="bg-white rounded-xl border border-gray-200">
    <div class="p-4 border-b border-gray-100 flex flex-wrap items-center gap-3">
        <h3 class="font-bold mr-2">받는 회원</h3>
        @if($recorded)
            <div class="flex flex-wrap items-center gap-1 text-[13px]">
                <a href="{{ route('admin.push.logs.show', ['idx' => $log->idx, 'q' => $filters['q'] ?: null]) }}"
                   class="px-3 py-1 rounded-full {{ $filters['result'] === '' ? 'bg-point text-white' : 'text-gray-500 hover:bg-gray-100' }}">전체 {{ number_format($total) }}</a>
                @foreach($resultLabels as $value => $label)
                    <a href="{{ route('admin.push.logs.show', ['idx' => $log->idx, 'result' => $value, 'q' => $filters['q'] ?: null]) }}"
                       class="px-3 py-1 rounded-full {{ $filters['result'] === $value ? 'bg-point text-white' : 'text-gray-500 hover:bg-gray-100' }}">{{ $label }} {{ number_format($counts[$value] ?? 0) }}</a>
                @endforeach
            </div>
        @endif
        @if($recipients !== null)
            <form method="GET" action="{{ route('admin.push.logs.show', $log->idx) }}" class="ml-auto flex items-center gap-2">
                @if($filters['result'] !== '')<input type="hidden" name="result" value="{{ $filters['result'] }}">@endif
                <div class="flex items-center gap-2 border border-gray-200 rounded-lg px-3 py-1.5 w-60 text-gray-400">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                    <input name="q" value="{{ $filters['q'] }}" class="text-[13px] outline-none flex-1 min-w-0 text-ink" placeholder="아이디 / 이름">
                </div>
                <button class="text-[13px] bg-point text-white rounded-lg px-4 py-1.5">검색</button>
            </form>
        @endif
    </div>

    @if($recipients === null)
        <div class="py-12 px-6 text-center text-[13px] text-gray-400">
            회원별 결과가 없습니다. 받을 기기가 없었거나, 회원별 결과를 기록하기 전에 보낸 발송입니다.
        </div>
    @else
        @if(!$recorded)
            <div class="px-5 py-3 text-[12px] text-amber-700 bg-amber-50 border-b border-amber-100">
                회원별 결과를 기록하기 전에 보낸 발송입니다. 요청한 회원 목록만 보여주며, 회원별로 받았는지는 알 수 없습니다.
            </div>
        @endif
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] whitespace-nowrap">
                <thead class="bg-surface text-gray-500 text-[12px]">
                    <tr>
                        <th class="text-left py-3 pl-5">회원</th>
                        @if($recorded)
                            <th class="text-left">결과</th>
                            <th class="text-right">기기</th>
                            <th class="text-right">성공</th>
                            <th class="text-right">실패</th>
                            <th class="text-left pl-6 pr-5">사유</th>
                        @else
                            <th class="text-left pr-5">비고</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recipients as $r)
                        <tr class="hover:bg-surface">
                            <td class="py-3 pl-5">
                                <a href="{{ route('admin.members.index', ['q' => $r->mq_user_id]) }}" class="hover:underline">
                                    <span class="font-semibold">{{ $r->mq_user_name ?: '-' }}</span>
                                    <span class="text-gray-400">{{ $r->mq_user_id }}</span>
                                </a>
                            </td>
                            @if($recorded)
                                <td><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $resultChip[$r->mq_result] ?? 'bg-gray-100 text-gray-500' }}">{{ $resultLabels[$r->mq_result] ?? $r->mq_result }}</span></td>
                                <td class="text-right font-outfit">{{ number_format($r->mq_device_count) }}</td>
                                <td class="text-right font-outfit text-emerald-600">{{ number_format($r->mq_success_count) }}</td>
                                <td class="text-right font-outfit {{ $r->mq_failure_count ? 'text-point1' : 'text-gray-300' }}">{{ number_format($r->mq_failure_count) }}</td>
                                <td class="pl-6 pr-5 text-gray-500 max-w-xs"><div class="truncate" title="{{ $r->mq_reason }}">{{ $r->mq_reason ?: '-' }}</div></td>
                            @else
                                <td class="pr-5 text-gray-400">{{ $r->exists ? '' : '지금은 없는 아이디' }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12 text-center text-gray-400">조건에 맞는 회원이 없습니다.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-[12px] text-gray-500 border-t border-gray-100">
            <span>{{ number_format($recipients->total()) }}명</span>
            {{ $recipients->links('vendor.pagination.tailwind') }}
        </div>
    @endif
</div>
@endsection
