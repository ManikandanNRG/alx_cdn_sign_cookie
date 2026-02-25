# Security Architecture & Workflow Guide

This document explains how the **ALX CDN SCORM Cookie** plugin secures your content using AWS CloudFront Signed Cookies.

---

## 1. What is this Plugin?
This is a security integration for Moodle that replaces traditional (and weak) security methods like "Referer checks" or "WAF rules" with **Cryptographic Authorization**. It ensures that only authenticated Moodle users can access SCORM content hosted on a private S3 bucket via CloudFront.

---

## 2. Core Security Concepts

### A. The "Policy" (The Passport)
The Policy is a JSON document that defines the **rules** of access. It is generated dynamically for every user. 
- **Resource:** Specifies the exact domain and path (e.g., `https://lms1.com/scorm/*`).
- **Expiry:** Specifies the exact second the access expires (Unix timestamp).

### B. The "Signature" (The Official Stamp)
The Signature is a mathematical proof. The plugin takes the Policy JSON and signs it using your **RSA Private Key**.
- **Tamper-Proof:** If anyone changes a single character in the Policy (like extending the time), the Signature becomes invalid.
- **Private:** Only your Moodle server has the Private Key; therefore, only your server can "authorize" a user.

### C. The "Cookies" (The Security Keys)
The plugin sets 3 specific cookies in the user's browser:
1.  **`CloudFront-Policy`**: The encoded Policy rules.
2.  **`CloudFront-Signature`**: The cryptographic proof.
3.  **`CloudFront-Key-Pair-Id`**: Tells AWS which Public Key to use for verification.

---

## 3. Real-Time Workflow Scenario

| Step | Participant | Action |
| :--- | :--- | :--- |
| **1** | **User** | Logs into Moodle via `lms1.com`. |
| **2** | **Moodle Plugin** | Automatically creates a Policy for `https://lms1.com/scorm/*` with a 4-hour expiry. |
| **3** | **Moodle Plugin** | Signs the Policy using the RSA Private Key and sets the 3 cookies in the browser. |
| **4** | **User** | Clicks "Launch SCORM Course." |
| **5** | **Browser** | Requests the file from CloudFront. It **automatically attaches** the 3 cookies to the request. |
| **6** | **CloudFront** | **Verification Phase:**<br>1. Uses Public Key to verify the Signature.<br>2. Checks if requested URL matches the Policy Resource.<br>3. Checks if current time is within the Expiry. |
| **7** | **CloudFront** | **Result:**<br>✅ If valid: Fetches file from S3 and serves it.<br>❌ If invalid/missing: Returns `403 Forbidden`. |
| **8** | **User** | Logs out of Moodle. |
| **9** | **Moodle Plugin** | Immediately wipes (deletes) the cookies from the browser. Access is now blocked. |

---

## 4. Why is this better than WAF/Referer?

| Feature | Old WAF/Referer Method | New Signed Cookie Method |
| :--- | :--- | :--- |
| **Mechanism** | Checks for a static text string or header. | Uses 2048-bit RSA Cryptography. |
| **Spoofing** | Easy to fake "Referer" or "Cookie Name". | Impossible to fake without the Private Key. |
| **Precision** | Often blocks too much or too little. | Precise control over paths and time-limits. |
| **Logout** | Cookies often stay until browser close. | Immediate, programmatic termination on logout. |
| **Domain Lock** | Hard to manage multiple domains. | Cryptographically locks access to the specific LMS domain. |

---

### Summary for Administrators
This plugin transforms your SCORM content from a "public link with a weak password" to a **"private vault"** where your Moodle server is the only one who holds the key.
