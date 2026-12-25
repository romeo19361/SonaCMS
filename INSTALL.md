# Installing SonaCMS

SonaCMS is a flat-file CMS — it stores all content as JSON files on disk, so
there is **no database to set up**. Installation is mostly a matter of
uploading the files, setting a few folder permissions, and editing one
configuration file.

---

## Requirements

- PHP 8.0 or newer
- Apache with `mod_rewrite` enabled (for clean URLs), or Nginx with an
  equivalent rewrite rule
- The ability to set file/folder permissions (via SSH, SFTP, or your host's
  file manager)
- An email sending method — either the server's `mail()` function, or SMTP
  credentials (e.g. SMTP2GO) for reliable delivery

---

## 1. Upload the files

Upload the entire SonaCMS package to your web root (often `public_html`,
`www`, or a site-specific folder). After uploading, your directory should
look like this:

```
your-web-root/
├── index.php              ← front controller (public entry point)
├── .htaccess              ← URL rewriting + JSON/config protection
├── assets/
│   ├── content/
│   │   ├── pages/         ← page JSON files are stored here
│   │   └── authors/       ← author JSON files are stored here
│   ├── images/
│   │   └── uploads/       ← editor & social image uploads land here
│   └── files/
│       └── uploads/       ← document downloads (PDF, Word, etc.) land here
├── css/
│   ├── styles.css         ← SonaCMS core styles (replaced on upgrade)
│   ├── navigationA.css    ← navigation + header layout
│   ├── forms.css          ← frontend form styles
│   ├── menus.css          ← Menus feature styles (loaded only on pages with a menu)
│   └── theme.css          ← YOUR site's own look; loaded last, never replaced
├── js/
│   ├── lightbox.js        ← frontend lightbox for enlargeable images
│   └── track.js           ← optional Google Analytics bridge for click labels
├── images/
│   └── SonaCMS_logo.png
├── inc/                   ← developer-editable frontend files
│   ├── nav.php            ← navigation markup/logic
│   ├── footer.php         ← frontend footer (optional "Powered by" credit)
│   ├── 404.php            ← "page not found" page
│   └── formHandler.php    ← generic form processor
├── forms/                 ← drop-in form files (appear in the editor)
│   └── contact.php
└── SonaCMS/               ← the CMS core (upgradeable)
    ├── config-sample.php  ← rename to config.php, then edit
    ├── index.php          ← admin login
    ├── app/               ← core logic (overwritten on upgrade)
    │   ├── admin.php      ← page list / dashboard
    │   ├── editor.php     ← page editor
    │   ├── authors.php    ← author management
    │   ├── footer.php     ← admin footer
    │   ├── functions.php  ← core functions
    │   ├── paths.php      ← path definitions
    │   ├── auth.php, logout.php, upload.php
    │   └── css/styles.css ← admin styles
    └── vendor/            ← third-party + custom editor tools
        ├── PHPMailer/     ← SMTP sending
        ├── button-tool.js, card-tool.js, social-tool.js
        ├── form-tool.js, author-tool.js, video-embed-tool.js
        └── …and the other editor tools
```

