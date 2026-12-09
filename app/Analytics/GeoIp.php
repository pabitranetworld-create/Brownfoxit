<?php

namespace App\Analytics;

use Illuminate\Support\Facades\Http;

/**
 * IP → country, from the free DB-IP "IP to Country Lite" database (CC BY 4.0, https://db-ip.com).
 * The monthly CSV is turned into two sorted binary files (IPv4, IPv6) with fixed-size records,
 * so a lookup is a binary search of ~20 file reads — no database, no external calls per visit.
 */
class GeoIp
{
    protected const V4 = 10;  // 4 + 4 + 2 bytes

    protected const V6 = 34;  // 16 + 16 + 2 bytes

    public static function dir(): string
    {
        return storage_path('app/geoip');
    }

    public static function installed(): bool
    {
        return is_file(self::dir().'/v4.bin') && filesize(self::dir().'/v4.bin') > 1000;
    }

    public static function updatedAt(): ?string
    {
        return self::installed() ? date('Y-m-d', (int) filemtime(self::dir().'/v4.bin')) : null;
    }

    /** Download this month's database (or last month's) and rebuild the lookup files. */
    public static function update(): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '256M');
        $dir = self::dir();
        @mkdir($dir, 0755, true);
        $gz = $dir.'/download.csv.gz';
        $ok = false;
        foreach ([now(), now()->subMonthNoOverflow()] as $month) {
            $url = 'https://download.db-ip.com/free/dbip-country-lite-'.$month->format('Y-m').'.csv.gz';
            try {
                $res = Http::timeout(120)->withOptions(['sink' => $gz])->get($url);
                if ($res->successful() && filesize($gz) > 100000) {
                    $ok = true;
                    break;
                }
            } catch (\Throwable) {
            }
        }
        if (! $ok) {
            @unlink($gz);

            return ['ok' => false, 'message' => 'Could not download the country database from db-ip.com. Please try again later.'];
        }

        $in = gzopen($gz, 'r');
        $v4 = fopen($dir.'/v4.tmp', 'w');
        $v6 = fopen($dir.'/v6.tmp', 'w');
        $n4 = $n6 = 0;
        while (($line = gzgets($in, 512)) !== false) {
            $p = str_getcsv(trim($line), ',', '"', '');
            if (count($p) < 3 || strlen($p[2]) !== 2) {
                continue;
            }
            $a = @inet_pton($p[0]);
            $b = @inet_pton($p[1]);
            if ($a === false || $b === false) {
                continue;
            }
            $cc = strtoupper($p[2]);
            if (strlen($a) === 4) {
                fwrite($v4, $a.$b.$cc);
                $n4++;
            } elseif (strlen($a) === 16) {
                fwrite($v6, $a.$b.$cc);
                $n6++;
            }
        }
        gzclose($in);
        fclose($v4);
        fclose($v6);
        @unlink($gz);
        if ($n4 < 1000) {
            return ['ok' => false, 'message' => 'The downloaded file did not look right. Please try again later.'];
        }
        rename($dir.'/v4.tmp', $dir.'/v4.bin');
        rename($dir.'/v6.tmp', $dir.'/v6.bin');

        return ['ok' => true, 'message' => "Country database updated ({$n4} IPv4 and {$n6} IPv6 ranges)."];
    }

    public static function country(?string $ip): ?string
    {
        $bin = $ip ? @inet_pton($ip) : false;
        if ($bin === false) {
            return null;
        }
        $v6 = strlen($bin) === 16;
        $file = self::dir().($v6 ? '/v6.bin' : '/v4.bin');
        $size = $v6 ? self::V6 : self::V4;
        $len = $v6 ? 16 : 4;
        if (! is_file($file)) {
            return null;
        }
        $fh = fopen($file, 'rb');
        $lo = 0;
        $hi = intdiv((int) filesize($file), $size) - 1;
        $found = null;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            fseek($fh, $mid * $size);
            $rec = fread($fh, $size);
            $start = substr($rec, 0, $len);
            $end = substr($rec, $len, $len);
            if (strcmp($bin, $start) < 0) {
                $hi = $mid - 1;
            } elseif (strcmp($bin, $end) > 0) {
                $lo = $mid + 1;
            } else {
                $found = substr($rec, 2 * $len, 2);
                break;
            }
        }
        fclose($fh);

        return $found && $found !== 'ZZ' ? $found : null;
    }

    public static function name(?string $cc): string
    {
        if (! $cc) {
            return 'Unknown';
        }
        if (class_exists(\Locale::class)) {
            $n = \Locale::getDisplayRegion('-'.$cc, 'en');
            if ($n && $n !== $cc) {
                return $n;
            }
        }

        return $cc;
    }

    public static function flag(?string $cc): string
    {
        if (! $cc || ! preg_match('/^[A-Z]{2}$/', $cc)) {
            return '🌐';
        }

        return mb_chr(0x1F1E6 + ord($cc[0]) - 65).mb_chr(0x1F1E6 + ord($cc[1]) - 65);
    }
}
