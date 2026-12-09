<?php

namespace App\Analytics;

/** Small, dependency-free User-Agent reader: browser, OS, device type and bot detection. */
class UserAgent
{
    public const BOT = '/bot\b|bot\/|crawl|spider|slurp|mediapartners|facebookexternalhit|facebookcatalog|meta-externalagent|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|python|curl|wget|httpclient|http-client|go-http|java\/|okhttp|axios|node-fetch|undici|scrapy|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|claudebot|anthropic|ccbot|perplexity|whatsapp|telegrambot|discordbot|skypeuripreview|slackbot|linkedinbot|embedly|bingpreview|yandex(bot|images)|baiduspider|duckduckbot|applebot|amazonbot|seznambot|qwantify|archive\.org|feedfetcher|validator|phantomjs|selenium|puppeteer|playwright/i';

    public static function isBot(?string $ua): bool
    {
        $ua = trim((string) $ua);

        return $ua === '' || strlen($ua) < 20 || (bool) preg_match(self::BOT, $ua);
    }

    /** @return array{browser:string, os:string, device:string} */
    public static function parse(?string $ua): array
    {
        $ua = (string) $ua;
        $browser = match (true) {
            (bool) preg_match('/FBAN|FBAV|FB_IAB/i', $ua) => 'Facebook app',
            str_contains($ua, 'Instagram') => 'Instagram app',
            (bool) preg_match('/Edg(e|A|iOS)?\//', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'UCBrowser') => 'UC Browser',
            str_contains($ua, 'YaBrowser') => 'Yandex',
            (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
            (bool) preg_match('/Safari/', $ua) && (bool) preg_match('/Version\//', $ua) => 'Safari',
            (bool) preg_match('/MSIE|Trident/', $ua) => 'Internet Explorer',
            default => 'Other',
        };
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Windows') => 'Windows',
            (bool) preg_match('/Macintosh|Mac OS X/', $ua) => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Other',
        };
        $device = match (true) {
            (bool) preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) || (str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile')) => 'tablet',
            (bool) preg_match('/Mobi|iPhone|iPod|Android|Opera Mini|IEMobile/i', $ua) => 'mobile',
            default => 'desktop',
        };

        return ['browser' => $browser, 'os' => $os, 'device' => $device];
    }
}
