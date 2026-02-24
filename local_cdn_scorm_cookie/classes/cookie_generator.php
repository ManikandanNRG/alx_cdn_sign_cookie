<?php
// This file is part of Moodle - http://moodle.org/
//
// classes/cookie_generator.php — Core CloudFront signed cookie logic.
//
// Responsibilities:
//   set_signed_cookies()   — Build policy JSON, RSA-SHA1 sign it, set 3 cookies
//   clear_signed_cookies() — Expire/delete all 3 CloudFront cookies on logout
//
// v3 Spec compliance:
//   § 7.1  Resource URL uses dynamic host: https://{HTTP_HOST}/scorm/*
//   § 8.2  Cookie domain from admin setting (cookie_root_domain) with leading dot
//   § 8.3  Secure=true, Path=/, SameSite=Lax, HttpOnly=false
//   § 10   clear_signed_cookies() called on logout
//   § 5.1  Private key stored outside web root, chmod 600

namespace local_cdn_scorm_cookie;

defined('MOODLE_INTERNAL') || die();

class cookie_generator {

    // -----------------------------------------------------------------------
    // PUBLIC: set_signed_cookies()
    // -----------------------------------------------------------------------
    /**
     * Generate and set the 3 CloudFront signed cookies in the browser.
     *
     * Cookie domains use a leading dot (e.g. '.lms1.com') so the same
     * cookies are valid for both the root domain AND all wildcard subdomains
     * (e.g. apple.lms1.com, orange.lms1.com) — v3 spec § 8.2.
     *
     * The policy resource URL is built from the CURRENT HTTP host so the same
     * plugin code works correctly on any subdomain or root domain without
     * hardcoding — v3 spec § 7.1.
     *
     * @param  string $scorm_path       Path pattern, e.g. /scorm/*
     * @param  int    $expiry           Unix timestamp when cookies expire
     * @param  string $key_path         Absolute path to the RSA private key .pem
     * @param  string $key_pair_id      CloudFront Key Pair ID (APKA...)
     * @param  string $cookie_domain    Root domain from admin setting, e.g. lms1.com
     * @return bool   true on success, false on any failure
     */
    public static function set_signed_cookies(
        string $scorm_path,
        int    $expiry,
        string $key_path,
        string $key_pair_id,
        string $cookie_domain
    ): bool {

        // ------------------------------------------------------------------
        // 1. Validate private key file exists and is readable
        // ------------------------------------------------------------------
        if (!file_exists($key_path) || !is_readable($key_path)) {
            error_log('CDN SCORM Cookie: Private key not found or not readable at: ' . $key_path);
            return false;
        }

        // ------------------------------------------------------------------
        // 2. Load RSA private key
        // ------------------------------------------------------------------
        $private_key_pem = file_get_contents($key_path);
        if ($private_key_pem === false) {
            error_log('CDN SCORM Cookie: Failed to read private key file at: ' . $key_path);
            return false;
        }

        $private_key = openssl_pkey_get_private($private_key_pem);
        if (!$private_key) {
            error_log('CDN SCORM Cookie: Failed to parse RSA private key. '
                . 'Verify key format with: openssl rsa -in key.pem -check');
            return false;
        }

        // ------------------------------------------------------------------
        // 3. Build resource URL dynamically from the current HTTP host
        //    v3 spec § 7.1: "Resource must be constructed as https://{HTTP_HOST}/scorm/*"
        //    Hardcoded domains are prohibited.
        // ------------------------------------------------------------------
        $current_host = $_SERVER['HTTP_HOST'] ?? '';
        if (empty($current_host)) {
            error_log('CDN SCORM Cookie: HTTP_HOST is empty — cannot build resource URL.');
            return false;
        }

        $resource = 'https://' . $current_host . '/' . ltrim($scorm_path, '/');

        // ------------------------------------------------------------------
        // 4. Build CloudFront Policy JSON
        //    CloudFront requires JSON_UNESCAPED_SLASHES — forward slashes
        //    in the resource URL must NOT be escaped.
        // ------------------------------------------------------------------
        $policy_array = [
            'Statement' => [[
                'Resource'  => $resource,
                'Condition' => [
                    'DateLessThan' => [
                        'AWS:EpochTime' => $expiry,
                    ],
                ],
            ]],
        ];

        $policy_json = json_encode($policy_array, JSON_UNESCAPED_SLASHES);
        if ($policy_json === false) {
            error_log('CDN SCORM Cookie: Failed to encode policy JSON.');
            return false;
        }

        // ------------------------------------------------------------------
        // 5. Sign the policy using RSA-SHA1
        //    CloudFront REQUIRES SHA1 — do NOT change to SHA256.
        // ------------------------------------------------------------------
        $signature = '';
        $sign_result = openssl_sign($policy_json, $signature, $private_key, OPENSSL_ALGO_SHA1);

        if (!$sign_result) {
            error_log('CDN SCORM Cookie: openssl_sign() failed. '
                . 'OpenSSL error: ' . openssl_error_string());
            return false;
        }

        // Free key resource — use unset() for PHP 7.x / 8.x compatibility.
        // openssl_free_key() was removed in PHP 8.1; unset() works on all versions.
        unset($private_key);

        // ------------------------------------------------------------------
        // 6. Encode to CloudFront-safe Base64
        //    CloudFront requires: + → -,  = → _,  / → ~
        // ------------------------------------------------------------------
        $encoded_policy    = self::cf_base64_encode($policy_json);
        $encoded_signature = self::cf_base64_encode($signature);

        // ------------------------------------------------------------------
        // 7. Determine cookie domain
        //    v3 spec § 8.2: prefix cookie_root_domain with a leading dot.
        //    '.lms1.com' matches BOTH lms1.com AND apple.lms1.com.
        // ------------------------------------------------------------------
        $cookie_domain_val = '.' . ltrim($cookie_domain, '.');

        // ------------------------------------------------------------------
        // 8. Cookie attributes per v3 spec § 8.3
        //    Secure   = true   — HTTPS only
        //    HttpOnly = false  — CloudFront JS player must be able to read cookies
        //    SameSite = Lax    — allows cross-page navigation within same origin
        //    Path     = /      — valid for the entire domain
        // ------------------------------------------------------------------
        $cookie_options = [
            'expires'  => $expiry,
            'path'     => '/',
            'domain'   => $cookie_domain_val,
            'secure'   => true,
            'httponly' => false,
            'samesite' => 'Lax',
        ];

        // ------------------------------------------------------------------
        // 9. Guard: ensure HTTP headers have not been sent yet (BUG 3 fix)
        //    setcookie() silently fails when headers are already sent.
        //    This gives the admin an exact file+line diagnostic in the error log.
        // ------------------------------------------------------------------
        if (headers_sent($hs_file, $hs_line)) {
            error_log(sprintf(
                'CDN SCORM Cookie: ❌ Cannot set cookies — headers already sent in %s on line %d. '
                    . 'Check for whitespace/BOM before <?php in any plugin file.',
                $hs_file,
                $hs_line
            ));
            return false;
        }

        // ------------------------------------------------------------------
        // 10. Set the 3 CloudFront signed cookies
        // ------------------------------------------------------------------
        $results = [
            setcookie('CloudFront-Key-Pair-Id', $key_pair_id,      $cookie_options),
            setcookie('CloudFront-Policy',      $encoded_policy,    $cookie_options),
            setcookie('CloudFront-Signature',   $encoded_signature, $cookie_options),
        ];

        if (in_array(false, $results, true)) {
            error_log('CDN SCORM Cookie: One or more setcookie() calls failed. '
                . 'Check for headers-already-sent issues.');
            return false;
        }

        error_log(sprintf(
            'CDN SCORM Cookie: ✅ Signed cookies set — host=%s, domain=%s, resource=%s, expires=%s',
            $current_host,
            $cookie_domain_val,
            $resource,
            date('Y-m-d H:i:s', $expiry)
        ));

        return true;
    }

