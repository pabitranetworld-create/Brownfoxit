<?php

namespace App\Analytics;

/** Where a visit came from: direct, search, social, referral or campaign. */
class Source
{
    protected const SEARCH = ['google.' => 'Google', 'bing.com' => 'Bing', 'yahoo.' => 'Yahoo', 'duckduckgo.com' => 'DuckDuckGo', 'yandex.' => 'Yandex', 'baidu.com' => 'Baidu', 'ecosia.org' => 'Ecosia', 'search.brave.com' => 'Brave', 'naver.com' => 'Naver', 'qwant.com' => 'Qwant', 'chatgpt.com' => 'ChatGPT', 'perplexity.ai' => 'Perplexity'];

    protected const SOCIAL = ['facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'fb.me' => 'Facebook', 'messenger.com' => 'Facebook', 'instagram.com' => 'Instagram', 't.co' => 'X (Twitter)', 'twitter.com' => 'X (Twitter)', 'x.com' => 'X (Twitter)', 'linkedin.com' => 'LinkedIn', 'lnkd.in' => 'LinkedIn', 'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'pinterest.' => 'Pinterest', 'reddit.com' => 'Reddit', 'tiktok.com' => 'TikTok', 'whatsapp.com' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'telegram.org' => 'Telegram', 't.me' => 'Telegram', 'behance.net' => 'Behance', 'dribbble.com' => 'Dribbble', 'quora.com' => 'Quora'];

    /** @return array{source:string, host:?string, engine:?string, campaign:?string} */
    public static function classify(?string $referrer, string $ownHost, array $query): array
    {
        $host = $referrer ? strtolower((string) parse_url($referrer, PHP_URL_HOST)) : '';
        $host = preg_replace('/^(www\.|m\.|l\.|lm\.|mobile\.)/', '', $host);
        $own = preg_replace('/^www\./', '', strtolower($ownHost));
        if ($host === $own || $host === '') {
            $host = null;
        }
        $utm = trim((string) ($query['utm_source'] ?? ''));
        $campaign = trim((string) ($query['utm_campaign'] ?? '')) ?: ($utm ?: null);

        if ($host) {
            foreach (self::SEARCH as $needle => $name) {
                if (str_contains($host, $needle)) {
                    return ['source' => 'search', 'host' => $host, 'engine' => $name, 'campaign' => $campaign ? mb_substr($campaign, 0, 120) : null];
                }
            }
            foreach (self::SOCIAL as $needle => $name) {
                if ($host === $needle || str_ends_with($host, '.'.$needle) || ($needle[-1] === '.' && str_contains($host, $needle))) {
                    return ['source' => 'social', 'host' => $name, 'engine' => null, 'campaign' => $campaign ? mb_substr($campaign, 0, 120) : null];
                }
            }
        }
        if ($utm !== '' || isset($query['gclid']) || isset($query['fbclid'])) {
            $name = $utm !== '' ? $utm : (isset($query['gclid']) ? 'Google Ads' : 'Facebook');

            return ['source' => isset($query['fbclid']) && $utm === '' ? 'social' : 'campaign', 'host' => $host ?: mb_substr($name, 0, 120), 'engine' => null, 'campaign' => mb_substr($campaign ?: $name, 0, 120)];
        }
        if ($host) {
            return ['source' => 'referral', 'host' => mb_substr($host, 0, 120), 'engine' => null, 'campaign' => null];
        }

        return ['source' => 'direct', 'host' => null, 'engine' => null, 'campaign' => null];
    }
}