The package root also holds `LICENSE` (MIT), `THIRD-PARTY-LICENSES.md`,
`CHANGELOG.md`, and `DEV-SITE-PASSWORD.md` (a guide to password-protecting a
site while it's in development).

SonaCMS can be installed at the domain root or in a subdirectory — it
resolves its own paths, so no hard-coded URLs need changing.

---

## 2. Set folder permissions

The web server needs to be able to **write** inside the `assets` folder so it
can save pages, authors, and uploaded images and files. Rather than setting
each sub-folder individually, set the whole `assets` tree in one go —
recursively (`-R`), so every folder underneath is covered:

```bash
chown -R youruser:www-data assets
chmod -R 775 assets
```

Two things matter here, in order of importance:

1. **Ownership/group is what usually matters most.** The folders must be owned
   by (or share a group with) the user your web server / PHP runs as — commonly
   `www-data`, but sometimes `nginx`, `apache`, or a per-account user on shared
   hosting. Most "could not save" problems are an *ownership* mismatch, not a
   permission-number problem. Replace `youruser` with your SSH/login user and
   `www-data` with your PHP user.
2. **`775` lets both you and the web server write** — useful when you edit files
   over SSH/SFTP *and* PHP writes uploads. If you'd rather, `755` also works
   when the folder is owned outright by the PHP user.

Doing it once on `assets` (rather than four times on individual folders) means
you can't accidentally miss one — a missed folder is a common cause of "some
things save, others don't".

> **Tip:** If saving a page or author later gives a "could not save /
> permission denied" error, this step — almost always the *ownership* part — is
> the cause.

### Protect the data folder (important)

`assets/content/` holds SonaCMS's data — page/author JSON, the editor accounts
file (`users.json`, which contains password hashes), and the activity log.
These are read and written by PHP only; a browser must **never** be able to
request them directly.

SonaCMS ships a `.htaccess` inside `assets/content/` that denies all web access
to that folder (Apache). **Confirm it's there after uploading.** To verify,
visit `https://your-site.com/assets/content/users.json` in a browser — you
should get a **403 Forbidden**, not the file. (Images and downloads live in
`assets/images` and `assets/files`, which stay public — this only locks the
data folder.)

**On nginx**, `.htaccess` is ignored. Add this to your server block instead:

```nginx
location ^~ /assets/content/ {
    deny all;
    return 403;
}
```

Whatever your server, the check is the same: requesting a file under
`/assets/content/` from a browser must return 403, not the file's contents.

---

## 3. Configure the CMS

SonaCMS ships with a file called `SonaCMS/config-sample.php`. **Rename (or copy)
it to `SonaCMS/config.php`**, then edit the values. SonaCMS reads `config.php` —
the sample is never used directly.

> **Why a sample file?** Shipping `config-sample.php` rather than `config.php`
> means that when you later upgrade SonaCMS, the update can never overwrite the
> real `config.php` you created — your settings and credentials are safe.

`config.php` is the **only** file you need to change to get running.

```php
return [
    // Your site's canonical address, no trailing slash. Used for canonical
    // URLs, the sitemap, and social image tags so search engines always
    // attribute content to the correct domain.
    'site_url'            => 'https://www.yoursite.com',

    // Your site's local timezone, used for all dates (activity log, publish
    // dates). A PHP timezone name, e.g. 'Australia/Sydney'. Defaults to UTC.
    'timezone'            => 'Australia/Sydney',

    'admin_username'      => 'admin',
    'admin_email'         => 'you@example.com',
    'admin_password_hash' => '...',  // see below — do NOT store a plain password

    'form_recipient'      => '',     // where form emails go (blank = admin_email)

    // Email sending. Leave smtp_host as 'mail.example.com' to use PHP mail().
    // Fill these in to send via SMTP (e.g. SMTP2GO) instead.
    'smtp_host'           => 'mail.example.com',
    'smtp_port'           => 587,
    'smtp_user'           => 'user@example.com',
    'smtp_pass'           => 'secure-password',
    'smtp_from'           => 'noreply@example.com',
    'smtp_from_name'      => 'Your Website',

    // Form spam protection (see "Forms" below).
    'form_protection'     => true,   // Form Guard token check (on by default)
    // 'form_blocklist'   => ['robertrip', 'spam-domain.com'],  // optional
    // 'form_block_links' => true,   // optional: drop submissions with links
];
```

### Generating your password hash

The admin password is stored as a **hash**, never as plain text. Generate one
by running this on any machine with PHP, or via a one-off script on your
server:

```php
<?php
echo password_hash('your-chosen-password', PASSWORD_DEFAULT);
```

Copy the resulting string (it starts with `$2y$...`) into
`admin_password_hash`. Delete the script afterwards if you made one on the
server.

### License

SonaCMS is free and open source under the [MIT License](LICENSE). Use it for
anything, commercial sites included, with no license fee and nothing to
register. Third-party components keep their own licenses; see
[THIRD-PARTY-LICENSES.md](THIRD-PARTY-LICENSES.md).

Upgrading from 2.x? Any old `licensed` / `licensee_name` lines in your
`config.php` are simply ignored now; you can delete them or leave them.

---

## 4. Email delivery (optional but recommended)

By default SonaCMS uses PHP's `mail()` function, which works on some hosts but
is frequently unreliable (messages land in spam or vanish silently).

For dependable delivery, use SMTP. Fill in the `smtp_*` values in
`config.php` with credentials from an SMTP provider. For **SMTP2GO**:

- `smtp_host` → `mail.smtp2go.com`
- `smtp_port` → `587` (or `2525` / `8025` if `587` is blocked)
- `smtp_user` / `smtp_pass` → an SMTP user you create in the SMTP2GO dashboard

As soon as `smtp_host` is set to anything other than the default
`mail.example.com`, SonaCMS automatically switches from `mail()` to SMTP (via
the bundled PHPMailer) — no code change needed.

---

## 5. Log in and create your first page

SonaCMS ships with a single example **home page** so your site works
immediately after install. Visit `https://your-site.com/` and you'll see it.
It's just a starting point — edit it to make it your own, or delete it and
create your own home page (give the replacement the **slug** `home`, which is
the page shown at your domain root).

To log in and start editing:

1. Visit `https://your-site.com/SonaCMS/` — you'll see the login screen.
2. Log in with the email and password you configured.
3. Click the example home page to edit it, or **+ New Page** to create your own.
4. When creating the home page yourself, give it the **filename** `home` and
   the **slug** `home`.
5. Set **Status** to *Published*, add your content, and save.
6. Visit `https://your-site.com/` — your home page is live.

Additional pages work the same way. Use the **Parent Page** field to nest
pages (their URLs become `/parent-slug/child-slug`), the **Page Order** field
to control menu order, and the **Show in navigation** toggle to include or
hide a page from the menu.

---

## 6. The editor

The page editor is block-based. Use the **+** button (or the toolbox icon) to
add content blocks:

- **Text, Heading, List, Quote** — standard formatting, with bold / italic /
  underline / emoji and text alignment on the inline toolbar and block menu.
  The inline toolbar also includes **Link to file** — select text and link it
  to an uploaded PDF or document (opens in the browser)
- **Image** — uploads to `assets/images/uploads/`. Each image can optionally be
  a clickable link, or a lightbox (click to enlarge on the frontend). Sizes:
  Small, Medium, Large, Very Large
- **Gallery** — multiple images shown as a responsive grid; clicking one opens a
  lightbox with next/previous navigation through the set
- **Video** — paste a YouTube or Vimeo link
- **Button** — a call-to-action with primary / secondary styling, aligned
  left, centre or right
- **Columns** — multi-column layouts, two to five columns (other blocks can be nested inside)
- **Form** — inserts any form file from `/forms/`
- **Author** — inserts an author tile (managed under **Authors**)
- **Code** — a monospace code block with an optional language label, for
  documentation and tutorials
- **Download** — upload a document (PDF, Word, Excel, PowerPoint, ZIP) and
  present it as a download button showing the file name and size
- **Section Start / Section End** — wrap a group of blocks in a full-width
  coloured background band, using a preset colour or a specific hex value
- **Tile** — a feature card with a coloured icon circle, heading, text, accent
  bar, and optional link; place several in a Columns block for a row of tiles
- **Pricing Card** — a membership/pricing plan card with a coloured header,
  optional corner ribbon, price, checkmark feature list, and button; place two
  per row in a Columns block (stack two rows for four plans)
- **Card** — a general-purpose card: picture, title, description and an
  optional button. Add a link and the whole card becomes clickable. Pictures
  are cropped to the same 4:3 shape, so a row of cards lines up. Use it for
  accommodation listings, services, team members, products — anything. Place
  two or three in a Columns block for a row (see **Cards** below)
- **Social icons** — round Facebook and Instagram icons linking to your pages,
  aligned left, centre or right
- **Google Map** — embed a map (Share → Embed a map → Copy HTML in Google Maps)
- **Facebook Feed** — embed a Facebook page feed by pasting the page URL
- **Embed code** (manager only) — paste a third-party widget snippet (e.g. a
  Booking.com property widget). Restricted to the manager; editors can't add or
  change it.
- **PDF** — display a PDF inline in the page using the browser's built-in
  viewer. Falls back to an "open the PDF" link on devices that don't support
  inline PDFs.

Each page also has SEO fields (meta description, keywords) and a **Social
Share Image** for link previews on X, Facebook, LinkedIn, etc. (recommended
size 1200 × 630px).

### File uploads and size limits

SonaCMS caps document uploads (via the **Download** block and the inline
**Link to file** tool) at **20MB**, and shows a clear "File is too large"
message above that.

Your server's **PHP settings must allow at least that much**, and this is a
common source of "uploads fail" confusion — because PHP rejects an oversized
upload *before* SonaCMS can show its own message, so you may see a blank or
generic error instead. Two settings matter, and **both** must be large enough:

- `upload_max_filesize` — the max size of a single uploaded file.
- `post_max_size` — the max size of the *whole* request (the file plus form
  data). This one is the usual culprit: it's often defaulted low (e.g. `8M`),
  and because it must be **larger** than `upload_max_filesize`, a file that
  looks like it should fit can still be rejected. For example, an 8.5MB PDF
  fails if `post_max_size` is `8M`, even if `upload_max_filesize` is `50M`.

Set both comfortably above SonaCMS's 20MB cap in your `php.ini` — for example:

```ini
upload_max_filesize = 20M
post_max_size = 24M
```

(`post_max_size` slightly higher, to leave room for the rest of the form.)
On shared hosting where you can't edit `php.ini`, a `.user.ini` or `.htaccess`
override often works, or ask your host. **Reload PHP / restart the web server
after changing these** — the settings don't take effect until you do.

Pages can also optionally display their **publish date** on the frontend — tick
"Show publish date on the page" beneath the Date field. It shows in a readable
long format and is ideal for blog posts and news. Off by default.

Blog posts can also be **pinned**: tick "Pin to top of the blog page" and the
post sits at the top of its blog/news page, above the date-ordered posts.
Feeds shown elsewhere, such as the latest posts on the homepage, stay in plain
date order.

### Hiding a page from search engines

Tick **Hide from search engines** in a page's settings (next to Status) for
test or private pages. The page is left out of `sitemap.xml` and carries a
`noindex` tag, so Google and others won't list it. It still works for anyone
with the link, and still shows in the site menu if it's in the menu. (A page
that is merely unlinked is *not* hidden: every published page is in the
sitemap, which search engines read.)

