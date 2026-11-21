<?php

namespace App\Services\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * مقصد بعد از ورود: کسی که از بازار وارد شده در بازار می‌ماند؛ بقیه مثل قبل به پنل مدیریت ساختمان می‌روند.
 *
 * - مبدأ فقط با یک کلید ثابت («market») در سشن ذخیره می‌شود، نه آدرس آزاد.
 * - آدرس بازگشت (?redirect= یا url.intended) فقط وقتی پذیرفته می‌شود که روی همین دامین و زیر مسیرهای بازار باشد
 *   (جلوگیری از open redirect).
 * - سشن و دسترسی کاربر فرقی نمی‌کند؛ فقط صفحه‌ی اول بعد از ورود عوض می‌شود.
 */
class PostLoginRedirect
{
    public const SESSION_KEY = 'login_origin';

    public const MARKET = 'market';

    private const MARKET_PATH = '#^/(properties|property-requests|my/(properties|property-requests|saved-properties|wallet|property-inquiries))(/|$)#';

    /** هنگام نمایش صفحه‌ی ورود صدا زده می‌شود. */
    public function rememberFromRequest(Request $request, bool $pendingLogin): void
    {
        $session = $request->session();
        $back = $this->marketPath($request, $request->query('redirect'));
        $intended = $this->marketPath($request, $session->get('url.intended')); // کاربر مهمانی که صفحه‌ی محافظت‌شده‌ی بازار را باز کرده

        if ($back !== null) {
            $session->put('url.intended', $back);
        }

        if ($request->query('from') === self::MARKET || $back !== null || $intended !== null) {
            $session->put(self::SESSION_KEY, self::MARKET);
        } elseif (! $pendingLogin) {
            // ورود تازه از جای دیگر (مثلاً صفحه‌ی اصلی): مبدأ قبلی نباید بماند.
            $session->forget(self::SESSION_KEY);
        }
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    public function originOf(Request $request): ?string
    {
        $origin = $request->session()->get(self::SESSION_KEY);

        return $origin === self::MARKET ? self::MARKET : null;
    }

    public function redirectAfterLogin(Request $request): RedirectResponse
    {
        $session = $request->session();
        $origin = $session->pull(self::SESSION_KEY);
        $intended = $this->marketPath($request, $session->get('url.intended'));

        if ($origin === self::MARKET || $intended !== null) {
            if ($intended !== null) {
                $session->forget('url.intended');
            }

            return redirect($intended ?? route('properties.index'));
        }

        return redirect()->route('dashboard');
    }

    /** فقط مسیر (و query) داخل بازار و روی همین هاست؛ در غیر این صورت null. */
    private function marketPath(Request $request, mixed $candidate): ?string
    {
        if (! is_string($candidate) || $candidate === '' || strlen($candidate) > 2048 || str_contains($candidate, '\\')) {
            return null;
        }

        $parts = parse_url($candidate);
        if ($parts === false) {
            return null;
        }
        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        if (isset($parts['host']) && strcasecmp($parts['host'], $request->getHost()) !== 0) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')
            || preg_match('#(^|/)\.\.(/|$)#', $path) === 1
            || preg_match(self::MARKET_PATH, $path) !== 1) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