    // -----------------------------------------------------------------------
    // PUBLIC: clear_signed_cookies()
    // -----------------------------------------------------------------------
    /**
     * Clear (expire) all 3 CloudFront signed cookies on logout.
     *
     * Per v3 spec § 10: MANDATORY. After logout the user must NOT retain valid
     * signed cookies that could allow continued SCORM access.
     *
     * @param  string $cookie_domain Root domain from admin setting, e.g. lms1.com
     * @return void
     */
    public static function clear_signed_cookies(string $cookie_domain): void {

        $cookie_domain_val = '.' . ltrim($cookie_domain, '.');

        $cookie_options = [
            'expires'  => 1,     // 1 second past epoch — browser deletes immediately
            'path'     => '/',
            'domain'   => $cookie_domain_val,
            'secure'   => true,
            'httponly' => false,
            'samesite' => 'Lax',
        ];

        setcookie('CloudFront-Key-Pair-Id', '', $cookie_options);
        setcookie('CloudFront-Policy',      '', $cookie_options);
        setcookie('CloudFront-Signature',   '', $cookie_options);

        // Belt-and-suspenders: also clear for the current HTTP_HOST in case
        // cookies were ever set without the leading dot.
        $current_host = $_SERVER['HTTP_HOST'] ?? '';
        if (!empty($current_host) && $current_host !== $cookie_domain_val) {
            $opts_host           = $cookie_options;
            $opts_host['domain'] = $current_host;
            setcookie('CloudFront-Key-Pair-Id', '', $opts_host);
            setcookie('CloudFront-Policy',      '', $opts_host);
            setcookie('CloudFront-Signature',   '', $opts_host);
        }

        error_log(sprintf(
            'CDN SCORM Cookie: 🚪 Signed cookies cleared on logout — domain=%s',
            $cookie_domain_val
        ));
    }

    // -----------------------------------------------------------------------
    // PRIVATE: cf_base64_encode()
    // -----------------------------------------------------------------------
    /**
     * CloudFront URL-safe Base64 encoding.
     *   + → -   = → _   / → ~
     *
     * @param  string $data Raw binary or text data
     * @return string CloudFront-safe Base64 string
     */
    private static function cf_base64_encode(string $data): string {
        return str_replace(
            ['+', '=', '/'],
            ['-', '_', '~'],
            base64_encode($data)
        );
    }
}
