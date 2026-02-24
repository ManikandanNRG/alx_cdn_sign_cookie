<?php
// This file is part of Moodle - http://moodle.org/
//
// db/events.php — Event observer registration for local_cdn_scorm_cookie.
//
// Registers 2 event handlers:
//   1. user_loggedin  → Set signed cookies (on every login, including SSO)
//   2. user_loggedout → Clear cookies (mandatory per v3 spec §10)
//
// NOTE: Cookie refresh on page load is handled in lib.php via
//       local_cdn_scorm_cookie_extend_navigation() — NOT via user_updated
//       which only fires on user record changes, not on every page load.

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

];

