# local_cdn_scorm_cookie — CloudFront Signed Cookie Plugin for Moodle

**Spec:** Part8 v2 + CloudFront Signed Cookies IOMAD Spec v3  
**Compatible:** Moodle 4.0, 4.1, 4.2, 4.3, 4.4+, IOMAD  
**No core Moodle modifications required.**

---

## What This Plugin Does

On every successful Moodle login (including SSO), this plugin generates **3 CloudFront signed cookies** and sets them in the user's browser. These cookies authorize the user to access private SCORM content served via CloudFront from a private S3 bucket.

On logout, all 3 cookies are **immediately cleared** — preventing post-logout SCORM access.

---

## Plugin File Structure

```
moodle/local/cdn_scorm_cookie/
├── version.php
├── settings.php
├── lib.php
├── lang/
│   └── en/
│       └── local_cdn_scorm_cookie.php
├── db/
│   └── events.php
└── classes/
    ├── cookie_generator.php
    └── observer.php
```

---

## AWS Prerequisites

Before installing the plugin, complete these AWS steps:

### 1. Generate RSA Key Pair (via AWS CloudShell — recommended)
```bash
openssl genrsa -out cloudfront_private_key.pem 2048
openssl rsa -pubout -in cloudfront_private_key.pem -out cloudfront_public_key.pem
cat cloudfront_public_key.pem   # copy this output for next step
```

### 2. Upload Public Key to CloudFront
- AWS Console → CloudFront → Security → **Public Keys** → Create
- Paste the public key content
- **Save the Key ID** (format: `APKAXXXXXXXXXX`)

### 3. Create Key Group
- AWS Console → CloudFront → Security → **Key Groups** → Create
- Add the public key created above

### 4. Enable Restrict Viewer Access on `/scorm/*` Behaviour
- CloudFront → Your Distribution → **Behaviours** → `/scorm/*` → Edit
- **Restrict Viewer Access** = **YES**
- Trusted Key Groups = your key group

### 5. Wildcard DNS + SSL (for subdomain support)
- ACM Certificate: `*.lms1.com`
- DNS: A Record — `*.lms1.com` → CloudFront distribution
- CloudFront CNAME: `*.lms1.com`

---

## Server Installation

### Step 1: Copy Plugin Files
```bash
# Navigate to Moodle local plugins directory
cd /var/www/html/moodle/local/
mkdir -p cdn_scorm_cookie/lang/en cdn_scorm_cookie/classes cdn_scorm_cookie/db
# copy all plugin files into their respective locations
chown -R www-data:www-data cdn_scorm_cookie/
chmod -R 755 cdn_scorm_cookie/
```

### Step 2: Install Private Key (All LMS Instances)
```bash
sudo mkdir -p /etc/cloudfront-keys
sudo cp cloudfront_private_key.pem /etc/cloudfront-keys/
sudo chmod 600 /etc/cloudfront-keys/cloudfront_private_key.pem
sudo chown www-data:www-data /etc/cloudfront-keys/cloudfront_private_key.pem

# Verify
ls -la /etc/cloudfront-keys/
# Expected: -rw------- 1 www-data www-data ... cloudfront_private_key.pem
```

### Step 3: Run Moodle Upgrade
```bash
# CLI method:
sudo -u www-data php /var/www/html/moodle/admin/cli/upgrade.php

# OR browser method: visit https://yourlms.com/admin → click "Upgrade Moodle database now"
```

---

## Admin Configuration

**Site Administration → Plugins → Local Plugins → CloudFront SCORM Cookie**

| Setting | Example Value | Notes |
|---------|--------------|-------|
| Private Key File Path | `/etc/cloudfront-keys/cloudfront_private_key.pem` | Absolute server path |
| CloudFront Key Pair ID | `APKAXXXXXXXXXX` | From AWS → CloudFront → Public Keys |
| Cookie Expiry (seconds) | `14400` | 4 hours — match Moodle session timeout |
| Cookie Root Domain | `lms1.com` | Without `https://` or leading dot — plugin adds `.` automatically |
| SCORM Path Pattern | `/scorm/*` | Must exactly match CloudFront behaviour path |

> **Multi-LMS:** Install the plugin on each Moodle instance separately. Set the correct **Cookie Root Domain** per instance (lms1.com, lms2.com, etc.). Key Pair ID and private key path are the same on all instances.

