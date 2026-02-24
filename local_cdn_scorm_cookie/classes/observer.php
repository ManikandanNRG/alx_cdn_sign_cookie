<?php
// This file is part of Moodle - http://moodle.org/
//
// classes/observer.php — Event handler class for local_cdn_scorm_cookie.
//
// Handles 3 Moodle events:
//   user_loggedin   → Calls cookie_generator::set_signed_cookies()
//   user_loggedout  → Calls cookie_generator::clear_signed_cookies()
//   refresh_cookies → Renews cookie expiry on user activity (sliding window)

namespace local_cdn_scorm_cookie;

defined('MOODLE_INTERNAL') || die();

class observer {

    // -----------------------------------------------------------------------
    // EVENT HANDLER 1: user_loggedin
    // -----------------------------------------------------------------------
    /**
     * Triggered automatically on every successful Moodle login.
     *
     * Fires for ALL authentication methods: standard login, SAML2/SSO,
     * OAuth2, LDAP, and any other Moodle auth plugin. (v3 spec § 13)
     *
     * @param \core\event\user_loggedin $event
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {

        $config = self::get_config();
        if ($config === null) {
            return;
        }

        $expiry_timestamp = time() + $config['cookie_expiry'];

        $success = cookie_generator::set_signed_cookies(
            $config['scorm_path'],
            $expiry_timestamp,
            $config['key_path'],
            $config['key_pair_id'],
            $config['cookie_root_domain']
        );

        if ($success) {
            error_log('CDN SCORM Cookie: ✅ Cookies set for user ID ' . $event->userid);
        } else {
            error_log('CDN SCORM Cookie: ❌ FAILED to set cookies for user ID ' . $event->userid
                . '. Check PHP error log for details.');
        }
    }

    // -----------------------------------------------------------------------
    // EVENT HANDLER 2: user_loggedout  (MANDATORY — v3 spec § 10)
    // -----------------------------------------------------------------------
    /**
     * Triggered automatically on every Moodle logout.
     *
     * Clears all 3 CloudFront signed cookies so the user cannot access
     * SCORM content after logging out. Mandatory per v3 spec § 10.
     *
     * @param \core\event\user_loggedout $event
     */
    public static function user_loggedout(\core\event\user_loggedout $event): void {

        $cookie_root_domain = get_config('local_cdn_scorm_cookie', 'cookie_root_domain');

        if (empty($cookie_root_domain)) {
            // Fallback to HTTP_HOST if unconfigured.
            $cookie_root_domain = $_SERVER['HTTP_HOST'] ?? '';
            error_log('CDN SCORM Cookie: cookie_root_domain not configured — using HTTP_HOST as fallback: '
                . $cookie_root_domain);
        }

        if (empty($cookie_root_domain)) {
            error_log('CDN SCORM Cookie: ⚠ Cannot clear cookies on logout — no domain available.');
            return;
        }

        cookie_generator::clear_signed_cookies($cookie_root_domain);

        error_log('CDN SCORM Cookie: 🚪 Logout — cookies cleared for user ID ' . $event->userid);
    }

    // -----------------------------------------------------------------------
    // EVENT HANDLER 3: refresh_cookies
    // -----------------------------------------------------------------------
    /**
     * Refresh CloudFront signed cookie expiry on Moodle user activity.
     *
     * Implements "Option A — Refresh on every Moodle page load" (Part8 § 8).
     * Creates a sliding session window — cookies stay alive as long as the
     * user is active, preventing mid-SCORM-session 403 errors.
     *
     * @param \core\event\user_updated $event
     */
    public static function refresh_cookies(\core\event\user_updated $event): void {

        global $USER;

        // Only refresh for the currently logged-in user.
        if (empty($USER->id) || $USER->id != $event->userid) {
            return;
        }

        // Skip guests and unauthenticated users.
        if (!isloggedin() || isguestuser()) {
            return;
        }

        $config = self::get_config();
        if ($config === null) {
            return;
        }

        $expiry_timestamp = time() + $config['cookie_expiry'];

        // Silent refresh — no per-request log spam.
        cookie_generator::set_signed_cookies(
            $config['scorm_path'],
            $expiry_timestamp,
            $config['key_path'],
            $config['key_pair_id'],
            $config['cookie_root_domain']
        );
    }

    // -----------------------------------------------------------------------
    // PRIVATE HELPER: get_config()
    // -----------------------------------------------------------------------
    /**
     * Read and validate all plugin admin settings.
     *
     * Returns null if any required setting is missing, with a descriptive
     * log message telling the admin exactly what to configure.
     *
     * @return array|null Validated settings array, or null on failure.
     */
    private static function get_config(): ?array {

        $key_path           = get_config('local_cdn_scorm_cookie', 'private_key_path');
        $key_pair_id        = get_config('local_cdn_scorm_cookie', 'key_pair_id');
        $cookie_expiry      = (int) get_config('local_cdn_scorm_cookie', 'cookie_expiry');
        $cookie_root_domain = get_config('local_cdn_scorm_cookie', 'cookie_root_domain');
        $scorm_path         = get_config('local_cdn_scorm_cookie', 'scorm_path');

        $errors = [];

        if (empty($key_path)) {
            $errors[] = 'private_key_path is not set';
        }
        if (empty($key_pair_id)) {
            $errors[] = 'key_pair_id is not set';
        }
        if (empty($cookie_root_domain)) {
            $errors[] = 'cookie_root_domain is not set';
        }

        if (!empty($errors)) {
            error_log('CDN SCORM Cookie: ⚠ Plugin not fully configured — skipping. Issues: '
                . implode('; ', $errors)
                . '. Go to: Site Admin → Plugins → Local Plugins → CDN SCORM Cookie');
            return null;
        }

        if ($cookie_expiry <= 0) {
            $cookie_expiry = 14400;
        }
        if (empty($scorm_path)) {
            $scorm_path = '/scorm/*';
        }

        return [
            'key_path'           => $key_path,
            'key_pair_id'        => $key_pair_id,
            'cookie_expiry'      => $cookie_expiry,
            'cookie_root_domain' => $cookie_root_domain,
            'scorm_path'         => $scorm_path,
        ];
    }
}
