{{-- MQ Clip 에서 로그인하러 온 사람에게만 보이는 안내. $title, $message: 화면별 문구 --}}
@if (\App\Http\Controllers\Auth\ClipSsoController::isPending())
    <div class="mb-6 rounded-md border border-gray-200 border-l-4 border-l-point1 bg-primary px-4 py-3 text-left" id="clip-notice">
        <p class="text-sm font-semibold text-secondary">{{ $title }}</p>
        <p class="mt-1 text-sm text-gray-600">{{ $message }}</p>
    </div>
@endif
