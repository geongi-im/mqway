<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * MQ Clip 로그인 연결 (SSO).
 *
 * Clip 이 /sso/clip?state=... 로 보내면 MQWAY 로그인을 확인하고, 회원 번호를 담은 짧은 서명 토큰(JWT, HS256)을
 * 붙여 Clip 으로 돌려보낸다. 돌아갈 주소는 설정값(services.clip.callback_url) 하나로 고정한다.
 * 요청에서 받으면 토큰이 다른 사이트로 새어 나갈 수 있다.
 */
class ClipSsoController extends Controller
{
    /** 토큰이 살아 있는 시간(초) */
    const TOKEN_TTL = 60;

    /** 서명 키 최소 길이 (Clip 의 MQWAY_SSO_SECRET 과 같은 기준) */
    const SECRET_MIN = 32;

    /**
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function redirect(Request $request)
    {
        $callbackUrl = (string) config('services.clip.callback_url');
        $secret = (string) config('services.clip.secret');

        if ($callbackUrl === '' || strlen($secret) < self::SECRET_MIN) {
            abort(404);
        }

        $state = $request->query('state');
        if (!is_string($state) || !preg_match('/\A[A-Za-z0-9_-]{20,128}\z/', $state)) {
            abort(400);
        }

        // auth 미들웨어를 쓰지 않는 이유: Authenticate 가 돌아올 주소를 url()->current() 로 저장해
        // ?state= 가 사라진다. guest() 는 주소 전체를 저장한다.
        if (!Auth::check()) {
            return redirect()->guest(route('login'));
        }

        $member = Auth::user();
        // 소셜 로그인은 상태를 확인하지 않으므로 여기서 막는다.
        if ((int) $member->mq_status !== 1) {
            abort(403);
        }

        $now = time();
        $token = $this->makeToken([
            'iss' => 'mqway',
            'aud' => 'mq-clip',
            'sub' => (string) $member->idx,
            'name' => (string) $member->mq_user_name,
            'picture' => $member->mq_profile_image
                ? asset('storage/uploads/profile/' . rawurlencode($member->mq_profile_image))
                : null,
            'state' => $state,
            'iat' => $now,
            'exp' => $now + self::TOKEN_TTL,
        ], $secret);

        return redirect()->away($callbackUrl . '?' . http_build_query(['token' => $token]))
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * MQ Clip 에서 로그인하러 온 사람인지 본다. redirect() 가 저장해 둔 돌아갈 주소로 알아챈다.
     * 로그인 / 회원가입 화면의 안내와 가입 뒤 돌려보내기에 쓴다.
     *
     * @return bool
     */
    public static function isPending()
    {
        return parse_url((string) session('url.intended'), PHP_URL_PATH) === route('sso.clip', [], false);
    }

    /**
     * HS256 으로 서명한 JWT 를 만든다.
     *
     * @param array $claims
     * @param string $secret
     * @return string
     */
    private function makeToken(array $claims, $secret)
    {
        $body = $this->base64Url(json_encode(['typ' => 'JWT', 'alg' => 'HS256']))
            . '.' . $this->base64Url(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $body . '.' . $this->base64Url(hash_hmac('sha256', $body, $secret, true));
    }

    /**
     * @param string $value
     * @return string
     */
    private function base64Url($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
