<?php
// This file is part of Moodle - http://moodle.org/
//
// db/events.php — Event observer registration for local_cdn_scorm_cookie.
//
// Registers 3 event handlers:
//   1. user_loggedin  → Set signed cookies (on every login, including SSO)
//   2. user_loggedout → Clear cookies (mandatory per v3 spec §10)
//   3. user_updated   → Refresh cookie expiry (sliding window — Option A, §8)

defined('MOODLE_INTERNAL') || die();

$observers = [

    // ------------------------------------------------------------------
    // EVENT 1: Login — generate 3 signed cookies
    //   Fires on every successful authentication, including:
    //     - Standard username/password login
    //     - SSO / SAML / OAuth logins (v3 spec §13)
    //   Priority 200 ensures it runs after core auth completes.
    // ------------------------------------------------------------------
    [
        'eventname' => '\core\event\user_loggedin',
        'callback'  => '\local_cdn_scorm_cookie\observer::user_loggedin',
        'priority'  => 200,
    ],

    // ------------------------------------------------------------------
    // EVENT 2: Logout — clear all 3 signed cookies (MANDATORY — v3 §10)
    //   Prevents continued SCORM access after the user logs out.
    //   Cookies are expired (set to past timestamp) so browsers delete them.
    // ------------------------------------------------------------------
    [
        'eventname' => '\core\event\user_loggedout',
        'callback'  => '\local_cdn_scorm_cookie\observer::user_loggedout',
        'priority'  => 200,
    ],

    // ------------------------------------------------------------------
    // EVENT 3: Session/page activity — refresh cookie expiry (Option A, §8)
    //   Keeps cookies alive as long as the user is active in Moodle.
    //   Prevents mid-session expiry for users who remain on SCORM content
    //   without navigating to other Moodle pages.
    // ------------------------------------------------------------------
    [
        'eventname' => '\core\event\user_updated',
        'callback'  => '\local_cdn_scorm_cookie\observer::refresh_cookies',
        'priority'  => 200,
    ],

];
