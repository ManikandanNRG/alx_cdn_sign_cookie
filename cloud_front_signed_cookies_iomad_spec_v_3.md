# CloudFront Signed Cookies Protection for SCORM
## Complete Technical Specification (v3 – Multi‑LMS + Wildcard Subdomain + SSO Compatible)

---

# 1. PURPOSE

This specification defines the architecture, configuration, and Moodle plugin requirements to secure SCORM content stored in private S3 and delivered via CloudFront using Signed Cookies.

The system must:

- Allow access to `/scorm/*` ONLY for authenticated Moodle users
- Support root domain and wildcard subdomain tenants
- Support SSO authentication
- Support multiple LMS domains (e.g., lms1.com, lms2.com, etc.)
- Prevent direct URL access
- Prevent public S3 exposure
- Be upgrade-safe (no Moodle core modifications)

---

# 2. SUPPORTED ARCHITECTURE MODEL

## 2.1 Domain Model

The system must support:

- Root domain access:
  - https://lms1.com/scorm/course.xml

- Subdomain tenant access:
  - https://apple.lms1.com/scorm/course.xml
  - https://orange.lms1.com/scorm/course.xml

- SSO login on subdomains
- Multiple LMS installations (lms1.com, lms2.com, etc.)

---

# 3. HIGH LEVEL ACCESS FLOW

1. User opens LMS domain (root or subdomain).
2. User authenticates (standard login or SSO).
3. Moodle plugin generates CloudFront signed cookies.
4. Browser stores 3 signed cookies.
5. User opens SCORM under same host.
6. CloudFront validates:
   - Signature
   - Expiry
   - Host match
   - Path match
7. If valid → 200 OK
8. If invalid → 403 Forbidden

---

# 4. AWS REQUIREMENTS

## 4.1 S3 Requirements

- Bucket must be fully private.
- Public access must be blocked.
- Only accessible via CloudFront using Origin Access Control (OAC).

---

## 4.2 CloudFront Distribution Requirements

### 4.2.1 Alternate Domain Names (CNAME)

CloudFront must include:

- *.lms1.com (per LMS distribution)

If multiple LMS domains exist, each distribution must include:

- *.lmsX.com

---

### 4.2.2 SSL Certificate (ACM)

ACM certificate must include:

- *.lms1.com

Certificate must be attached to CloudFront distribution.

---

### 4.2.3 DNS

DNS must include wildcard record:

- Type: A (Alias)
- Name: *.lms1.com
- Target: CloudFront distribution

---

### 4.2.4 Behavior Configuration

For path:

/scorm/*

Required settings:

- Restrict Viewer Access = YES
- Trusted Key Groups = Configured key group
- Cache Policy = CachingOptimized
- Origin = Private S3 bucket

---

# 5. RSA KEY REQUIREMENTS

## 5.1 Key Pair

- 2048-bit RSA key
- Private key stored only on Moodle server
- Public key uploaded to CloudFront

## 5.2 Private Key Storage

Private key must:

- Be stored outside web root
- Example path: /etc/cloudfront-keys/cloudfront_private_key.pem
- Permission: 600
- Owner: web server user

---

# 6. MOODLE PLUGIN SPECIFICATION

## 6.1 Plugin Type

- local plugin
- Name: local_cloudfrontscorm

No Moodle core modifications allowed.

---

## 6.2 Required Admin Settings

The plugin MUST provide configurable admin settings:

1. Private Key Path
2. CloudFront Key Pair ID
3. Cookie Expiry (seconds)
4. Cookie Root Domain
5. SCORM Path Pattern (default: /scorm/*)

No domain values may be hardcoded in code.

---

# 7. POLICY GENERATION REQUIREMENTS

Policy MUST use dynamic host detection.

## 7.1 Resource Construction

Resource must be constructed as:

https://{CURRENT_HOST}/scorm/*

Where CURRENT_HOST = $_SERVER['HTTP_HOST']

Hardcoded domains are prohibited.

---

# 8. COOKIE REQUIREMENTS

## 8.1 Required Cookies

The plugin must generate:

- CloudFront-Key-Pair-Id
- CloudFront-Policy
- CloudFront-Signature

---

## 8.2 Cookie Domain

Cookie domain must be derived from admin setting:

- If Cookie Root Domain = lms1.com
- Cookie domain must be: .lms1.com

This allows both:

- lms1.com
- apple.lms1.com

---

## 8.3 Cookie Attributes

Cookies must use:

- Secure = true
- Path = /
- SameSite = Lax
- Expiry = configurable

HttpOnly optional (must be tested with SCORM player).

---

# 9. COOKIE EXPIRY POLICY

Default recommendation:

- 3 to 4 hours
- Should match Moodle session timeout

System must allow admin configuration.

---

# 10. LOGOUT REQUIREMENT (MANDATORY)

Plugin must observe:

\core\event\user_loggedout

Upon logout:

All 3 CloudFront cookies must be cleared.

This prevents access after logout.

---

# 11. SESSION VALIDATION REQUIREMENT

No additional license validation required at cookie generation stage.

Moodle authentication is considered sufficient.

License expiration mid-session is acceptable until cookie expiry.

---

# 12. MULTI-LMS REQUIREMENT

System must support multiple LMS domains.

Each LMS installation:

- Installs plugin independently
- Configures its own root domain
- May reuse same key pair or separate key pairs

No cross-domain interference allowed.

---

# 13. SSO COMPATIBILITY REQUIREMENT

The plugin must:

- Generate cookies only after successful Moodle authentication
- Work regardless of authentication method
- Not interfere with SSO redirect flow

SSO must not be modified.

---

# 14. INCOGNITO BEHAVIOR REQUIREMENT

System must behave as follows:

- Incognito + login → SCORM accessible
- Incognito without login → 403

This is expected behavior.

---

# 15. SECURITY GUARANTEES

This system guarantees:

- No anonymous SCORM access
- No public S3 exposure
- No direct URL sharing without login
- Host-bound signed access

This system does NOT:

- Enforce business license logic
- Replace Moodle authorization
- Prevent access if user is properly authenticated and cookie valid

---

# 16. FAILURE CONDITIONS

System must return 403 when:

- Cookies missing
- Cookies expired
- Signature invalid
- Host mismatch
- Restrict Viewer Access misconfigured

---

# 17. PRODUCTION READINESS CHECKLIST

Before enabling Restrict Viewer Access:

- Wildcard CNAME configured
- Wildcard SSL active
- Wildcard DNS configured
- Private key installed securely
- Public key uploaded
- Key group configured
- Plugin installed
- Admin settings configured

After enabling:

- Login → SCORM works
- Direct URL without login → 403
- Subdomain login → Subdomain SCORM works
- Root login → Root SCORM works

---

# 18. VERSIONING

Spec Version: v3
Status: Production Ready
Supports: Multi‑Tenant + Multi‑LMS + Wildcard Subdomain + SSO

---

END OF SPECIFICATION

