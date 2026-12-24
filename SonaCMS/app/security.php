<?php
// /SonaCMS/app/security.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Login security (3.7):
//   - sonaStartSession()   hardened session cookie + idle timeout
//   - login rate limiting  per email and per IP, with doubling lockouts
//   - email login codes    optional second step ('two_factor' => 'email')
//   - trusted devices      optional "trust this device" cookie
//
// All state lives in assets/content/security/ (denied to the web by
// assets/content/.htaccess, and left out of backups). Emails and IPs are only
// ever stored as SHA-256 hashes, and codes/tokens only as hashes. Every write
// goes through sonaSecUpdate(), which holds an exclusive lock for the whole
// read-modify-write so two requests can't overwrite each other.
//
// Recovery if someone is locked out:
//   - rate limit: Users screen > "Clear login lockouts", or delete
//     assets/content/security/attempts.json on the server
//   - email codes not arriving: set 'two_factor' => false in config.php
//
// SELF-GUARDING: every function is wrapped, so including this file twice is
// harmless.

require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/users.php';

// ─── Tunables ────────────────────────────────────────────────────────────────
if (!defined('SONA_SEC_WINDOW'))        define('SONA_SEC_WINDOW', 900);       // 15 min counting window
if (!defined('SONA_SEC_EMAIL_LIMIT'))   define('SONA_SEC_EMAIL_LIMIT', 5);    // fails per email per window
if (!defined('SONA_SEC_IP_LIMIT'))      define('SONA_SEC_IP_LIMIT', 20);      // fails per IP per window
if (!defined('SONA_SEC_LOCK_BASE'))     define('SONA_SEC_LOCK_BASE', 900);    // first lockout: 15 min
if (!defined('SONA_SEC_LOCK_MAX'))      define('SONA_SEC_LOCK_MAX', 86400);   // cap: 24 h
if (!defined('SONA_CODE_TTL'))          define('SONA_CODE_TTL', 600);         // code valid 10 min
if (!defined('SONA_CODE_TRIES'))        define('SONA_CODE_TRIES', 5);         // wrong codes before cancel
if (!defined('SONA_CODE_RESEND_GAP'))   define('SONA_CODE_RESEND_GAP', 60);   // seconds between sends
if (!defined('SONA_CODE_SENDS_HOUR'))   define('SONA_CODE_SENDS_HOUR', 5);    // sends per hour per user
if (!defined('SONA_PENDING_TTL'))       define('SONA_PENDING_TTL', 900);      // code step must finish in 15 min
if (!defined('SONA_TRUST_COOKIE'))      define('SONA_TRUST_COOKIE', 'sona_trusted');

// ─── Storage ─────────────────────────────────────────────────────────────────

if (!function_exists('sonaSecDir')) {
    function sonaSecDir(): string
    {
        $dir = CONTENT_DIR . '/security';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }
}

if (!function_exists('sonaSecUpdate')) {
    /**
     * Locked read-modify-write of one JSON file in the security folder.
     * $fn receives the current data (array) by reference and may change it;
     * its return value is passed back. If the file can't be opened the
     * callback still runs on an empty array (so logins never hard-fail on a
     * permissions problem) but nothing is saved.
     */
    function sonaSecUpdate(string $name, callable $fn)
    {
        $path = sonaSecDir() . '/' . $name;
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            $data = [];
            return $fn($data);
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $data = json_decode((string) $raw, true);
            if (!is_array($data)) {
                $data = [];
            }
            $before = $data;
            $result = $fn($data);
            if ($data !== $before) {
                ftruncate($fh, 0);
                rewind($fh);
                fwrite($fh, json_encode($data, JSON_UNESCAPED_SLASHES));
                fflush($fh);
            }
            return $result;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}

if (!function_exists('sonaSecKey')) {
    /** Stable, non-reversible key for an email or IP. */
    function sonaSecKey(string $kind, string $value): string
    {
        return $kind . ':' . hash('sha256', strtolower(trim($value)));
    }
}

// ─── Request facts ───────────────────────────────────────────────────────────

if (!function_exists('sonaClientIp')) {
    /** REMOTE_ADDR, or the first X-Forwarded-For hop only if 'trusted_proxy' is set. */
    function sonaClientIp(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!empty(sonaConfig()['trusted_proxy']) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $first = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                $ip = $first;
            }
        }
        return $ip !== '' ? $ip : 'unknown';
    }
}

if (!function_exists('sonaIsHttps')) {
    function sonaIsHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        return !empty(sonaConfig()['trusted_proxy'])
            && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}

