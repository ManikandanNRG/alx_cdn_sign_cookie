<?php
// This file is part of Moodle - http://moodle.org/
//
// Admin settings page for local_cdn_scorm_cookie.
// Accessible via: Site Administration → Plugins → Local Plugins → CDN SCORM Cookie

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {

    $settings = new admin_settingpage(
        'local_cdn_scorm_cookie',
        get_string('pluginname', 'local_cdn_scorm_cookie')
    );

    $ADMIN->add('localplugins', $settings);

    // -----------------------------------------------------------------------
    // Section heading
    // -----------------------------------------------------------------------
    $settings->add(new admin_setting_heading(
        'local_cdn_scorm_cookie/settings_heading',
        get_string('settings_heading', 'local_cdn_scorm_cookie'),
        get_string('settings_heading_desc', 'local_cdn_scorm_cookie')
    ));

    // -----------------------------------------------------------------------
    // 1. Private Key File Path
    //    Full filesystem path to the RSA .pem private key on the server.
    //    Must be outside web root, readable by www-data only.
    // -----------------------------------------------------------------------
    $settings->add(new admin_setting_configtext(
        'local_cdn_scorm_cookie/private_key_path',
        get_string('private_key_path', 'local_cdn_scorm_cookie'),
        get_string('private_key_path_desc', 'local_cdn_scorm_cookie'),
        '/etc/cloudfront-keys/cloudfront_private_key.pem',
        PARAM_RAW_TRIMMED
    ));

    // -----------------------------------------------------------------------
    // 2. CloudFront Key Pair ID
    //    The APKA... ID shown in AWS Console → CloudFront → Security → Public Keys.
    // -----------------------------------------------------------------------
    $settings->add(new admin_setting_configtext(
        'local_cdn_scorm_cookie/key_pair_id',
        get_string('key_pair_id', 'local_cdn_scorm_cookie'),
        get_string('key_pair_id_desc', 'local_cdn_scorm_cookie'),
        '',
        PARAM_ALPHANUMEXT
    ));

    // -----------------------------------------------------------------------
    // 3. Cookie Expiry (seconds)
    //    Default 14400 = 4 hours. Admin changes this without touching code.
    // -----------------------------------------------------------------------
    $settings->add(new admin_setting_configtext(
        'local_cdn_scorm_cookie/cookie_expiry',
        get_string('cookie_expiry', 'local_cdn_scorm_cookie'),
        get_string('cookie_expiry_desc', 'local_cdn_scorm_cookie'),
        '14400',
        PARAM_INT
    ));

    // -----------------------------------------------------------------------
    // 4. Cookie Root Domain  ← v3 spec: used for cookie domain (with leading dot)
    //    The resource URL is built dynamically from $_SERVER['HTTP_HOST'] (v3 §7.1).
    //    This setting controls ONLY the cookie domain scope.
    //    Enter WITHOUT leading dot — plugin adds the dot automatically.
    //    Example: lms1.com  →  cookie domain = .lms1.com
    // -----------------------------------------------------------------------
    $settings->add(new admin_setting_configtext(
        'local_cdn_scorm_cookie/cookie_root_domain',
        get_string('cookie_root_domain', 'local_cdn_scorm_cookie'),
        get_string('cookie_root_domain_desc', 'local_cdn_scorm_cookie'),
        '',
        PARAM_RAW_TRIMMED
    ));

    // -----------------------------------------------------------------------
    // 5. SCORM Path Pattern
    //    Must match the CloudFront behaviour path pattern exactly.
    // -----------------------------------------------------------------------
    $settings->add(new admin_setting_configtext(
        'local_cdn_scorm_cookie/scorm_path',
        get_string('scorm_path', 'local_cdn_scorm_cookie'),
        get_string('scorm_path_desc', 'local_cdn_scorm_cookie'),
        '/scorm/*',
        PARAM_RAW_TRIMMED
    ));
}