### Hero banners

Each page has optional **Hero Image**, **Hero Title**, and **Hero Subtitle**
fields (below the page settings, above the content editor). When a hero image
is set, it displays as a full-width banner at the top of the page with the
title and subtitle overlaid. Leave the image blank for no banner. The ideal
image size depends on your frontend design — a wide landscape image works best.

### Cards

Each card has a picture, a title, a description, and an optional link and
button. With a link, the **whole card** is clickable and the button shows at the
bottom; without one, the card is plain and has no button. A card needs a title
to appear.

**Colours.** By default card titles and buttons use the site's colours. To
change them for every card on the site, add this to `css/theme.css`:

```css
:root {
    --cms-card-title: #0b3d5c;   /* card title text */
    --cms-card-button: #0b6e4f;  /* card button */
}
```

To give one card its own colours, tick **Title colour** or **Button colour** in
that card and pick a colour. Unticked means "use the site default", so a later
site-wide change still reaches those cards.

### Authors

The **Authors** link in the admin lets you create reusable author tiles
(name, title, description, URL, and a 100 × 100px picture). Insert them into
any page with the Author block. Editing an author updates every page that
references them.

### Menus

Menus is an **optional feature**, off unless switched on in `config.php`:

```php
'features' => [
    'menus' => true,
],
```

