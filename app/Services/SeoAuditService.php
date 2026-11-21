<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class SeoAuditService
{
    public function run(): array
    {
        $base = rtrim((string) SiteSetting::get('seo.site_url', config('app.url')), '/');
        $host = strtolower((string) parse_url($base, PHP_URL_HOST));

        if (! $this->isSafePublicBase($base) || ! $this->resolvesToPublicAddress($host)) {
            throw new \RuntimeException('برای اجرای اسکن، ابتدا دامنه عمومی HTTPS را در تنظیمات سئو ثبت کن.');
        }

        $sitemapUrl = $base.'/sitemap.xml';
        $sitemapResponse = Http::accept('application/xml,text/xml')
            ->connectTimeout(2)->timeout(3)
            ->withOptions(['allow_redirects' => false])
            ->get($sitemapUrl);

        if (! $sitemapResponse->successful()) {
            throw new \RuntimeException('نقشه سایت قابل دریافت نیست (HTTP '.$sitemapResponse->status().').');
        }

        $xml = @simplexml_load_string($sitemapResponse->body(), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if (! $xml) {
            throw new \RuntimeException('ساختار XML نقشه سایت معتبر نیست.');
        }

        $urls = [];
        $entries = $xml->xpath('//*[local-name()="url"]/*[local-name()="loc"]') ?: [];
        foreach ($entries as $entry) {
            // XPath already returns the <loc> element itself; reading $entry->loc would always be empty.
            $url = trim((string) $entry);
            if ($this->isSameOriginUrl($url, $base)) {
                $urls[$url] = true;
            }
            if (count($urls) >= 8) {
                break;
            }
        }

        if ($urls === []) {
            throw new \RuntimeException('هیچ صفحه عمومی قابل بررسی در نقشه سایت پیدا نشد.');
        }

        $keywords = $this->targetKeywords();
        $pages = [];
        foreach (array_keys($urls) as $url) {
            $pages[] = $this->inspectPage($url, $base, $keywords);
        }

        $issues = collect($pages)->flatMap(fn (array $page) => $page['issues'])->values();
        $summary = [
            'pages_checked' => count($pages),
            'errors' => $issues->where('severity', 'error')->count(),
            'warnings' => $issues->where('severity', 'warning')->count(),
            'passed' => $issues->where('severity', 'success')->count(),
        ];

        $report = [
            'scanned_at' => now()->toIso8601String(),
            'base_url' => $base,
            'summary' => $summary,
            'pages' => $pages,
        ];

        SiteSetting::set('seo.last_audit', $report);

        return $report;
    }

    private function inspectPage(string $url, string $base, array $keywords = []): array
    {
        $issues = [];
        try {
            $response = Http::accept('text/html')
                ->connectTimeout(3)->timeout(6)
                ->withOptions(['allow_redirects' => false])
                ->get($url);
            $status = $response->status();
            if (! $response->successful()) {
                return [
                    'url' => $url, 'status' => $status, 'title' => '', 'description' => '',
                    'h1_count' => 0, 'image_count' => 0, 'images_missing_alt' => 0,
                    'internal_links' => 0,
                    'issues' => [[
                        'severity' => 'error', 'code' => 'http_status',
                        'title' => 'صفحه پاسخ موفق نمی‌دهد',
                        'detail' => 'کد پاسخ HTTP '.$status.' دریافت شد؛ وضعیت صفحه و مسیر آن را بررسی کن.',
                    ]],
                ];
            }

            $html = $response->body();
            $dom = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($dom);

            $title = trim((string) ($xpath->query('//title')->item(0)?->textContent ?? ''));
            $descriptionNode = $xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]')->item(0);
            $description = trim((string) ($descriptionNode?->getAttribute('content') ?? ''));
            $h1Count = $xpath->query('//h1')->length;
            $canonicalNode = $xpath->query('//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]')->item(0);
            $canonical = trim((string) ($canonicalNode?->getAttribute('href') ?? ''));
            $images = $xpath->query('//img');
            $missingAlt = 0;
            foreach ($images as $image) {
                if (! $image->hasAttribute('alt') || trim($image->getAttribute('alt')) === '') {
                    $missingAlt++;
                }
            }
            $links = $xpath->query('//a[@href]');
            $internalLinks = 0;
            foreach ($links as $link) {
                $href = trim($link->getAttribute('href'));
                if ($href !== '' && (str_starts_with($href, '/') || $this->isSameOriginUrl($href, $base))) {
                    $internalLinks++;
                }
            }
            $robotsNode = $xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="robots"]')->item(0);
            $robots = strtolower((string) ($robotsNode?->getAttribute('content') ?? ''));
            $h1Texts = [];
            foreach ($xpath->query('//h1') as $heading) { $h1Texts[] = trim((string) $heading->textContent); }
            $bodyText = trim((string) ($xpath->query('//body')->item(0)?->textContent ?? ''));
            $keywordAnalysis = $this->analyzeKeywords($keywords, $url, $title, $description, $h1Texts, $bodyText);

            $this->addIssue($issues, $title !== '', 'error', 'missing_title', 'عنوان صفحه وجود ندارد', 'برای صفحه یک عنوان یکتا و توصیفی تعیین کن.');
            if ($title !== '') {
                $length = mb_strlen($title);
                $this->addIssue($issues, $length >= 25 && $length <= 65, 'warning', 'title_length', 'طول عنوان نیاز به بررسی دارد', 'عنوان فعلی '.$length.' نویسه است؛ عنوان را روشن و مختصر نگه دار.');
            }
            $this->addIssue($issues, $description !== '', 'warning', 'missing_description', 'توضیحات متا وجود ندارد', 'یک توضیح اختصاصی و مرتبط برای صفحه بنویس.');
            if ($description !== '') {
                $length = mb_strlen($description);
                $this->addIssue($issues, $length >= 70 && $length <= 170, 'warning', 'description_length', 'طول توضیحات متا نیاز به بررسی دارد', 'توضیحات فعلی '.$length.' نویسه است؛ پیام اصلی صفحه را در ابتدای آن بیاور.');
            }
            $this->addIssue($issues, $h1Count === 1, 'warning', 'h1_count', 'ساختار تیتر اصلی نیاز به بررسی دارد', 'تعداد H1 صفحه '.$h1Count.' است؛ بهتر است هر صفحه یک تیتر اصلی روشن داشته باشد.');
            $this->addIssue($issues, $canonical !== '', 'warning', 'missing_canonical', 'تگ Canonical وجود ندارد', 'آدرس اصلی و ترجیحی صفحه را مشخص کن.');
            if ($canonical !== '') {
                $this->addIssue($issues, $this->isSameOriginUrl($canonical, $base), 'error', 'canonical_origin', 'Canonical به دامنه دیگری اشاره می‌کند', 'آدرس Canonical را به نسخه اصلی همین دامنه محدود کن.');
            }
            $this->addIssue($issues, $missingAlt === 0, 'warning', 'image_alt', 'تصویر بدون متن جایگزین وجود دارد', $missingAlt.' تصویر فاقد alt هستند؛ برای تصاویر معنادار توضیح کوتاه بنویس.');
            $this->addIssue($issues, ! str_contains($robots, 'noindex'), 'error', 'noindex', 'صفحه با noindex علامت‌گذاری شده است', 'اگر صفحه باید در گوگل دیده شود، علت noindex را بررسی کن.');

            if ($issues === []) {
                $issues[] = ['severity' => 'success', 'code' => 'basic_checks_passed', 'title' => 'بررسی‌های پایه موفق بود', 'detail' => 'در این اسکن مشکل مشخصی در موارد پایه پیدا نشد.'];
            }

            return [
                'url' => $url, 'status' => $status, 'title' => $title,
                'description' => $description, 'h1_count' => $h1Count,
                'image_count' => $images->length, 'images_missing_alt' => $missingAlt,
                'internal_links' => $internalLinks, 'keyword_analysis' => $keywordAnalysis, 'issues' => $issues,
            ];
        } catch (Throwable $exception) {
            return [
                'url' => $url, 'status' => 0, 'title' => '', 'description' => '',
                'h1_count' => 0, 'image_count' => 0, 'images_missing_alt' => 0,
                'internal_links' => 0,
                'issues' => [[
                    'severity' => 'error', 'code' => 'fetch_failed',
                    'title' => 'بررسی صفحه ناموفق بود',
                    'detail' => Str::limit($exception->getMessage(), 180),
                ]],
            ];
        }
    }


    private function targetKeywords(): array
    {
        $raw = (string) SiteSetting::get('seo.target_keywords', '');
        return collect(preg_split('/\\r\\n|\\r|\\n|,|،/u', $raw) ?: [])
            ->map(fn ($keyword) => trim(preg_replace('/\\s+/u', ' ', (string) $keyword)))
            ->filter(fn ($keyword) => mb_strlen($keyword) >= 2 && mb_strlen($keyword) <= 100)
            ->unique(fn ($keyword) => mb_strtolower($keyword))
            ->take(30)->values()->all();
    }

    private function analyzeKeywords(array $keywords, string $url, string $title, string $description, array $h1Texts, string $bodyText): array
    {
        $normalize = static function (string $value): string {
            $value = str_replace(["ي", "ك", "‌"], ["ی", "ک", " "], mb_strtolower($value));
            return trim(preg_replace('/\\s+/u', ' ', $value));
        };
        $normalizedTitle = $normalize($title);
        $normalizedDescription = $normalize($description);
        $normalizedH1 = $normalize(implode(' ', $h1Texts));
        $normalizedBody = $normalize($bodyText);
        $normalizedPath = $normalize((string) parse_url($url, PHP_URL_PATH));
        $wordCount = max(1, count(preg_split('/\\s+/u', $normalizedBody, -1, PREG_SPLIT_NO_EMPTY) ?: []));

        return array_map(function (string $keyword) use ($normalize, $normalizedTitle, $normalizedDescription, $normalizedH1, $normalizedBody, $normalizedPath, $wordCount) {
            $needle = $normalize($keyword);
            $count = static fn (string $haystack): int => $needle === '' ? 0 : substr_count($haystack, $needle);
            $titleMatch = $count($normalizedTitle) > 0;
            $descriptionMatch = $count($normalizedDescription) > 0;
            $h1Match = $count($normalizedH1) > 0;
            $urlMatch = $count($normalizedPath) > 0;
            $bodyOccurrences = $count($normalizedBody);
            $recommendations = [];
            if (! $titleMatch) $recommendations[] = 'عبارت «'.$keyword.'» را به شکل طبیعی در عنوان سئو قرار بده.';
            if (! $descriptionMatch) $recommendations[] = 'توضیحات متا را بازنویسی کن تا این عبارت و مزیت اصلی صفحه را پوشش دهد.';
            if (! $h1Match) $recommendations[] = 'در صورت تناسب با موضوع، عبارت را در تیتر اصلی صفحه (H1) بیاور.';
            if (! $urlMatch) $recommendations[] = 'اگر با ساختار سایت سازگار است، از نشانی کوتاه و مرتبط استفاده کن؛ URL موجود را بدون ریدایرکت تغییر نده.';
            if ($bodyOccurrences === 0) $recommendations[] = 'محتوای اصلی صفحه هنوز این موضوع را پوشش نمی‌دهد؛ یک بخش مفید و واقعی درباره آن اضافه کن.';
            if ($bodyOccurrences > 0 && $bodyOccurrences / $wordCount > 0.04) $recommendations[] = 'تکرار عبارت زیاد است؛ متن را طبیعی‌تر کن و از تکرار مصنوعی کلمه کلیدی پرهیز کن.';
            if ($recommendations === []) $recommendations[] = 'پوشش اولیه این کلمه در عناصر اصلی مناسب است؛ کیفیت محتوا و پاسخ‌گویی به نیت جست‌وجو را تقویت کن.';
            $score = (int) round(($titleMatch ? 25 : 0) + ($descriptionMatch ? 15 : 0) + ($h1Match ? 20 : 0) + ($urlMatch ? 10 : 0) + ($bodyOccurrences > 0 ? 30 : 0));
            return ['keyword' => $keyword, 'score' => $score, 'title_match' => $titleMatch, 'description_match' => $descriptionMatch, 'h1_match' => $h1Match, 'url_match' => $urlMatch, 'body_occurrences' => $bodyOccurrences, 'recommendations' => $recommendations];
        }, $keywords);
    }

    private function addIssue(array &$issues, bool $passed, string $severity, string $code, string $title, string $detail): void
    {
        if (! $passed) {
            $issues[] = compact('severity', 'code', 'title', 'detail');
        }
    }

    private function isSafePublicBase(string $url): bool
    {
        $parts = parse_url($url);
        return filter_var($url, FILTER_VALIDATE_URL)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && ! empty($parts['host'])
            && empty($parts['user']) && empty($parts['pass'])
            && in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
            && ! isset($parts['query']) && ! isset($parts['fragment'])
            && ! in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '::1'], true);
    }

    private function resolvesToPublicAddress(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        $addresses = gethostbynamel($host) ?: [];
        if ($addresses === []) {
            return false;
        }
        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    private function isSameOriginUrl(string $url, string $base): bool
    {
        $parts = parse_url($url);
        $baseParts = parse_url($base);
        if (! filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        return strtolower((string) ($parts['host'] ?? '')) === strtolower((string) ($baseParts['host'] ?? ''))
            && (int) ($parts['port'] ?? 443) === (int) ($baseParts['port'] ?? 443)
            && empty($parts['user']) && empty($parts['pass']);
    }
}
