# Deployment Guide

This single release archive (`omnibalance-release.zip`) supports all three standard hosting layouts without editing application code, creating `.env` manually, or using SSH/terminal access.

---

## Before You Start (Installer Setup Token)

Every fresh installation is protected by a private one-time **Setup Token** so nobody else on the internet can hijack `/install` before you do.

1. Visit `https://yourdomain.com/install` in your browser.
2. You will see a Setup Token prompt. Open your hosting **File Manager**, navigate into the application folder, and open:
   ```text
   storage/app/private/installer-token
   ```
3. Copy the token text from that file and paste it into the browser form to unlock database and administrator setup.
4. Once installation finishes, the token file is deleted automatically and `/install` is permanently locked (`404 Not Found`).

---

## Option 1 — Mode A: Standard `public/` DocumentRoot (Recommended)

Use this when your VPS, cloud panel, or cPanel Addon Domain/Subdomain lets you point the domain **DocumentRoot** to the `public/` folder.

1. Upload `omnibalance-release.zip` into your site folder (for example `/home/username/omnibalance` or `/var/www/omnibalance`).
2. Extract the ZIP archive there.
3. Set the domain **DocumentRoot** to `/home/username/omnibalance/public`.
4. Open `https://yourdomain.com/install` and finish setup using the Setup Token.

---

## Option 2 — Mode B: Direct Web-Root Extraction (`public_html` Compatibility)

Use this only when your hosting account restricts you to placing files directly inside `public_html/` (Apache or LiteSpeed with `.htaccess` enabled).

1. Open `public_html/` in your hosting **File Manager**.
2. Upload and extract `omnibalance-release.zip` directly inside `public_html/`.
3. Make sure **Show Hidden Files (dotfiles)** is turned ON in File Manager Settings and confirm `.htaccess` is present in `public_html/`.
4. Open `https://yourdomain.com/install` and finish setup using the Setup Token.

> **Security Tip:** Mode B relies on Apache/LiteSpeed `.htaccess` rules to block private folders (`app/`, `vendor/`, `storage/`, `.env`). If you have access to the folder above `public_html/`, **Option 3 (Mode C)** below gives stronger isolation without needing SSH.

---

## Option 3 — Mode C: Separate `public_html` + Private Folder (No SSH Needed)

Use this on shared cPanel hosting when your main domain points to `public_html/` and you want `.env`, `vendor/`, `storage/`, and database files completely outside the public web folder. **You do not need SSH or any separate Mode C ZIP—follow these steps in cPanel File Manager:**

### Step 1: Turn on Hidden Files
1. Log in to **cPanel -> File Manager**.
2. Click **Settings** (top-right corner), check **Show Hidden Files (dotfiles)**, and click **Save**.
   *(This ensures `.htaccess` and `.env.example` are visible and copied properly.)*

### Step 2: Extract This ZIP Outside `public_html`
1. Go to your hosting home folder (one level **above** `public_html`, usually `/home/yourusername/`).
2. Click **+ Folder** and create a new folder named:
   ```text
   omnibalance_private
   ```
3. Open `omnibalance_private/`, click **Upload**, upload `omnibalance-release.zip`, and click **Extract** inside `omnibalance_private/`.

### Step 3: Move the `public/` Files into `public_html`
1. Open `omnibalance_private/public/`.
2. Click **Select All** (make sure `.htaccess`, `index.php`, `build`, `assets`, `manifest.json`, `robots.txt`, `sw.js`, and `favicon.ico` are all selected).
3. Click **Move** (or **Copy**) and set the destination path to your `public_html/` folder (e.g. `/public_html/`).
   *(If `public_html/` has an old default hosting page like `index.html` or `default.php`, delete that placeholder file so `index.php` loads first.)*

### Step 4: Verify Layout (Nothing to Edit)
Your two folders should look like this:

```text
/home/yourusername/
├── omnibalance_private/      <-- Private app, .env, vendor/, storage/, SQLite DB
└── public_html/              <-- Only public files moved from omnibalance_private/public/
    ├── index.php             <-- Automatically detects ../omnibalance_private
    ├── .htaccess
    ├── build/
    ├── assets/
    ├── manifest.json
    ├── robots.txt
    └── sw.js
```

> **If your private folder is stored at a different location** (not right next to `public_html/`), create a plain text file named `public_html/.omnibalance-root` containing only the full server path to your private folder (for example `/home/yourusername/apps/omnibalance_private`). Wait—do not skip Step 1; `public_html/.htaccess` automatically blocks browser downloads of `.omnibalance-root`.

### Step 5: Run the Browser Installer
1. Visit `https://yourdomain.com/install`.
2. Open `omnibalance_private/storage/app/private/installer-token` in File Manager, copy the token, paste it into the installer screen, and complete setup.

---

## Mode C Upgrades & Rollback Reminder

In Mode C, in-app single-half ZIP updates inside `/admin/updater` are intentionally disabled because private PHP code (`omnibalance_private/`) and public browser assets (`public_html/build/`, `public_html/assets/`) must stay synchronized as a matched pair.

To upgrade a Mode C site safely via File Manager (no SSH):
1. Back up `omnibalance_private/.env` and your database (or download a snapshot from `/admin/backups` before updating).
2. Extract the new release ZIP into a staging folder or overwrite application folders inside `omnibalance_private/` **without overwriting** `.env`, `storage/`, or your SQLite database file.
3. Replace `public_html/build/`, `public_html/assets/`, `public_html/index.php`, `public_html/.htaccess`, `public_html/sw.js`, and `public_html/manifest.json` from the same release's `public/` folder so backend HTML and frontend JS/CSS always match.