// ─── Sessions ────────────────────────────────────────────────────────────────

if (!function_exists('sonaStartSession')) {
    /** Start the session with a hardened cookie. Safe to call more than once. */
    function sonaStartSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => sonaIsHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

if (!function_exists('sonaIdleSeconds')) {
    /** Idle timeout from config 'session_idle_hours' (default 2). */
    function sonaIdleSeconds(): int
    {
        $h = sonaConfig()['session_idle_hours'] ?? 2;
        $h = is_numeric($h) ? (float) $h : 2.0;
        return max(300, (int) round($h * 3600)); // never less than 5 minutes
    }
}

if (!function_exists('sonaSessionIdleExpired')) {
    /**
     * For a logged-in session: true if it has been idle too long (and clears
     * it). Otherwise records this request as activity and returns false.
     */
    function sonaSessionIdleExpired(): bool
    {
        $now  = time();
        $last = (int) ($_SESSION['last_activity'] ?? $now);
        if ($now - $last > sonaIdleSeconds()) {
            $_SESSION = [];
            session_regenerate_id(true);
            return true;
        }
        $_SESSION['last_activity'] = $now;
        return false;
    }
}

if (!function_exists('sonaLoginCsrf')) {
    /** CSRF token for the login screens (separate from the admin token). */
    function sonaLoginCsrf(): string
    {
        if (empty($_SESSION['login_csrf'])) {
            $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['login_csrf'];
    }
}

if (!function_exists('sonaLoginCsrfValid')) {
    function sonaLoginCsrfValid(): bool
    {
        $sent = (string) ($_POST['login_csrf'] ?? '');
        return $sent !== '' && !empty($_SESSION['login_csrf'])
            && hash_equals((string) $_SESSION['login_csrf'], $sent);
    }
}

// ─── Rate limiting ───────────────────────────────────────────────────────────

if (!function_exists('sonaThrottlePrune')) {
    function sonaThrottlePrune(array &$data, int $now): void
    {
        foreach ($data as $k => $row) {
            $fails    = array_values(array_filter((array) ($row['fails'] ?? []), fn($t) => $t > $now - SONA_SEC_WINDOW));
            $lockouts = array_values(array_filter((array) ($row['lockouts'] ?? []), fn($t) => $t > $now - 86400));
            $until    = (int) ($row['locked_until'] ?? 0);
            if (!$fails && !$lockouts && $until <= $now) {
                unset($data[$k]);
                continue;
            }
            $data[$k] = ['fails' => $fails, 'lockouts' => $lockouts, 'locked_until' => $until];
        }
    }
}

if (!function_exists('sonaThrottleWait')) {
    /** Seconds this email or IP must still wait (0 = not locked). */
    function sonaThrottleWait(string $email, string $ip): int
    {
        $keys = [sonaSecKey('e', $email), sonaSecKey('i', $ip)];
        return (int) sonaSecUpdate('attempts.json', function (array &$data) use ($keys) {
            $now = time();
            sonaThrottlePrune($data, $now);
            $wait = 0;
            foreach ($keys as $k) {
                $wait = max($wait, (int) ($data[$k]['locked_until'] ?? 0) - $now);
            }
            return max(0, $wait);
        });
    }
}

if (!function_exists('sonaThrottleFail')) {
    /**
     * Record one failed attempt. Returns the lockout length in seconds if this
     * failure triggered a new lockout (for the email or the IP), else 0.
     */
    function sonaThrottleFail(string $email, string $ip): int
    {
        $targets = [];
        if ($email !== '') {
            $targets[sonaSecKey('e', $email)] = SONA_SEC_EMAIL_LIMIT;
        }
        $targets[sonaSecKey('i', $ip)] = SONA_SEC_IP_LIMIT;

        return (int) sonaSecUpdate('attempts.json', function (array &$data) use ($targets) {
            $now = time();
            sonaThrottlePrune($data, $now);
            $locked = 0;
            foreach ($targets as $k => $limit) {
                $row = $data[$k] ?? ['fails' => [], 'lockouts' => [], 'locked_until' => 0];
                $row['fails'][] = $now;
                if (count($row['fails']) >= $limit) {
                    // Each lockout in the last 24 h doubles the next one.
                    $len = min(SONA_SEC_LOCK_MAX, SONA_SEC_LOCK_BASE * (2 ** count($row['lockouts'])));
                    $row['locked_until'] = $now + $len;
                    $row['lockouts'][]   = $now;
                    $row['fails']        = [];
                    $locked = max($locked, $len);
                }
                $data[$k] = $row;
            }
            return $locked;
        });
    }
}

if (!function_exists('sonaThrottleSuccess')) {
    /** A full, successful login clears that email's failures (not the IP's). */
    function sonaThrottleSuccess(string $email): void
    {
        $k = sonaSecKey('e', $email);
        sonaSecUpdate('attempts.json', function (array &$data) use ($k) {
            unset($data[$k]);
            return null;
        });
    }
}

if (!function_exists('sonaThrottleClearAll')) {
    /** Manager's "Clear login lockouts". Returns how many were locked. */
    function sonaThrottleClearAll(): int
    {
        return (int) sonaSecUpdate('attempts.json', function (array &$data) {
            $now = time();
            $n = 0;
            foreach ($data as $row) {
                if ((int) ($row['locked_until'] ?? 0) > $now) {
                    $n++;
                }
            }
            $data = [];
            return $n;
        });
    }
}

if (!function_exists('sonaWaitText')) {
    /** "3 minutes" / "1 hour" style text for a wait in seconds. */
    function sonaWaitText(int $seconds): string
    {
        if ($seconds >= 3600) {
            $h = (int) ceil($seconds / 3600);
            return $h . ' hour' . ($h === 1 ? '' : 's');
        }
        $m = max(1, (int) ceil($seconds / 60));
        return $m . ' minute' . ($m === 1 ? '' : 's');
    }
}

// ─── Email login codes ───────────────────────────────────────────────────────

if (!function_exists('sonaTwoFactorOn')) {
    function sonaTwoFactorOn(): bool
    {
        return (sonaConfig()['two_factor'] ?? false) === 'email';
    }
}

if (!function_exists('sonaTrustDays')) {
    /** Days a trusted device lasts ('two_factor_remember_days', default 30; 0 = off). */
    function sonaTrustDays(): int
    {
        $d = sonaConfig()['two_factor_remember_days'] ?? 30;
        return is_numeric($d) ? max(0, min(365, (int) $d)) : 30;
    }
}

if (!function_exists('sonaCodeIssue')) {
    /**
     * Create a fresh 6-digit code for $key (an email, or 'test:'.email).
     * Returns ['code' => '123456'] or ['wait' => seconds] if sending too often.
     * The new code replaces any earlier one.
     */
    function sonaCodeIssue(string $key): array
    {
        $k = sonaSecKey('c', $key);
        return sonaSecUpdate('codes.json', function (array &$data) use ($k) {
            $now = time();
            foreach ($data as $kk => $row) {        // prune stale rows
                $recent = array_filter((array) ($row['sent'] ?? []), fn($t) => $t > $now - 3600);
                if (!$recent && (int) ($row['expires'] ?? 0) < $now) {
                    unset($data[$kk]);
                }
            }
            $row  = $data[$k] ?? [];
            $sent = array_values(array_filter((array) ($row['sent'] ?? []), fn($t) => $t > $now - 3600));
            $last = $sent ? max($sent) : 0;
            if ($last && $now - $last < SONA_CODE_RESEND_GAP) {
                return ['wait' => SONA_CODE_RESEND_GAP - ($now - $last)];
            }
            if (count($sent) >= SONA_CODE_SENDS_HOUR) {
                return ['wait' => (min($sent) + 3600) - $now];
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $sent[] = $now;
            $data[$k] = [
                'hash'    => password_hash($code, PASSWORD_DEFAULT),
                'expires' => $now + SONA_CODE_TTL,
                'tries'   => 0,
                'sent'    => $sent,
            ];
            return ['code' => $code];
        });
    }
}

if (!function_exists('sonaCodeCheck')) {
    /**
     * Check a code. Returns:
     *   'ok'       right code (now used up)
     *   'wrong'    wrong code, tries remain ($left set)
     *   'locked'   too many wrong codes (code cancelled)
     *   'expired'  no live code
     */
    function sonaCodeCheck(string $key, string $code, ?int &$left = null): string
    {
        $k = sonaSecKey('c', $key);
        $code = preg_replace('/\D/', '', $code);
        return sonaSecUpdate('codes.json', function (array &$data) use ($k, $code, &$left) {
            $now = time();
            $row = $data[$k] ?? null;
            if (!$row || empty($row['hash']) || (int) $row['expires'] < $now) {
                if ($row) {
                    unset($data[$k]['hash'], $data[$k]['expires'], $data[$k]['tries']);
                }
                return 'expired';
            }
            if (strlen($code) === 6 && password_verify($code, $row['hash'])) {
                // Used once: drop the code but keep the send history (resend limits).
                $data[$k] = ['sent' => $row['sent'] ?? []];
                return 'ok';
            }
            $tries = (int) ($row['tries'] ?? 0) + 1;
            if ($tries >= SONA_CODE_TRIES) {
                $data[$k] = ['sent' => $row['sent'] ?? []];
                $left = 0;
                return 'locked';
            }
            $data[$k]['tries'] = $tries;
            $left = SONA_CODE_TRIES - $tries;
            return 'wrong';
        });
    }
}

if (!function_exists('sonaSendLoginCode')) {
    /** Email a login code. Returns [ok, error]. */
    function sonaSendLoginCode(string $email, string $code, bool $test = false): array
    {
        require_once __DIR__ . '/mail.php';
        $cfg  = sonaConfig();
        $site = (string) (parse_url((string) ($cfg['site_url'] ?? ''), PHP_URL_HOST)
            ?: ($_SERVER['HTTP_HOST'] ?? 'your website'));
        $pretty = substr($code, 0, 3) . ' ' . substr($code, 3);
        $subject = ($test ? 'Test code: ' : 'Login code: ') . $pretty;
        $body = ($test
                ? "This is a test of the SonaCMS login code email for {$site}.\n\nYour test code is: {$pretty}\n\nEnter it on the Users screen to confirm email works."
                : "Your SonaCMS login code for {$site} is: {$pretty}\n\nIt expires in 10 minutes.\n\nIf you didn't just try to log in, someone may know your password. Please change it.")
            . "\n";
        return sonaSendMail($email, $subject, $body);
    }
}

if (!function_exists('sonaMaskEmail')) {
    /** p•••@tecky.au */
    function sonaMaskEmail(string $email): string
    {
        $at = strpos($email, '@');
        if ($at === false || $at < 1) {
            return '•••';
        }
        return mb_substr($email, 0, 1) . '•••' . substr($email, $at);
    }
}

if (!function_exists('sonaTwoFactorTested')) {
    function sonaTwoFactorTested(): bool
    {
        return (bool) sonaSecUpdate('state.json', fn(array &$d) => !empty($d['email_code_tested']));
    }
}

if (!function_exists('sonaMarkTwoFactorTested')) {
    function sonaMarkTwoFactorTested(): void
    {
        sonaSecUpdate('state.json', function (array &$d) {
            $d['email_code_tested'] = date('c');
            return null;
        });
    }
}

// ─── Trusted devices ─────────────────────────────────────────────────────────

if (!function_exists('sonaTrustDevice')) {
    /** Remember this browser for $email for sonaTrustDays() days. */
    function sonaTrustDevice(string $email): void
    {
        $days = sonaTrustDays();
        if ($days < 1) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $exp   = time() + $days * 86400;
        $k     = sonaSecKey('e', $email);
        sonaSecUpdate('trusted.json', function (array &$data) use ($k, $token, $exp) {
            $now  = time();
            $list = array_values(array_filter((array) ($data[$k] ?? []), fn($t) => (int) ($t['exp'] ?? 0) > $now));
            $list[] = ['h' => hash('sha256', $token), 'exp' => $exp];
            $data[$k] = array_slice($list, -10); // at most 10 devices per user
            return null;
        });
        setcookie(SONA_TRUST_COOKIE, $token, [
            'expires'  => $exp,
            'path'     => '/',
            'secure'   => sonaIsHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

if (!function_exists('sonaIsTrustedDevice')) {
    function sonaIsTrustedDevice(string $email): bool
    {
        $token = (string) ($_COOKIE[SONA_TRUST_COOKIE] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $token) || sonaTrustDays() < 1) {
            return false;
        }
        $h = hash('sha256', $token);
        $k = sonaSecKey('e', $email);
        return (bool) sonaSecUpdate('trusted.json', function (array &$data) use ($k, $h) {
            $now = time();
            foreach ((array) ($data[$k] ?? []) as $t) {
                if ((int) ($t['exp'] ?? 0) > $now && hash_equals((string) ($t['h'] ?? ''), $h)) {
                    return true;
                }
            }
            return false;
        });
    }
}

if (!function_exists('sonaForgetDevices')) {
    /** Forget trusted devices for one email, or for everyone when null. */
    function sonaForgetDevices(?string $email = null): void
    {
        $k = $email === null ? null : sonaSecKey('e', $email);
        sonaSecUpdate('trusted.json', function (array &$data) use ($k) {
            if ($k === null) {
                $data = [];
            } else {
                unset($data[$k]);
            }
            return null;
        });
    }
}
