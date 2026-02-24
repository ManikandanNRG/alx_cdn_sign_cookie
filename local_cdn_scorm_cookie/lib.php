<?php
// This file is part of Moodle - http://moodle.org/
//
// lib.php — Library callbacks for local_cdn_scorm_cookie.
//
// Implements sliding-window cookie refresh on every Moodle page load.
// This correctly replaces the user_updated event approach (Part8 §8 Option A).
//
// How it works:
//   Moodle calls local_cdn_scorm_cookie_extend_navigation() on every standard
//   page load AFTER user authentication. We throttle the RSA signing operation
//   to once every 30 minutes using the Moodle $SESSION object, so there is
//   no performance impact on every single page click.
//
//   Result: cookies are refreshed at most every 30 min while user is active,
//   effectively creating a sliding expiry window. If the user is inactive for
//   longer than the cookie expiry, the cookies expire and they must re-login.

defined('MOODLE_INTERNAL') || die();

/**
 * Refresh CloudFront signed cookies on Moodle page load (sliding window).
 *
 * Called by Moodle on every page that builds global navigation — which covers
 * all standard Moodle pages (course pages, dashboard, profile, admin, etc.).
 * This is the correct hook for per-page operations in a local plugin.
 *
 * Throttle: RSA signing is expensive. We skip refresh if we already refreshed
 * within the last CDN_SCORM_REFRESH_INTERVAL seconds (default 30 minutes).
 * This means the cookie expiry advances in 30-minute steps while the user
 * is actively using Moodle — effectively a sliding session window.
 *
 * @param global_navigation $nav Moodle global navigation object (unused, required by signature)
 */
function local_cdn_scorm_cookie_extend_navigation(global_navigation $nav): void {

    global $SESSION;

    // ------------------------------------------------------------------
    // 1. Only run for authenticated, non-guest users
    // ------------------------------------------------------------------
    if (!isloggedin() || isguestuser()) {
        return;
    }

    // ------------------------------------------------------------------
    // 2. Throttle: skip if already refreshed recently
    //    Default interval: 1800 seconds = 30 minutes
    //    This prevents RSA signing on every single page load.
    // ------------------------------------------------------------------
    $refresh_interval = 1800; // 30 minutes

    if (!empty($SESSION->cdn_scorm_last_refresh) &&
        (time() - (int)$SESSION->cdn_scorm_last_refresh) < $refresh_interval) {
        return; // Refreshed recently — skip.
    }

    // ------------------------------------------------------------------
    // 3. Read admin config
    // ------------------------------------------------------------------
    $key_path           = get_config('local_cdn_scorm_cookie', 'private_key_path');
    $key_pair_id        = get_config('local_cdn_scorm_cookie', 'key_pair_id');
    $cookie_expiry      = (int) get_config('local_cdn_scorm_cookie', 'cookie_expiry');
    $cookie_root_domain = get_config('local_cdn_scorm_cookie', 'cookie_root_domain');
    $scorm_path         = get_config('local_cdn_scorm_cookie', 'scorm_path');

    // Skip silently if plugin is not fully configured yet.
    if (empty($key_path) || empty($key_pair_id) || empty($cookie_root_domain)) {
        return;
    }

    // Apply defaults for optional settings.
    if ($cookie_expiry <= 0) {
        $cookie_expiry = 14400; // 4 hours
    }
    if (empty($scorm_path)) {
        $scorm_path = '/scorm/*';
    }

    // ------------------------------------------------------------------
    // 4. Refresh cookies with new expiry (sliding window)
    // ------------------------------------------------------------------
    $expiry_timestamp = time() + $cookie_expiry;

    $success = \local_cdn_scorm_cookie\cookie_generator::set_signed_cookies(
        $scorm_path,
        $expiry_timestamp,
        $key_path,
        $key_pair_id,
        $cookie_root_domain
    );

    // ------------------------------------------------------------------
    // 5. Record the refresh time in session (for throttling next call)
    // ------------------------------------------------------------------
    if ($success) {
        $SESSION->cdn_scorm_last_refresh = time();
    }
}