Off (the default), there is no Menus link, no Menu block and no Menus role,
and Menu blocks already on pages show nothing. Menu data is kept, so switching
it back on restores everything.

The **Menus** link in the admin is for restaurant, café and club menus: sections
(Starters, Mains, Specials…), and items with a description, price, dietary tags
(GF, V…), an optional photo, an optional **Available until** date and a
**Sold out** switch. Insert a menu into any page with the **Menu** block, either
the whole menu or just one section (e.g. only Specials on the homepage). Like
authors, menus are read live, so changes show on every page straight away with
no page re-save.

- **Prices.** One price per item by default. Fill in two price labels in
  *Menu settings* (e.g. `M` and `NM` for member and non-member) for two. Type
  numbers only (`29`, `12.5`); the site adds the `$` and tidies them (`$12.50`).
  Anything else, like `MP`, is shown as typed. A section price is for sections
  where every item costs the same, such as kids meals.
- **Specials.** An item past its *Available until* date disappears from the
  site at the end of that day (in your configured timezone) but stays on the
  Menus screen, greyed out, ready to re-date next time.
- **Tags.** The tag list (code and meaning, e.g. `GF` Gluten free) is set once
  under *Edit the dietary tags* on the Menus screen. A key explaining the tags
  in use appears under each menu.
