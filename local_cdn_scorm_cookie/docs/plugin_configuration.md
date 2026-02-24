# Plugin Configuration Guide

**Plugin:** `local_cdn_scorm_cookie`  
**Moodle Admin Path:** Site Administration → Plugins → Local Plugins → **CDN SCORM Cookie**

---

## Prerequisites

Before configuring the plugin, ensure:

- [ ] AWS CloudFront is set up per `docs/cloudfront_setup.md`
- [ ] Private RSA key is installed on the server at `/etc/cloudfront-keys/cloudfront_private_key.pem`
- [ ] You have the **CloudFront Key Pair ID** (format: `APKAXXXXXXXXXX`) from AWS

---

## Step 1 — Install the Plugin

### Copy Files to Moodle Server

```bash
# Navigate to Moodle local plugins directory
cd /var/www/html/moodle/local/

# Upload or clone the plugin folder here as:
#   local/cdn_scorm_cookie/

# Set correct ownership and permissions
chown -R www-data:www-data cdn_scorm_cookie/
chmod -R 755 cdn_scorm_cookie/
```

### Run Moodle Upgrade

**Option A — Browser (recommended):**
1. Log in as Site Administrator
2. Navigate to `https://yourlms.com/admin`
3. Moodle detects the new plugin → click **"Upgrade Moodle database now"**

**Option B — CLI:**
```bash
sudo -u www-data php /var/www/html/moodle/admin/cli/upgrade.php
```

---

## Step 2 — Configure Plugin Settings

**Path:** Site Administration → Plugins → Local Plugins → **CDN SCORM Cookie**

### Setting 1: Private Key File Path

| Field | Value |
|-------|-------|
| Default | `/etc/cloudfront-keys/cloudfront_private_key.pem` |
| Description | Absolute server path to the RSA `.pem` private key file |

```
/etc/cloudfront-keys/cloudfront_private_key.pem
```

> **Verify key is accessible:**
> ```bash
> sudo -u www-data cat /etc/cloudfront-keys/cloudfront_private_key.pem
> # Should print: -----BEGIN RSA PRIVATE KEY----- ...
> ```

---

### Setting 2: CloudFront Key Pair ID

| Field | Value |
|-------|-------|
| Format | `APKAXXXXXXXXXX` |
| Where to find | AWS Console → CloudFront → Security → Public Keys → your key's **ID** column |

> Copy this exactly — even one wrong character causes 403 errors for all users.

---

### Setting 3: Cookie Expiry (seconds)

| Field | Default | Recommendation |
|-------|---------|----------------|
| Cookie Expiry | `14400` (4 hours) | Match your Moodle session timeout |

**How to find Moodle's session timeout:**
- Site Administration → Security → Site Security → **Session timeout**
- Set the same value here (in seconds)

| Common Values | Seconds |
|---------------|---------|
| 1 hour | 3600 |
| 2 hours | 7200 |
| 4 hours | 14400 |
| 8 hours | 28800 |

---

### Setting 4: Cookie Root Domain

| Field | Example | What Gets Set |
|-------|---------|---------------|
| Cookie Root Domain | `lms1.com` | Cookie domain = `.lms1.com` |

- Enter the **bare root domain** — without `https://` and without a leading dot
- The plugin automatically adds `.` (leading dot) so the cookie works on:
  - `lms1.com` (root domain)
  - `apple.lms1.com` (any subdomain)
  - `orange.lms1.com` (any subdomain)

**Multi-LMS:** Set this to the correct root domain per LMS instance:
- LMS 1 → `lms1.com`
- LMS 2 → `lms2.com`

---

### Setting 5: SCORM Path Pattern

| Field | Default | Notes |
|-------|---------|-------|
| SCORM Path Pattern | `/scorm/*` | Must exactly match CloudFront behaviour path |

> Do NOT change this unless your SCORM content is stored under a different path in S3.

---

## Step 3 — Save and Verify

1. Click **Save changes**
2. Log out and log back in
3. Open browser Developer Tools → **Application** tab → **Cookies**
4. Verify 3 cookies are present:

| Cookie Name | Expected Content |
|-------------|-----------------|
| `CloudFront-Key-Pair-Id` | `APKAXXXXXXXXXX` (your key ID) |
| `CloudFront-Policy` | Long Base64 string starting with `eyJ...` |
| `CloudFront-Signature` | Long Base64 string |

All 3 cookies should have:
- **Domain** = `.lms1.com` (your domain with leading dot)
- **Path** = `/`
- **Secure** = `✓` checked
- **HttpOnly** = not checked
- **Expires** = current time + your expiry setting

---

## Step 4 — Test SCORM Access

**Test A — Logged in (should work):**
1. Log in to Moodle
2. Open any SCORM course
3. Network tab → `/scorm/*` requests → Status: `200 OK`

**Test B — Not logged in (should block):**
1. Open incognito window (no login)
2. Navigate directly to a SCORM URL: `https://lms1.com/scorm/course-001/index.html`
3. Expected: **403 Forbidden**

**Test C — After logout (should block):**
1. Log in → SCORM works
2. Log out
3. Refresh SCORM URL
4. Expected: **403 Forbidden** (cookies cleared by plugin on logout)

---

## Step 5 — Monitor Server Logs

```bash
sudo tail -f /var/log/apache2/error.log | grep "CDN SCORM Cookie"
```

| Log Message | Meaning |
|-------------|---------|
| `✅ Signed cookies set — host=lms1.com` | Plugin working correctly |
| `✅ Cookies set for user ID 42` | Login event handled |
| `🚪 Logout — cookies cleared for user ID 42` | Logout event handled |
| `⚠ Plugin not fully configured` | Missing admin settings — check which field is empty |
| `Private key not found or not readable` | Key path wrong or file permissions issue |
| `openssl_sign() failed` | Key file is corrupted or wrong format |

---

## Multi-LMS Configuration

For 4 separate LMS instances:

| Instance | Plugin Installed | Private Key Path | Key Pair ID | Cookie Root Domain |
|----------|-----------------|-----------------|-------------|-------------------|
| LMS 1 | ✅ Yes | `/etc/cloudfront-keys/...` | Same for all | `lms1.com` |
| LMS 2 | ✅ Yes | `/etc/cloudfront-keys/...` | Same for all | `lms2.com` |
| LMS 3 | ✅ Yes | `/etc/cloudfront-keys/...` | Same for all | `lms3.com` |
| LMS 4 | ✅ Yes | `/etc/cloudfront-keys/...` | Same for all | `lms4.com` |

- Same **private key file** and same **Key Pair ID** across all instances
- Only **Cookie Root Domain** differs per instance

---

## Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| 3 cookies not appearing after login | Plugin not configured or key error | Check PHP error log → `grep "CDN SCORM Cookie"` |
| `⚠ Plugin not fully configured` in log | Empty admin setting | Check all 5 fields are filled |
| Cookies appear but SCORM still 403 | Key Pair ID mismatch | Confirm ID in settings matches AWS exactly |
| `openssl_sign() failed` | Corrupted key file | Run: `openssl rsa -in key.pem -check` |
| Cookie domain wrong (no leading dot) | Old browser cache | Clear cookies, log in again |
| Works on lms1 but not lms2 | Plugin not installed on lms2 | Install plugin on each LMS independently |
| Cookies cleared unexpectedly | Logout event firing | Expected — logout clears all 3 cookies by design |
