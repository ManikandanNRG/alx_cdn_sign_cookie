<?php
// This file is part of Moodle - http://moodle.org/
//
// Plugin: local_cdn_scorm_cookie
// Purpose: Generate CloudFront signed cookies on Moodle login so that
//          authenticated users can access private S3-backed SCORM content
//          via CloudFront. Clears cookies on logout.
//
// Spec: Part8 v2 + CloudFront Signed Cookies IOMAD Spec v3

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_cdn_scorm_cookie';
$plugin->version   = 2026022401;       // Format: YYYYMMDDXX
$plugin->requires  = 2022041900;       // Moodle 4.0 minimum
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.0.0';