- **Photos** are optional and shown as small thumbnails that open larger when
  tapped. They are stored in `assets/images/menus/`, resized to 1000px, turned
  the right way up, and always re-saved, which strips phone data such as GPS
  location. Photos no menu uses any more are deleted automatically after a day.
- **Undo.** Each save keeps the previous version, so *Undo last save* puts one
  bad save right.
- **Two people at once.** If someone else saves a menu while you have it open,
  your save is held back and your changes stay on screen; save again to
  replace theirs, or reload to see theirs.
- **Search engines.** Each menu also carries hidden schema.org `Menu` data, so
  Google can understand dishes and prices.
- **Print / Save as PDF.** A button under each menu prints just that menu on
  A4 (two columns, no photos, "Sold out" ignored) with a line saying when the
  menu was last updated and when it was printed. Use it to hand an accurate,
  current copy to whoever designs the printed menus. Choose *Save as PDF* in
  the print dialog for a PDF.

The **Menus** screen is built for phones, since it's often updated in the
kitchen. To let kitchen staff update menus without access to anything else,
add a user with the **Menus** role (see below). Currency defaults to `$` / AUD;
see `menu_currency` in `config-sample.php` to change it.

### Forms

Any `.php` file placed in `/forms/` automatically appears in the editor's
Form block. Forms post to `/inc/formHandler.php`, which emails all submitted
fields to your configured recipient and redirects to the form's `redirect`
value. A `contact.php` example is included.

**Spam protection** is built in, with no third-party service or account:

- **Honeypot** — a hidden checkbox that bots tick and people never see. Always on.
- **Rate limit** — each visitor's IP address can send a limited number of
  submissions in a short window. Always on, and generous enough that a real
  visitor never notices.
- **Form Guard** (`'form_protection' => true`, on by default) — every form
  carries a signed token, added automatically when the page is built, so bots
  that post straight to the handler without loading the page are dropped.
  Forms added with the Form block get the token automatically. If a hand-coded
  form's submissions don't arrive, set this to `false`.
- **Blocklist** (`'form_blocklist' => ['term', …]`) — drops any submission
  containing a listed word or domain, in any field. Handy against a spam
  campaign that repeats the same name or domain.
- **Block links** (`'form_block_links' => true`) — drops any submission
  containing a link (`http://`, `https://`, `www.`, or link code). People's own
  email addresses and phone numbers are still allowed.

Dropped submissions fail silently: the sender sees the normal thank-you page
and you receive nothing, so spammers learn nothing. The trade-off is that a
real visitor who pastes a link won't know their message was dropped.

### Files

The **Files** link in the admin lists everything you've uploaded — images as
a thumbnail grid, documents in a list — each with a delete button. Deleting is
permanent and doesn't check whether a file is still used, so a warning is
shown before you confirm. Uploads are automatically de-duplicated: uploading
the same file twice reuses the existing copy rather than storing a duplicate.

### Users, roles, and the activity log

SonaCMS supports multiple people with four roles:

- The **developer** is the account in your `config.php` (`admin_email` /
  `admin_password_hash`): whoever builds and looks after the site. It can do
  everything, it's the only account that can add **Embed** (raw HTML/script)
  blocks or create Managers, and it can only be changed by editing
  `config.php`, so it can never be locked out through the app.
- **Managers** are the site owner's accounts, added by the developer on the
  **Users** screen. They can do everything else: edit pages, add, reset and
  remove Editor and Menus logins, reset their own password, see all
  activity including logins, clear lockouts, and download backups. They can't
  add, change or remove other Managers, and can't use Embed blocks.
- **Editors** can edit pages, authors, files and menus, and see the history
  of content changes. They can't manage users, download backups or see login
  events.
- **Menus** logins (only when the Menus feature is on) are for kitchen staff. They land straight on the Menus
  screen and can open nothing else: no pages, files, authors, users or
  backups. They can edit sections and items, upload photos and undo the last
  save, but not create or delete menus or change menu settings and tags. The
  restriction is enforced on the server for every admin screen, not just by
  hiding links. One shared kitchen login is fine; choose the role when adding
  the user.

| | Developer | Manager | Editor | Menus |
|---|---|---|---|---|
| Pages, authors, files, menus | ✓ | ✓ | ✓ | menus only |
| Activity: content changes | ✓ | ✓ | ✓ | – |
| Activity: logins and user changes | ✓ | ✓ | – | – |
| Users: Editor and Menus logins | ✓ | ✓ | – | – |
| Users: Managers | ✓ | own password only | – | – |
| Backup download | ✓ | ✓ | – | – |
| Embed (raw HTML) blocks | ✓ | – | – | – |

