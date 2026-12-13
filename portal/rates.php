<?php
/* =====================================================================
   rates.php: exchange rates for the Nexora application fee (units of each currency per 1 USD).
   Used in two ways:
   1. Opened directly (fee converter on admission.php): answers JSON.
   2. Included by api.php with NX_RATES_LIB defined: only defines nx_rates_data(),
      so the checkout charges with exactly the same numbers the visitor saw.
   Rates are fetched at most once every 6 hours and saved in rates-cache.json next to this file
   (this folder must be writable by PHP). If the source is down, the last saved copy is used and
   the source is tried again after 10 minutes; with no saved copy the sample rates below are used.
   The fee (US$) is set in the admin: web-payment-list.php, Settings (portal_settings.fee_usd).
   Optional server environment settings: RATES_URL, RATE_MARGIN_PERCENT
   ===================================================================== */

if (!function_exists('nx_rates_data')) {
    function nx_rates_data($feeUsd = 50)
    {
        $feeUsd = $feeUsd > 0 ? (float)$feeUsd : 50;   // fixed application fee in US dollars
        $sample = [
            'USD' => 1, 'BDT' => 124, 'EUR' => 0.92, 'GBP' => 0.79, 'CNY' => 7.2, 'JPY' => 150, 'RUB' => 92, 'AUD' => 1.52,
            'CAD' => 1.37, 'CHF' => 0.88, 'KRW' => 1330, 'SGD' => 1.34, 'MYR' => 4.7, 'AED' => 3.67, 'SAR' => 3.75, 'INR' => 83,
            'PKR' => 280, 'NPR' => 133, 'IDR' => 15700, 'PHP' => 56, 'THB' => 35, 'VND' => 25000, 'LKR' => 300,
        ];
        $url    = getenv('RATES_URL') ?: 'https://open.er-api.com/v6/latest/USD';
        $margin = (float)(getenv('RATE_MARGIN_PERCENT') ?: 0);
        $cache  = __DIR__ . '/rates-cache.json';
        $ttl    = 6 * 3600;
        $retry  = 600;

        $answer = function ($rates, $source, $updated) use ($feeUsd, $sample) {
            $clean = [];
            foreach ($sample as $c => $fallback) {
                $v = $rates[$c] ?? null;
                $clean[$c] = ($c === 'USD') ? 1 : ((is_numeric($v) && $v > 0) ? (float)$v : $fallback);
            }
            return ['base' => 'USD', 'fee' => $feeUsd, 'rates' => $clean, 'source' => $source, 'updated' => $updated];
        };

        $saved = is_file($cache) ? json_decode((string)@file_get_contents($cache), true) : null;
        $hasSaved = is_array($saved) && isset($saved['rates']) && is_array($saved['rates']);
        if ($hasSaved && !empty($saved['updated']) && time() - (int)strtotime($saved['updated']) < $ttl) {
            return $answer($saved['rates'], 'live', $saved['updated']);
        }
        if ($hasSaved && time() - (int)($saved['checked'] ?? 0) < $retry) {
            return $answer($saved['rates'], empty($saved['updated']) ? 'sample' : 'live', $saved['updated'] ?? null);
        }

        $rates = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $j   = ($body !== false && $code === 200) ? json_decode((string)$body, true) : null;
            $src = is_array($j) ? ($j['rates'] ?? $j['conversion_rates'] ?? null) : null;
            if (is_array($src)) {
                $rates = [];
                foreach ($sample as $c => $fallback) {
                    $v = $src[$c] ?? null;
                    if ($c === 'USD') {
                        $rates[$c] = 1;
                    } elseif (is_numeric($v) && $v > 0) {
                        $rates[$c] = $v * (1 + $margin / 100);
                    } else {
                        $rates[$c] = $hasSaved ? ($saved['rates'][$c] ?? $fallback) : $fallback;
                    }
                }
            }
        }

        $store = function ($data) use ($cache) {
            $tmp = $cache . '.' . getmypid();
            if (@file_put_contents($tmp, json_encode($data)) !== false) {
                @rename($tmp, $cache);
            }
        };

        if ($rates) {
            $updated = gmdate('c');
            $store(['rates' => $rates, 'updated' => $updated, 'checked' => time()]);
            return $answer($rates, 'live', $updated);
        }
        /* Source down: keep the last good copy (or the sample) and wait before trying again. */
        $keep = $hasSaved ? $saved['rates'] : $sample;
        $when = $hasSaved ? ($saved['updated'] ?? null) : null;
        $store(['rates' => $keep, 'updated' => $when, 'checked' => time()]);
        return $answer($keep, $when ? 'live' : 'sample', $when);
    }
}

if (!defined('NX_RATES_LIB')) {
    /* opened directly: read the fee set in the admin */
    $nxFee = 50;
    try {
        ob_start();
        require __DIR__ . '/../admin/config.php';
        ob_end_clean();
        $nxRes = mysqli_query($conn, "SELECT value FROM portal_settings WHERE setting_key = 'fee_usd'");
        $nxRow = $nxRes ? mysqli_fetch_assoc($nxRes) : null;
        if ($nxRow && (float)$nxRow['value'] > 0) $nxFee = (float)$nxRow['value'];
    } catch (Throwable $e) {
        $nxFee = 50;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(nx_rates_data($nxFee));
}