---

## How Cookies Are Set (v3 Spec Compliance)

| Behaviour | Implementation |
|-----------|---------------|
| Resource URL | Built dynamically from `$_SERVER['HTTP_HOST']` — no hardcoded domain |
| Cookie Domain | `.` + Cookie Root Domain setting (e.g. `.lms1.com`) — covers root AND subdomains |
| Cookie Attributes | `Secure=true`, `Path=/`, `SameSite=Lax`, `HttpOnly=false` |
| On Login | 3 cookies set via RSA-SHA1 signed CloudFront policy |
| On Logout | All 3 cookies immediately expired and cleared |
| Session Refresh | Cookies re-issued on user activity (sliding window) |

---

## Testing & Validation

### Test 1: Cookies Set on Login
1. Open DevTools (F12) → Application → Cookies
2. Log in
3. Verify 3 cookies appear: `CloudFront-Key-Pair-Id`, `CloudFront-Policy`, `CloudFront-Signature`
4. Check: `Domain=.lms1.com`, `Secure=true`, `HttpOnly=false`, expiry = now + 4h

### Test 2: SCORM Access WITH Cookies (Should Work)
1. Log in → open a SCORM course
2. DevTools → Network → `/scorm/*` requests → Status: `200 OK`

### Test 3: SCORM Blocked WITHOUT Cookies (Must Block)
1. Open Incognito window
2. Visit `https://lms1.com/scorm/course-001/index.html` directly
3. Expected: `403 Forbidden`

### Test 4: Cookies Cleared on Logout
1. Log in → verify cookies exist in DevTools
2. Log out
3. Verify all 3 cookies are deleted

### Test 5: Subdomain Access
1. Log in via `https://apple.lms1.com`
2. Verify cookie domain = `.lms1.com` (not just `apple.lms1.com`)
3. SCORM on `apple.lms1.com` should work

---

## Server Log Monitoring
```bash
sudo tail -f /var/log/apache2/error.log | grep "CloudFront SCORM"

# Expected on successful login:
# CloudFront SCORM: ✅ Signed cookies set — host=lms1.com, domain=.lms1.com, ...
# CloudFront SCORM: ✅ Cookies set for user ID 42

# Expected on logout:
# CloudFront SCORM: 🚪 Signed cookies cleared on logout — domain=.lms1.com
# CloudFront SCORM: 🚪 Logout — cookies cleared for user ID 42

# If configuration is incomplete:
# CloudFront SCORM: ⚠ Plugin not fully configured — skipping cookie generation. Issues: key_pair_id is not set; ...
```

---

## Troubleshooting

| Symptom | Likely Cause | Fix |
|---------|-------------|-----|
| 403 on `/scorm/*` after login | Cookies not set | Check PHP log — verify private key path, permissions, Key Pair ID |
| Cookies visible but still 403 | Key Pair ID mismatch | Confirm ID in Moodle settings matches AWS exactly |
| `openssl_sign()` fails | Key file format issue | Run: `openssl rsa -in key.pem -check` |
| Cookies not on subdomains | Cookie Root Domain misconfigured | Check setting = `lms1.com` (no dot) — plugin adds `.` |
| Cookies not cleared on logout | event observer not registered | Run Moodle upgrade again after plugin installation |
| Plugin not in admin panel | Wrong directory or permissions | Verify path: `moodle/local/cloudfrontscorm/` — run upgrade.php |

---

## Security Architecture

| Layer | Mechanism |
|-------|-----------|
| S3 Bucket | Fully private — accessible only via CloudFront OAC |
| CloudFront `/scorm/*` | Restrict Viewer Access = YES |
| Signed Cookies | RSA-SHA1 signed — cannot be forged without private key |
| Private Key | Outside web root, chmod 600, owner www-data |
| Cookie Transport | HTTPS only (Secure=true) |
| Cookie Expiry | Configurable — defaults to 4 hours |
| Post-Logout | All cookies immediately cleared |

---

*Spec Version: Part8 v2 + IOMAD Spec v3 | Status: Production Ready*  
*Supports: Multi-Tenant · Multi-LMS · Wildcard Subdomains · SSO · IOMAD*