The **Activity** screen shows who created, updated, or deleted which page and
when. Managers and the developer can also filter to login events and user
changes. Every limit above is enforced on the server, not just by hiding
buttons.

If two people open the same page close together, the
editor shows a gentle warning so edits don't quietly overwrite each other (it
never blocks anyone).

User accounts, the activity log, and edit markers are stored as flat files
under `assets/content/` and are created automatically — no setup needed beyond
that folder being writable (which it already is if pages save).

### Login security

- **Attempts are limited** (always on). 5 wrong passwords in 15 minutes locks
  that account for 15 minutes, and repeat lockouts double (up to 24 hours).
  One connection trying many accounts is limited too. The manager can unlock
  everyone from the **Users** screen ("Clear login lockouts").
- **Login codes by email** (off until you turn them on). After the password,
  everyone enters a 6-digit code sent to their email, with an optional
  "Trust this device for 30 days" tick box. First set up email (step 4), log
  in as the manager and use **Send a test code to me** on the Users screen,
  then add `'two_factor' => 'email'` to `config.php`.
- **Idle logout** after 2 hours with no activity (`'session_idle_hours'`).
  Screens in active use stay logged in.
- Failed logins, lockouts and codes sent show in the **Activity** log.

Limits, codes and trusted devices live in `assets/content/security/` (hashed,
never plain text). It's covered by the same `assets/content/` protection and
left out of backups.

### Analytics and click tracking

SonaCMS labels the links it outputs with a plain-English `data-track`
attribute, so your analytics can tell you **what** was clicked, not just where
it went. Labels are created automatically from text you've already typed;
there's nothing extra to fill in. For example:

| Block | Example label |
|-------|---------------|
| Button | `Telephone the Club Button Click` |
| Card | `Seaview Cottage Card Click` |
| Pricing card | `Full Member Pricing Click` |
| Social icons | `Facebook Social Click` |
| Download | `Membership Form.pdf Download` |
| PDF "open" link | `Menu.pdf PDF Open` |
| Linked image | `{caption or file name} Image Click` |
| Author tile | `{author} Author Click` |
| Blog list card | `{post title} Blog Click` |
| Link in text | `{link text} Link Click` (`File Click` for Link to file) |

Labels are at most 100 characters. The navigation menu, feature tiles,
lightbox and gallery images, and anything inside an Embed block are
deliberately not labelled. If you hand-add your own `data-track` to a link,
SonaCMS leaves it alone.

The attribute does nothing on its own, so it's harmless on a site with no
analytics. Any analytics tool that reads `data-track` can use it.

**Google Analytics 4.** SonaCMS includes a small bridge, `js/track.js`, that
sends each labelled click to GA as a `track_click` event, with the label in
`link_label` and the destination in `link_url`. It also counts clicks GA
doesn't record by itself, such as phone (`tel:`) and email links. Add GA's own
tag and the bridge to your template's `<head>` (replace `G-XXXXXXXXXX` with
your Measurement ID, in both places):

```html
<script async src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XXXXXXXXXX');
</script>
<script defer src="/js/track.js"></script>
```

Then, once, in GA: **Admin → Custom definitions → Create custom dimension**,
scope **Event**, parameter **`link_label`**. Without this step the events
still arrive, but the labels won't appear in GA's reports. Without GA on the
page, `track.js` does nothing and logs no errors.

---

## 7. Verify clean URLs

Visit a non-home page (e.g. `https://your-site.com/about`). If it loads, URL
rewriting is working. If you get a "Not Found" server error instead of the
SonaCMS page, `mod_rewrite` may be disabled or `.htaccess` overrides may not
be permitted — check with your host, or ensure `AllowOverride All` is set for
your directory in the Apache config.

---

## Customising (for developers)

These files are yours to edit and **survive CMS upgrades**:

- `inc/nav.php` — navigation markup and logic
- `inc/footer.php` — frontend footer
- `inc/404.php` — the "page not found" page
- `inc/formHandler.php` — form processing
- `forms/*.php` — form files; any `.php` here appears in the editor's Form
  block automatically
- `css/theme.css` — your site's own look: colours, fonts, overrides. Loaded
  last, so it wins over the core styles, and never replaced by an upgrade
- `js/lightbox.js` — frontend lightbox behaviour
- `js/track.js` — the Google Analytics bridge (optional)
- `SonaCMS/config.php` — configuration

Everything inside `SonaCMS/app/` and `SonaCMS/vendor/` is core and may be
overwritten when you upgrade, so avoid editing files there.

### Upgrading SonaCMS

To upgrade to a newer release, **replace the `SonaCMS/app/` and
`SonaCMS/vendor/` folders together, as a pair.** Many features span both (PHP
logic in `app/`, editor tools in `vendor/`), so replacing only one can leave
them mismatched. Also copy across any updated stylesheets noted in the
changelog (`css/styles.css`, `css/menus.css` and `SonaCMS/app/css/styles.css`).

Since 3.4, `css/styles.css` is **core** and is replaced on upgrade, so keep
your own styling in `css/theme.css`. Your `config.php`, `css/theme.css` and
your customisations in `/inc/` and `/forms/` are never touched by an upgrade.

**Upgrading from 3.3 or earlier:** if you edited `css/styles.css`, move those
edits into `css/theme.css` before replacing it, and add this line to the
`<head>` of `index.php` (after `forms.css`), and the same to `inc/404.php`:

```html
<link rel="stylesheet" href="/css/theme.css">
```

### Backing up your site

Because SonaCMS has **no database**, backups are refreshingly simple — there's
no dump to run, no special tooling. Your entire site is just files on disk, so
**a backup is a copy of the folder.**

**The easy way — one-click backup.** Log in as the manager and open **Backup**
in the admin. It downloads a zip of the whole site — pages, uploads and the CMS
itself — with a plain-English restore guide included. Keep that zip somewhere
safe (ideally off the server), and any developer can restore it by unzipping
onto any PHP host.

The zip deliberately **leaves out `SonaCMS/config.php`**, because that file
holds your passwords and keys (admin login, SMTP and any API keys). That makes
the backup safe to store or email. On restore, rename `config-sample.php` to
`config.php` and fill in your settings again; the included `HANDOVER.txt`
walks through it. Keep your credentials in a password manager so that step is
quick.

If you'd rather back up manually or on a schedule, the folders that matter are:

- `assets/content/` — your pages, authors, user accounts, and activity log (the
  irreplaceable data)
- `assets/images/uploads/` and `assets/files/uploads/` — uploaded media
- `SonaCMS/config.php` — your configuration (it holds passwords and keys, so
  store any copy of it securely)

The core code (`SonaCMS/app/` and `SonaCMS/vendor/`) can always be re-downloaded
from the release, so you don't strictly need to back it up — though copying the
**whole site** is the simplest approach and makes restoring a drag-and-drop job.

Any standard method works: the one-click backup above, your host's
snapshot/backup service, a scheduled `tar`/`rsync` job, or simply downloading a
copy periodically. A backup that keeps the last week or two, stored somewhere
**off the server** (so it survives a server failure), is a sensible baseline.

> **Backups are the site operator's responsibility.** SonaCMS runs on your own
> server, so backing it up — and securing and maintaining that server — is up to
> you or your host, just as with any self-hosted software.

---

## Troubleshooting

**"Could not save the page/author" / permission denied** — revisit step 2;
the `assets/` folders aren't writable by the web server user.

**Pages other than home give a server 404** — `mod_rewrite` / `.htaccess`
isn't active (step 7).

**A stylesheet or editor tool doesn't load** — check the file actually
uploaded to the expected path; a request for a missing file gets routed
through `index.php` and returns the wrong content type.

**Locked out after too many wrong passwords** — wait for the time shown, or
ask the manager to use "Clear login lockouts" on the Users screen. If the
manager is locked out, delete `assets/content/security/attempts.json` on the
server.

**Login codes don't arrive** — check spam first. If email is broken, nobody
can get past the code step: set `'two_factor' => false` in `config.php` to log
in with just a password, fix email (step 4), test it from the Users screen,
then turn codes back on.

**Form emails don't arrive** — `mail()` is unreliable on many hosts; switch
to SMTP (step 4) and check your spam folder.

**Editor menu text looks garbled (e.g. on some Linux systems)** — this is a
system font-substitution issue (a broken "Helvetica" alias), not a SonaCMS
bug. Installing standard fonts (`sudo apt install fonts-liberation`) resolves
it. It does not affect published pages or other systems.