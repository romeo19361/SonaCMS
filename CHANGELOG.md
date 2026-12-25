# Changelog

All notable changes to SonaCMS are documented here.

---

## [3.8] — 25 December 2026

### Changed: four roles

- **Developer** (new name for the login in `config.php`). Whoever builds
  and looks after the site. Everything, and the only account that can add
  **Embed** (raw HTML/script) blocks or create Managers. Can't be changed or
  removed from inside the CMS, so it's always the way back in.
- **Manager** (new, an account on the Users screen) for the site owner.
  Everything else: pages, all activity including logins, backups, clearing
  lockouts, and adding, resetting and removing Editor and Menus logins. A
  Manager can reset their own password, but can't add, change or remove
  other Managers, and can't use Embed blocks. Login codes go to their own
  email.
- **Editors** can now open **Activity** and see the history of content
  changes. Login events and user changes stay with Managers and the
  developer, and a flood of failed logins can't push page history off an
  editor's screen.
- **Activity** has All / Content / Logins & users filters for Managers and
  the developer. Adding and removing users is now logged too.
- **Menus** logins are unchanged.
- All limits are enforced on the server, not just by hiding buttons.

### Upgrading

Copy the `SonaCMS/` folder (keep your `config.php`) as usual. Your
`config.php` login becomes the Developer automatically and existing users
keep their roles. Existing Embed blocks stay on their pages; only the
developer can add or change them. To hand a site owner their own access, log
in as the developer and add them on the Users screen with the **Manager**
role.

---

## [3.7] — 24 December 2026

### Security

- **Login attempts are limited.** 5 wrong passwords in 15 minutes locks that
  account for 15 minutes; repeat lockouts double (30, 60 minutes… up to 24
  hours). One connection trying many accounts is stopped after 20 failures.
  The message never says whether an email has an account, and a wrong email
  now takes as long to answer as a wrong password. The manager can unlock
  everyone from the Users screen. Always on.
- **Login codes by email (optional).** Add `'two_factor' => 'email'` to
  `config.php` and, after their password, everyone (kitchen logins included)
  enters a 6-digit code emailed to them. Codes last 10 minutes, work once,
  and are cancelled after 5 wrong tries; "Send a new code" is limited to once
  a minute. An optional, unticked "Trust this device for 30 days" box skips
  the code on that browser (password still needed); a password reset, or
  "Forget all trusted devices" on the Users screen, cancels it.
  Phones offer the emailed code automatically.
- **Test before you switch on.** The Users screen has "Send a test code to
  me", and warns while codes are on but email hasn't been tested. If codes
  ever stop arriving, set `'two_factor' => false` in `config.php`.
- **Idle logout** after 2 hours with no activity (`'session_idle_hours'`).
  A screen in active use stays logged in, so long edits aren't lost.
- **Safer session cookie:** HttpOnly, SameSite=Lax, and Secure on HTTPS.
- **The login form has a security token** (CSRF), like the admin screens.
- **The login page no longer shows PHP error messages**, which could reveal
  server paths to anyone visiting it. Errors still go to the server's error log.
- **The activity log records** logins, failed logins, lockouts, codes sent,
  wrong codes, emails that failed to send, and lockouts cleared.
- Limits, codes and trusted devices are stored in
  `assets/content/security/`, as hashes only (no plain emails, IP addresses,
  codes or tokens), and are left out of backups.
- New core email helper (`SonaCMS/app/mail.php`) using the same SMTP
  settings as the contact form.

### Upgrading

Copy the `SonaCMS/` folder (keep your `config.php`) and `css/styles.css` as
usual. Limits, the idle logout and the safer cookie work straight away;
nobody is logged out by the upgrade. To use login codes: log in as the
manager, use **Send a test code to me** on the Users screen, then add
`'two_factor' => 'email'` to `config.php`. New settings are documented in
`config-sample.php`.

---

## [3.6] — 22 December 2026

### Added

- **Table block.** Add a table from the + menu: rows, columns, an optional
  heading row (on by default), and bold, italic, underline and links inside
  cells. Uses the official Editor.js table tool (`@editorjs/table` 2.4.6,
  MIT), pinned like the other official tools. Available at the top level of
  a page; not inside Columns, where a table is too cramped.
- **Tables read well on phones.** By default each row becomes a card, with
  the column headings shown beside each value, so a three or four column
  table (a privacy policy's "what we collect / why / how long", say) needs no
  sideways swiping. For a comparison grid, choose **Phones: scroll sideways**
  in the table's ⋮ menu to keep its shape and swipe instead. A note above
  each table in the editor shows which it is. Stacking needs the heading
  row, so a table without one always scrolls on phones. Desktop and print
  always show a normal table.
- Headings are real table headings (`th scope="col"`), kept for screen
  readers in the stacked view. Table text is found by the page list search.
- Styling lives in the core `css/styles.css` (new "Table" section under
  content blocks) and can be restyled in `theme.css`.

- **Support line on admin screens.** Add a `'support'` setting to
  `config.php` (name, phone, email; see `config-sample.php`) and your editors
  see "Need help? Tecky Care · 0491 067 363 · info@tecky.au" on the login
  screen and above the licence line at the foot of every admin screen. Phone
  is tap-to-call (Australian numbers shown in local format), email opens a
  new message. Not set, nothing shows. Never on the public site.

### Upgrading

Copy the `SonaCMS/` folder (keep your `config.php`) and `css/styles.css` as
usual. No content changes; existing pages are unaffected. To show a support
line, add the `'support'` setting to your `config.php`.

---

## [3.5.1] — 22 December 2026

### Fixed

- **Blog cards, Download buttons, Author names and blog pagination are no
  longer underlined and recoloured as plain links.** The general link style
  for page text was outranking these blocks' own styling (the same problem
  buttons had before 3.4). It's now deliberately weak, so each block's own
  look wins. Ordinary links in text are unchanged. Checked element by element
  on desktop and phone: nothing else changed.

---

## [3.5] — 22 December 2026

### Changed

- **New admin bar on every admin screen.** Logo and screen title on the left;
  who's logged in and a red **Log out** button on the right. Below, every
  section as a clear button (Pages, Authors, Menus, Files, then Users,
  Activity, Backup for managers), with the current one highlighted, plus
  **+ New Page**. Any section is now one click from any other. Kitchen
  (Menus) logins see just their name and Log out. Wraps neatly on a phone.
  Built once in `SonaCMS/app/admin-bar.php`.
- **Page status badges you can click.** In the page list, published pages
  show a mint green **✓ Published** badge and drafts an amber **✕ Draft**
  badge. Click a badge to switch the page between draft and published (after
  a quick "are you sure"); only the status changes, the list returns to the
  same row, and the change is recorded in the Activity log as "published" or
  "unpublished". A page with no status set now shows as Draft, matching what
  the site does (only published pages are shown to visitors).
- **The page editor warns before you leave with unsaved changes**, now that
  the admin bar links everywhere.

### Fixed

- **Draft pages no longer appear in the site menu.** A page saved as a draft
  with "Show in navigation" ticked used to show in the menu anyway, linking
  to a "page not found". The menu now shows only published pages. A parent
  whose only children are drafts no longer gets a dropdown.

---

## [3.4.2] — 22 December 2026

### Removed

- **`LICENSE.md` and `THIRD-PARTY-LICENCES.md` removed from the repository.**
  They were the pre-3.0 commercial licence and its old third-party list,
  retired in 3.0 but still sitting beside the current files. `LICENSE` (MIT)
  and `THIRD-PARTY-LICENSES.md` are the only licence files. If an older
  install still has the two removed files, delete them.

---

## [3.4.1] — 22 December 2026

### Changed

- **Page list: titles open the page in the editor**, on every row. Folding is
  now its own small button beside a parent's title (▸ closed, ▾ open, with the
  number of pages under it), so clicking a parent's title no longer folds it
  instead of opening it.

> **Upgrading:** replace `SonaCMS/app/admin.php` and `SonaCMS/app/css/styles.css`
> together, then hard-refresh (Ctrl+Shift+R) so the browser picks up the new
> admin styles.

---

## [3.4] — 22 December 2026

> **Upgrading from 3.3:** `css/styles.css` is now core and is replaced on
> upgrade. If you edited it, move your edits into `css/theme.css` first, and
> add `<link rel="stylesheet" href="/css/theme.css">` after `forms.css` in the
> `<head>` of `index.php` and `inc/404.php`. See INSTALL.md, "Upgrading
> SonaCMS".

### Added

- **Page list search.** A search box above the page list filters as you
  type, matching titles, addresses and the text inside pages. Parents of a
  matching page are shown with it.
- **Collapsible child pages.** A page with pages under it (e.g. News and its
  posts) shows a count and a toggle; its children stay folded until opened.
  The list remembers what you opened, per browser. Children now list newest
  first unless a page order has been set (admin list only; site navigation is
  unchanged).
- **`css/theme.css`** for each site's own look. Loaded last, so it wins, and
  never replaced by an upgrade. `css/styles.css` is now core and can be
  replaced safely on upgrade.
- **Menus styles moved to `css/menus.css`**, loaded automatically and only on
  pages that show a menu (when the Menus feature is on).
- **Lowercase addresses.** `/About` now redirects (301) to `/about`, keeping
  any query string, so each page has one address.

### Changed

- **`css/styles.css` reorganised** into a logical order: reset and base,
  layout, text blocks, media, page furniture, content blocks A–Z, blog list,
  utility. Each component keeps its phone and tablet rules beside it. Rules
  are unchanged; checked element by element at desktop, tablet and phone
  widths, with one intended difference (below).

### Fixed

- **Buttons are no longer underlined.** The Button block's own "no underline"
  rule was being overridden by the general link style that came after it.
- **Tile headings** now keep their own size and spacing; a theme's
  `.cms-content h3` rule was overriding them (as it once did Card titles).
  Tile headings will look larger on sites where the theme had shrunk them.

### Removed

- The empty, unused `SonaCMS/app/save.php`.
- The unused `css/menu.css` (an old navigation stylesheet nothing loaded).

---

## [3.3] — 20 December 2026

### Added

- **Menus.** Restaurant, café and club menus, kept on a new **Menus** screen
  and placed on pages with the new **Menu** block (whole menu, or one section
  such as Specials). Rendered live like authors: edits show everywhere at once,
  no page re-save. Each menu has an optional intro and footer, one or two
  labelled price columns (e.g. M / NM), sections with an optional note and
  section price, and items with description, an "extra" line for add-ons,
  prices, dietary tags, an optional photo, an **Available until** date that
  hides the item automatically, and a **Sold out** switch. Two columns on
  desktop, one on a phone. Includes a tag key and schema.org `Menu` data for
  search engines. Stored as JSON in `assets/content/menus/`, photos in
  `assets/images/menus/`.
- **Menus role.** A third, fixed user role for kitchen staff: the Menus screen
  and nothing else, enforced centrally in `auth.php` for every admin screen
  and endpoint. Chosen when adding a user on the Users screen, which now shows
  each user's role.
- **Undo last save** and **two-people-at-once protection** on the Menus screen.
- **Optional features switch.** `'features' => ['menus' => true]` in
  `config.php` turns Menus on. It is **off unless switched on**, so sites that
  don't need it never see it: no Menus link, Menu block or Menus role, Menu
  blocks render nothing and Menus logins are refused. Data is kept. Future
  optional features use the same switch.
- **Print / Save as PDF** button under each menu: prints just that menu on A4,
  two columns, no photos, "Sold out" ignored, with a "last updated · printed"
  line, so the club's menu designer always works from the current menu.
- **Hide from search engines** tick box for any page: left out of
  `sitemap.xml` and given a `noindex` tag. For test and private pages.
- Optional `menu_currency` / `menu_currency_code` config settings.
- **Columns: up to five.** The Columns block now offers 2, 3, 4 or 5 columns
  (it was 2 or 3). Four and five sit evenly across on desktop, drop to three on
  narrower screens and stack on phones. Going down a column count warns before
  deleting a column that has content. Existing pages are unchanged.

### Fixed

- **`index.php` (site root) on GitHub was missing the 3.2 changes** listed
  above (the "//about" and /home URL fixes and the `track.js` line). Now
  included.
- **The login screen is now phone-sized** (it was missing the mobile viewport
  tag, so phones showed it zoomed out).
- Menus screen: a "Remove photo" button no longer shows on items without a
  photo, and text boxes grow to fit long descriptions.
- **Sideways phone photos.** Images uploaded from a phone in portrait could
  come out sideways once resized, because the "this way up" tag was ignored.
  Uploads are now turned upright (page images and menu photos). Image resizing
  moved to `SonaCMS/app/image-tools.php`, shared by both.

---

## [3.2] — 11 December 2026

### Added

- **Click labels on every link (`data-track`).** Links that SonaCMS outputs now
  carry a plain-English label saying what was clicked, built automatically from
  text the editor already typed. Nothing new to fill in:
  - Button: `Book now Button Click`
  - Card: `Seaview Cottage Card Click`
  - Pricing card: `Full Member Pricing Click`
  - Social icons: `Facebook Social Click`
  - Download: `Membership Form.pdf Download`
  - PDF "open the file" link: `Menu.pdf PDF Open`
  - Linked image: `{caption or file name} Image Click`
  - Author tile: `{author} Author Click`
  - Blog list card: `{post title} Blog Click`
  - Links typed in text: `{link text} Link Click`, or `File Click` for the
    link-to-file tool

  Text links in existing pages get labels too, with no re-save needed. Labels
  are capped at 100 characters (Google Analytics' limit), trimming the name, not
  the block type. A link that already has its own `data-track` keeps it.
  Deliberately unlabelled: the navigation menu, feature tiles, lightbox and
  gallery images, blog Newer/Older links, and anything inside an Embed block.

  The label is just an HTML attribute, so any analytics tool can read it. On a
  site with no analytics it does nothing.
- **Google Analytics bridge (`js/track.js`).** On sites running Google
  Analytics 4, each labelled click is sent to GA as a `track_click` event with
  `link_label` (the label) and `link_url` (where it goes). This also counts
  clicks GA misses on its own, such as phone (`tel:`) and email links. Without
  GA on the page it does nothing and logs no errors. To use it, add GA's own tag
  and then the bridge to your site's `<head>`:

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

  Replace `G-XXXXXXXXXX` with your Measurement ID. To see the labels in GA's
  reports, register `link_label` once as an event-scoped custom dimension in GA
  admin (Admin → Custom definitions).
- **Social icons block.** Round Facebook and Instagram icons linking to your
  pages, aligned left, centre or right. Only `http(s)` links are output; they
  open in a new tab with an accessible label.
- **Button alignment.** Buttons can now be aligned centre or right as well as
  left.
- **Block links in forms.** A new optional `form_block_links` setting in
  `config.php` drops any form submission containing a link (`http://`,
  `https://`, `www.`, or HTML/forum link code), checked across every field.
  Email addresses, phone numbers and bare site names like "gmail.com" are still
  allowed. Contact-form spam nearly always carries a link; genuine enquiries
  rarely need one.

### Changed

- **Pinned posts only lead on the blog page itself.** On a blog/news page
  (e.g. `/news`) pinned posts still sit at the top. In feeds shown elsewhere,
  such as "latest 3" on the homepage, posts are in plain date order, so an old
  pinned post no longer takes a homepage slot. This is detected automatically;
  a new optional fifth argument to `renderBlogList()` forces it either way. The
  editor checkbox now reads "Pin to top of the blog page".

### Fixed

- The 2.6 entry below listed an "optional CAPTCHA hook". It was planned but
  never shipped, and that line has been corrected. Form Guard's token, rate
  limit, honeypot, blocklist and link blocking are the protections SonaCMS has.

### Upgrade notes

Replace `SonaCMS/app/` and `SonaCMS/vendor/` together, as always (new file:
`SonaCMS/vendor/social-tool.js`), plus `inc/formHandler.php`. Add the new
`js/track.js`. Add the social icon and button alignment styles to your frontend
`css/styles.css`: if you haven't customised it, replace it; if you have, copy
those rules from the new file into yours.

No config changes are required. Optionally add to `config.php`:

```php
'form_block_links' => true,   // drop form submissions containing links
```

The Google Analytics bridge is only needed on sites that run GA; see above for
the two lines to add to your `<head>`.

---

## [3.1] — 11 December 2026

### Added

- **Card block.** A new general-purpose card for the page editor: a picture,
  a title, a description and an optional button. Built for accommodation
  listings, but generic enough for services, team members, products or events.
  - Add a link and the **whole card** is clickable; the button is a cue inside
    that one link. Without a link the card is plain, with no button.
  - Pictures are cropped to a fixed 4:3 shape and buttons sit at the bottom, so
    a row of cards in a Columns block lines up even when the photos and
    descriptions differ.
  - Colours: the title and button use the site defaults, set once in CSS with
    `--cms-card-title` and `--cms-card-button`. Any card can override either
    one with a colour picker in the editor.
  - Available to editors as well as the manager. Text is escaped, links are
    limited to site paths, `http(s)`, `mailto:` and `tel:`, and pictures are
    stored site-relative so cards survive a domain move.

### Upgrade notes

Replace `SonaCMS/app/` and `SonaCMS/vendor/` together, as always (new file:
`SonaCMS/vendor/card-tool.js`). Add the card styles to your frontend
`css/styles.css`: if you haven't customised it, replace it; if you have, copy
the block that starts with `/* Card (custom CardTool)` from the new file into
yours. No config changes required.

---

## [3.0] — 12 October 2026

SonaCMS is now free and open source under the MIT License. Use it for
anything, commercial sites included. There is nothing to buy and nothing to
register.

### Changed

- **License: MIT.** SonaCMS and all its plugins and modules are released under
  the MIT License (see `LICENSE`). The previous commercial license
  (`LICENSE.md`) and its $49 / $199 tiers are retired. Copies downloaded under
  the earlier terms stay under those terms; every release from 3.0 on is MIT.
- **The admin license notice is gone.** No more evaluation banner on the
  dashboard.
- **Footer credit, not a licensing notice.** `licenseFooterText()` now returns
  a plain "Powered by SonaCMS" credit. The function keeps its name so custom
  footers that call it keep working. The default frontend footer
  (`inc/footer.php`) shows the credit; it's optional, and deleting the line is
  fine.
- **`licensed` and `licensee_name` are no longer used** and have been removed
  from `config-sample.php`. If they're still in your `config.php` they are
  simply ignored.
- `THIRD-PARTY-LICENCES.md` is now `THIRD-PARTY-LICENSES.md` and lists every
  component SonaCMS uses, with its license and version.

### Added

- **Pinned blog posts.** A "Pin to top of blog lists" checkbox under "Show
  publish date" keeps a post at the top of its blog/news list — on both the
  homepage feed and the full index. Pinned posts sort newest-first among
  themselves, followed by the rest in date order.
- **Form blocklist.** An optional `form_blocklist` array in `config.php` drops
  any form submission containing a listed term (case-insensitive, checked
  across every field). Useful against a spam campaign with a stable give-away
  value; it works regardless of the sender's IP, so it catches distributed
  floods the rate limit can't.
- PHPMailer's own license file (LGPL-2.1) now ships in
  `SonaCMS/vendor/PHPMailer/LICENSE`, as its license requires.

### Fixed

- **Fresh installs crashed on the homepage.** The sample `home.json` stored its
  content in a form the page renderer couldn't read, so a brand-new install
  showed a server error until the homepage was re-saved. The sample is fixed,
  and `renderContent()` now accepts either form rather than failing.
- **`assets/content/.htaccess` had a stray closing tag** in the repository copy,
  which some Apache configurations reject. Corrected.
- **Upload folders now ship their hardening `.htaccess` files**
  (`assets/files/` and `assets/images/uploads/`), which stop the server from
  ever executing an uploaded file. These were documented but missing from the
  package.
- The `form_protection` comment in `config-sample.php` now reflects that forms
  added with the editor's Form block receive the token automatically.

### Upgrade notes

Replace `SonaCMS/app/` and `SonaCMS/vendor/` together, as always, plus
`inc/formHandler.php`. Delete `LICENSE.md` and `THIRD-PARTY-LICENCES.md`, and
add `LICENSE` and `THIRD-PARTY-LICENSES.md`. If `assets/files/.htaccess` or
`assets/images/uploads/.htaccess` is missing on your site, add them from the
package.

No config changes are required. Your own `inc/footer.php` is untouched by
upgrades: on a site that was set to `'licensed' => false` it will now show the
"Powered by SonaCMS" credit instead of the evaluation notice; on a site set to
`'licensed' => true` it shows nothing, as before. Use the new
`inc/footer.php` if you'd like the credit shown everywhere, or remove it.

---

## [2.6.1] — 26 August 2026

### Fixed

- **Form Guard: fast and mobile submissions could be dropped.** The 2.6 token
  was minted client-side and fetched over the network after page load, which
  left a race: a quick submit — common with browser autofill, and routine on
  slower mobile connections — could post before the token arrived and be
  rejected as tokenless. The token is now injected **server-side**, printed
  into the form's HTML before it reaches the browser, so there is no JavaScript
  and no fetch to lose the race to. Genuine submissions are no longer dropped;
  bots that POST without loading the form still carry no token and are still
  rejected. Any form posting to the handler is protected automatically — form
  templates need no changes.

### Upgrade notes

Replace `SonaCMS/app/functions.php`. The JS token route is retired: delete
`inc/form-token.php` and `inc/form-guard.js`, and remove the
`<script src="/inc/form-guard.js">` tag from your template. No config changes,
no form-template changes — `form_protection` stays as you have it. `formHandler.php`
and `inc/form-guard.php` are unchanged from 2.6.

---

## [2.6] — 26 August 2026

### Added

- **Form Guard — portable form spam protection.** SonaCMS forms now defend
  against bots that POST directly to the handler without ever loading the page —
  the pattern the honeypot alone can't catch (it shows up as spam that never
  appears in client-side analytics). The defence is a signed HMAC token with a
  built-in time-trap: no page load means no valid token, so the submission is
  dropped before any mail is sent. Entirely self-contained PHP — no external
  service, no account, no CAPTCHA in the visitor's way — so it works on any PHP
  host. New files: `inc/form-guard.php` (shared library), plus `inc/form-token.php`
  and `inc/form-guard.js` for sites whose forms are served as static HTML. The
  signing key uses an optional `form_secret` in `config.php`, or self-derives
  from existing config when absent, so existing sites gain protection with no
  config edits.
- **Per-IP rate limiting** on form submissions — a self-pruning flat-file store
  (no database) that blunts sustained, high-volume attacks. Always on; the limit
  is generous enough that a genuine visitor never trips it.

### Fixed

- **Garbled characters in form emails sent over SMTP.** The SMTP path did not
  set a character set, so PHPMailer defaulted to ISO-8859-1 and mangled any
  non-ASCII input (accents, macrons, the Hawaiian ʻokina, and so on) into
  mojibake. Form emails now send as UTF-8.

### Upgrade notes

Replace `inc/formHandler.php` and add `inc/form-guard.php`. Token verification
is gated behind a new `form_protection` flag in `config.php` (default off), so
updating the handler alone changes nothing for existing forms — the rate limit,
honeypot, and UTF-8 fix are active immediately. To turn on token protection:
wire the token into your forms (server-side with `sona_form_token_field($config)`,
or add `inc/form-token.php` + `inc/form-guard.js` and one `<script>` tag for
static-HTML forms), submit a test, then set `'form_protection' => true`. Confirm
the hidden `form_token` field renders in the form before enabling the flag,
otherwise genuine submissions will be dropped too. The rate-limit store writes
to `assets/formguard/` (auto-created, web-denied); on hosts where that isn't
writable it falls back to the system temp directory.

---

## [2.5] — 26 August 2026

### Changed

- **Backups no longer include `config.php`.** The one-click backup now
  deliberately excludes `config.php` from the zip. That file holds the only
  plaintext secrets in a SonaCMS site — the admin hash, SMTP credentials, and
  any payment/API keys — so keeping it out means a backup can be stored offsite,
  emailed, or handed to a developer without carrying live access to anything.
  The bundled `config-sample.php` and the in-zip `HANDOVER.txt` now walk through
  rebuilding `config.php` on restore: rename the sample, fill in site URL,
  timezone, a fresh admin password hash, and the credentials from your own
  records. A restored site can't be logged into until that one-time step is
  done — which is the intended behaviour.

### Added

- **Dev-site password guide.** A new standalone `DEV-SITE-PASSWORD.md` ships in
  the package — a plain-English, client-ready walkthrough for putting an entire
  development site behind a single password via HTTP Basic Auth in the root
  `.htaccess`. Covers backing up the existing `.htaccess`, creating the
  `.htpasswd` file with or without shell access, finding the correct absolute
  path, and testing. Separate from the SonaCMS admin login; Apache-focused with
  an nginx note.

### Upgrade notes

Replace `SonaCMS/app/backup.php`. No config changes required. Note the changed
restore flow: keep your SMTP and payment/API credentials somewhere safe outside
the backup (a password manager or your disaster-recovery records), because they
are intentionally no longer in the archive. `DEV-SITE-PASSWORD.md` is a new
documentation file — add it to the package root; no code depends on it.

---

## [2.4] — 8 August 2026

### Added

- **One-click site backup.** A new manager-only Backup screen downloads a
  complete copy of the entire site as a single zip — pages, uploads, settings,
  and the CMS itself. Because SonaCMS has no database, that download is
  everything needed to restore: unzip it onto any PHP host and the site is back.
  A plain-English `HANDOVER.txt` is included in the zip so any developer can
  restore it, with or without you — no lock-in.

  The backup is built to a temporary file and streamed, so it works reliably on
  large sites (galleries, PDFs) rather than timing out. It's restricted to the
  manager and requires a valid session — the archive contains configuration and
  account data, so it's never reachable without logging in.

### Upgrade notes

Add `SonaCMS/app/backup.php`, and replace `SonaCMS/app/admin.php` (adds the
Backup link) and `SonaCMS/app/css/styles.css`. Requires PHP's Zip extension
(`ZipArchive`) — standard on almost all hosts; if it's missing, the backup
screen says so clearly. No config changes required.

---

## [2.3] — 4 August 2026

### Added

- **Inline PDF block.** A new block displays a PDF directly in the page, using
  the browser's built-in viewer (page thumbnails, zoom, download, print — all
  supplied by the browser). Upload a PDF or paste a link, set an optional
  height, and it renders in place. On devices that don't support inline PDFs
  (many mobile browsers), it falls back gracefully to a tidy "open the PDF"
  link rather than a blank frame. Available to all editors.

### Upgrade notes

Add `SonaCMS/vendor/pdf-tool.js`, and replace `SonaCMS/app/editor.php`,
`SonaCMS/app/functions.php`, and both stylesheets (`css/styles.css` and
`SonaCMS/app/css/styles.css`). No config changes required.

---

## [2.2] — 4 August 2026

### Added

- **A gentle licensing note in the admin.** When SonaCMS is running unlicensed
  (`'licensed' => false`), a soft notice now appears at the top of the admin
  dashboard, explaining the free evaluation/education/not-for-profit terms and
  how to license it for commercial use. It's non-blocking — just a reminder —
  and disappears entirely once `'licensed' => true`. Education and not-for-profit
  users can get in touch to have it cleared.

### Changed

- Licensing wording is now consistent across the admin, footer, and
  `config-sample.php`, and explains that a license supports ongoing development
  and includes direct developer support.

### Upgrade notes

Replace `SonaCMS/app/admin.php` and `SonaCMS/app/css/styles.css`, and update
`config-sample.php`. No config changes required — the notice keys off your
existing `'licensed'` setting.

---

## [2.1] — 28 July 2026

### Added

**Embed code block (manager only)**
A new block lets the site manager paste a third-party widget snippet — a
Booking.com property widget, a reservation or signup widget, and so on — which
then renders on the page. Because it outputs raw code, it's restricted to the
manager: editors can't add or change it, enforced on the server (not just
hidden in the interface). This is the general way to embed any provider without
a bespoke block for each.

**Branded admin**
The SonaCMS logo now appears on the login screen and top-left of every admin
screen (and links back to the dashboard).

**Site timezone**
A new `timezone` config value sets the timezone used for all dates (activity
log, publish dates, etc.), so times show in the site's local zone rather than
the server's. Defaults to `UTC` if not set.

### Security

- **The data folder is now locked down.** SonaCMS ships a `.htaccess` in
  `assets/content/` denying all direct web access, so the accounts file
  (`users.json`, which holds password hashes), the activity log, and page data
  can't be requested from a browser. After upgrading, confirm a request to
  `/assets/content/users.json` returns 403. On nginx, add the equivalent
  location block (see INSTALL). Images and downloads in `assets/images` and
  `assets/files` stay public.

### Changed

- `functions.php` is now self-guarding (like `paths.php`), so both are safe to
  include more than once per request.

### Upgrade notes

Replace `SonaCMS/app/` and `SonaCMS/vendor/` together, plus the SonaCMS
`index.php` (login) and both stylesheets. Add the new `.htaccess` to
`assets/content/`, and add `'timezone' => 'Your/Zone'` to your `config.php`
(e.g. `Australia/Sydney`). The logo lives at `SonaCMS/app/images/SonaCMS.svg` —
include it in your deploy.

---

## [2.0] — 27 July 2026

The big one: SonaCMS goes multi-user. Until now a site had a single shared
login. 2.0 makes SonaCMS something you can hand to a team — with per-user
accountability — while keeping the flat-file, no-database simplicity that's the
whole point.

### Added

**Multi-user accounts**
- The **site manager** is the account in `config.php` (your `admin_email` /
  `admin_password_hash`). It's the super-user and a "break-glass" account — it
  always works and can't be locked out or deleted through the app. One manager
  per site.
- **Editors** are added through a new manager-only **Users** screen (name,
  email, password). They can log in and edit pages, authors and files, but
  can't manage users or view the activity log. Passwords are hashed
  (`password_hash`), stored in `assets/content/users.json`.
- Remove an editor and their access is gone immediately — no shared password to
  change for everyone else.

**Activity log**
A manager-only **Activity** screen records who created, updated, or deleted
which page, and when. Flat-file (`assets/content/activity.log`), newest-first.

**Concurrent-edit warning**
If you open a page a colleague opened in the last few minutes, the editor shows
a gentle advisory ("⚠️ Jane opened this page 3 minutes ago…"). It never blocks
you — it just helps avoid two people unknowingly overwriting each other.

### Changed

- The admin login is unchanged for existing sites: your `config.php` manager
  account keeps working exactly as before, now as the "manager" role.
- `paths.php` is now self-guarding (safe to include more than once per request).

### Upgrade notes

This is a drop-in upgrade — **no config changes required**. Your existing
`admin_email` / `admin_password_hash` becomes the manager account automatically.

Replace `SonaCMS/app/` and `SonaCMS/vendor/` together, the SonaCMS `index.php`
(login), and both stylesheets (`css/styles.css` and `SonaCMS/app/css/styles.css`).
New core files this release: `users.php`, `activity.php`, `edit-markers.php`,
`users-admin.php`, `activity-log.php` (all in `app/`). The `users.json`,
`activity.log`, and `edit-markers/` are created automatically under
`assets/content/` on first use — make sure that folder is writable (it already
is if pages save).

---

## [1.9] — 26 July 2026

### Added

**Link text to a file (inline tool)**
A new inline toolbar button lets you select text in a paragraph and link it to
a PDF (or other document) — either uploading a new file or pasting a URL. The
link opens the file in the browser (it doesn't force a download), which
complements the Download block's "save the file" behaviour. Ideal for
"see our [scorecard]" style links.

**Four image sizes**
The image block's size options are now Small, Medium, Large, and Very Large
(replacing the previous three), giving finer control over how prominently an
image sits in the content. Existing images are unaffected.

### Fixed

- **Navigation:** a parent page whose children are all hidden from the menu no
  longer renders an empty dropdown (previously showed as a thin sliver on
  hover, with a stray caret). The menu now counts only visible children.
- **Slugs & filenames:** page slugs and filenames are now cleaned automatically
  on save — lowercased, spaces converted to hyphens, and other characters
  stripped — so "About Us" becomes "about-us" without an error. This keeps URLs
  consistent and avoids case-sensitivity issues on Linux servers.

### Upgrade notes

Upgrade `SonaCMS/app/` and `SonaCMS/vendor/` together as a pair (new inline tool
`filelink-tool.js` is in `vendor/`). Also replace your frontend `css/styles.css`
and the admin `SonaCMS/app/css/styles.css`. If you've customised `inc/nav.php`,
apply the navigation fix to your copy rather than overwriting it. Your
`config.php` and customisations in `/inc/`, `/css/`, `/forms/` are never touched
by an upgrade.

---

## [1.8] — 24 July 2026

### Added

**Feature tiles**
A new Tile block: a card with a coloured icon circle, heading, text, and a
coloured accent bar — chosen from a curated icon set with per-tile circle and
accent colours. The whole tile can link to a URL. Drop several into a Columns
block for a row of feature tiles.

**Pricing cards**
A new Pricing Card block for membership/pricing plans: a coloured header bar,
an optional diagonal corner ribbon ("Popular" etc.), a prominent price, a
checkmark feature list (add/remove), a call-to-action button, and a coloured
accent bar. Place two per row in a Columns block; stack two rows for four
plans. Header, ribbon, and accent colours are all configurable.

**Google Map block**
Embed a Google Map by pasting the "Embed a map" link (Share → Embed a map →
Copy HTML). The editor validates the link and warns clearly if a plain share
link is used instead (which Google blocks from embedding).

**Facebook feed block**
Embed a Facebook Page feed by pasting your page URL. (Note: the Facebook plugin
loads Meta's SDK and may change over time — that's outside the site's control.)

**Full-width coloured sections**
Coloured sections now span the full width of the browser window, with their
content still constrained to the site's content width — matching the "full
bleed band" look common on modern sites.

**Multi-column blog listings**
`renderBlogList()` takes an optional fourth argument for the number of columns,
e.g. `renderBlogList('news', 3, false, 3)` for a 3-across homepage feed or
`renderBlogList('news', 10, true, 2)` for a 2-column paginated index. Cards
become vertical (image on top) in multi-column layouts and stack on mobile.

### Changed

- The header block now offers **H1** as a heading level (H2 remains the
  default). Use one H1 per page for good SEO — typically the page's main title.

### Upgrade notes

**Remember to upgrade `SonaCMS/app/` and `SonaCMS/vendor/` together as a pair.**
New editor tools this release: `tile-tool.js`, `pricing-tool.js`, `map-tool.js`,
`facebook-tool.js` (in `vendor/`). Also replace your frontend `css/styles.css`
and the admin `SonaCMS/app/css/styles.css`. Your `config.php` and your
customisations in `/inc/`, `/css/`, `/forms/` are never touched by an upgrade.

---

## [1.7] — 23 July 2026

### Added

**Automatic image resizing on upload**
Large images (from a phone or camera) are now resized down on upload so their
longest edge is at most 1800px, and re-compressed for the web — dramatically
reducing page weight, especially in galleries. Images already within that size
are stored untouched, so previously-optimised images aren't re-compressed (no
quality loss on re-uploads or imports). Requires PHP's GD extension; if GD
isn't available, the original is stored unchanged.

**Image sizing**
Each image now has a Small / Medium / Full size control in the block, so you
can display an image at 25%, 50%, or 100% width. Sizes scale sensibly on
mobile.

**Image alignment**
Each image now has a Left / Centre / Right alignment control in the block.
Combined with a Small or Medium size, you can position an image neatly within
the content (a full-width image fills the column, so alignment applies once an
image is smaller than full width). Both size and alignment preview live in the
editor.

### Changed

- Image size and alignment are set in the image block itself (previously
  alignment used the shared tune). Existing images default to full width,
  left-aligned, so nothing changes until you adjust them.

### Upgrade notes

**From now on, always upgrade the `SonaCMS/app/` and `SonaCMS/vendor/` folders
together as a pair.** Features increasingly span both (PHP in `app/`, editor
tools in `vendor/`), and replacing only one can leave them mismatched. Your
`config.php` and your customisations in `/inc/`, `/css/`, `/forms/` are never
touched by an upgrade.

If upgrading from 1.6:

1. Replace **both** `SonaCMS/app/` and `SonaCMS/vendor/` (adds image resizing,
   sizing and alignment).
2. Replace your frontend `css/styles.css` and the admin
   `SonaCMS/app/css/styles.css`.
3. Confirm PHP's GD extension is enabled for image resizing (`php -m | grep -i
   gd`). Without it, uploads still work — images just aren't resized.

---

## [1.6] — 21 July 2026

### Added

**File manager**
A new "Files" area in the admin lists everything you've uploaded — images
shown as a thumbnail grid, documents in a list — each with a delete button.
Deleting is permanent and does not check whether a file is still in use, so a
clear warning is shown; this keeps the tool simple and lets you remove a file
for any reason (including compliance), even if it's currently used somewhere.

**Automatic image & file de-duplication**
Uploads are now content-addressed: each file is stored under a name derived
from a hash of its contents. Uploading the same image or document again reuses
the existing file instead of saving a duplicate — so reusing a logo or hero
image across many pages no longer fills your uploads folder with copies. No
database or clean-up process needed; it simply never creates the duplicate.

### Changed

- Page **slugs and filenames are now saved in lowercase**, so URLs behave
  consistently on case-sensitive (Linux) servers — no more `/About` and
  `/about` resolving to different pages. Existing pages keep their current
  values until re-saved.

### Upgrade notes

If you're upgrading from 1.5:

1. Replace the files in `SonaCMS/app/` (adds `files.php`, `file-delete.php`;
   updates `upload.php`, `upload-file.php`, `editor.php`, `paths.php`,
   `admin.php`) and the admin `SonaCMS/app/css/styles.css`.
2. No content or config changes are required. De-duplication applies to new
   uploads only; existing files are left as they are.
3. Your `config.php` and customisations in `/inc/`, `/css/`, `/forms/` are
   untouched by upgrades — as always.

---

## [1.5] — 21 July 2026

### Added

**Coloured sections**
New "Section Start" and "Section End" blocks let you wrap a group of blocks in
a coloured background band — ideal for highlighting offers, announcements, or
call-to-action areas. Choose from preset colours (Subtle, Muted, Highlight,
Accent, Dark) that map to CSS classes you can restyle to your brand, or enter a
specific hex colour. Dark sections automatically use light text.

**File downloads**
A new "Download" block lets you upload a document (PDF, Word, Excel,
PowerPoint, or ZIP) and present it as a tidy download button showing the file
name, type, and size. Uploaded documents are stored separately from images
under `assets/files/uploads/`, and both upload areas are protected against
executing scripts.

**Blog / news listings**
A new `renderBlogList()` function outputs a chronological list of posts — where
a "blog" is simply any parent page whose published child pages are the posts.
Each entry shows the social image, title, date, and meta description as an
excerpt, all reusing fields you already fill in. Supports a post limit (e.g. a
"latest 3" feed on the homepage) and optional `?page=N` pagination for a full
index.

**Sample config file**
SonaCMS now ships with `config-sample.php` instead of a ready-made
`config.php`. Rename it to `config.php` on first install. This means an upgrade
can never overwrite your real configuration, and the distributable never
carries anyone's live credentials.

### Fixed

**Contact form submissions silently dropped**
The spam-protection honeypot was a hidden text field, which some browsers'
autofill would populate with a stray value (e.g. a town or email) — causing
genuine submissions to be mistaken for spam and silently discarded. The
honeypot is now a hidden checkbox, which autofill leaves alone, so real
submissions always get through while bots are still caught. If you use a custom
form, update its honeypot field to a checkbox named `contact_time`.

### Upgrade notes

If you're upgrading from 1.4:

1. Replace `index.php`, and the files in `SonaCMS/app/` and `SonaCMS/vendor/`
   (new tools: `section-tool.js`, `download-tool.js`).
2. Replace your frontend `css/styles.css` and the admin `SonaCMS/app/css/styles.css`.
3. For file downloads: create `assets/files/uploads/` (writable by the web
   server) and place the hardening `.htaccess` in `assets/files/`.
4. Update your contact form and `inc/formHandler.php` for the checkbox honeypot
   (see Fixed, above).
5. Your `config.php` and customisations in `/inc/`, `/css/`, `/forms/` are
   untouched by upgrades — as always.

---

## [1.4] — 20 July 2026

### Added

**Photo galleries**
A new Gallery block holds multiple images in one block, shown as a tidy,
responsive grid on the frontend. In the editor you can add several images at
once, give each an optional caption, reorder them, and remove them individually.

**Gallery-aware lightbox**
Clicking any gallery image opens a full-screen lightbox with previous/next
navigation through that gallery — by clicking the arrows or using the keyboard
(left/right to move, Escape to close). Captions display beneath each image.
Standalone lightbox images (from the regular image block) continue to work as
before, now with caption support too. The lightbox remains vanilla JavaScript
with no external library.

**Optional publish date**
Pages now have a "Show publish date on the page" checkbox beneath the Date
field. When enabled, the date displays in a readable long format (e.g.
"20 July 2026") wrapped in a semantic `<time>` element for SEO — ideal for blog
posts and news. Off by default, so ordinary pages stay clean.

### Changed

- The frontend lightbox script (`/js/lightbox.js`) has been upgraded to support
  gallery navigation. If you're upgrading, replace this file.
- `index.php` now calls a `renderPublishDate()` helper above the content. It
  outputs nothing unless a page opts in, and developers can move the call
  anywhere in the template.

### Upgrade notes

If you're upgrading from 1.3:

1. Replace `js/lightbox.js` (now gallery-aware).
2. Replace `index.php`, and the files in `SonaCMS/app/` and `SonaCMS/vendor/`
   (the new gallery tool is `SonaCMS/vendor/gallery-tool.js`).
3. Replace your frontend `css/styles.css` (adds gallery, upgraded lightbox, and
   publish-date styles) and the admin `SonaCMS/app/css/styles.css`.
4. Your customisations in `/inc/`, `/css/`, `/forms/` and `config.php` are
   untouched by upgrades — as always.

---

## [1.3] — 19 July 2026

### Added

**Hero banners**
Pages now have optional Hero Image, Hero Title, and Hero Subtitle fields. When a
hero image is set, it renders as a full-width banner at the top of the page with
the title and subtitle overlaid. Leave the image blank and the page displays as
before, with no banner. The banner is fully responsive and, like everything on
the frontend, styled with plain CSS you can restyle freely (`.site-hero`).

**Clickable and lightbox images**
The image block now offers a per-image choice: a plain image, a clickable link
(opens a URL you specify), or a lightbox (clicking the image enlarges it in a
full-screen overlay on the frontend). Link-mode images include an "Open in new
tab" toggle, so you control whether the link opens in the same tab or a new one.
The lightbox is vanilla JavaScript with no external library.

### Changed

- The image block is now a self-hosted tool rather than a third-party CDN
  package — one less external dependency. Existing images are unaffected and
  continue to display normally.
- The frontend lightbox script now lives in its own file at `/js/lightbox.js`.
- `index.php` is tidier: the SEO `<head>` tags and hero banner are now generated
  by helper functions (`renderPageHead()` and `renderHero()`), leaving the page
  template cleaner and easier to customise.

### Upgrade notes

If you're upgrading from 1.1:

1. Create a `/js/` folder in your web root and upload `js/lightbox.js`.
2. Replace `index.php`, and the files in `SonaCMS/app/` and `SonaCMS/vendor/`
   (the image tool is now `SonaCMS/vendor/image-tool.js`).
3. Replace your frontend `css/styles.css` (adds hero and lightbox styles) and
   the admin `SonaCMS/app/css/styles.css`.
4. Your customisations in `/inc/`, `/css/`, `/forms/` and `config.php` are
   untouched by upgrades — as always.

---

## [1.1] — 11 July 2026

### Added

**Automatic XML sitemap**
SonaCMS now generates an SEO sitemap dynamically from your published pages,
served at `/sitemap.xml`. It builds hierarchical URLs from your page tree,
excludes drafts automatically, and includes `<lastmod>` dates — so it stays
accurate with no manual maintenance. Submit it to Google Search Console and
forget about it.

**Canonical URLs**
Every page now outputs a `<link rel="canonical">` tag built from a new
`site_url` config value. This tells search engines which domain owns your
content, even if the site is reachable through another domain pointing at the
same server — preventing duplicate-content issues and making sure your real
domain gets the credit. Open Graph image URLs and the sitemap use the same
canonical base.

**Code block in the editor**
A new Code block for the page editor, with an optional language label. Preserves
indentation and whitespace exactly, escapes content safely, and renders inside
`<pre><code>` on the frontend. Built for documentation and tutorial pages.

**robots.txt**
Ships with a sensible default: allows crawling of public pages, blocks the
admin and internal directories, and points crawlers at the sitemap.

### Changed

- `.htaccess` now includes a rewrite rule serving `/sitemap.xml` from the
  sitemap generator.
- Font stacks no longer lead with `Helvetica`. On some Linux systems Helvetica
  is aliased to a font with mismapped glyphs, which could render editor menu
  labels as garbled text. Stacks now start with Arial, which resolves correctly
  everywhere.

### Upgrade notes

If you're upgrading from 1.0:

1. Add `site_url` to `SonaCMS/config.php` — your site's canonical address, with
   no trailing slash. For example: `'site_url' => 'https://www.yoursite.com',`
2. Upload the new `sitemap.php` and `robots.txt` to your web root.
3. Add the sitemap rewrite rule to your `.htaccess`, **above** the existing
   `RewriteCond` lines:
   `RewriteRule ^sitemap\.xml$ sitemap.php [L]`
4. Replace `index.php`, and the files in `SonaCMS/app/` and `SonaCMS/vendor/`.
5. Your customisations in `/inc/`, `/css/`, `/forms/` and `config.php` are
   untouched by upgrades — as always.

---

## [1.0] — 9 July 2026

Initial public release.

A flat-file CMS with no database. Content is stored as JSON files, so there's
nothing to install, nothing to back up, and nothing to pay for month after month.

**Content management**
- Block-based page editor built on Editor.js
- Hierarchical pages with parent/child nesting and clean URLs
- Page ordering and show/hide control for navigation menus
- Draft and published states
- Reusable author tiles, managed separately and inserted anywhere

**Editor blocks**
Text, headings, lists, quotes, images, video embeds, buttons, multi-column
layouts, forms, and author tiles — plus inline emoji and text alignment.

**Forms**
Drop any PHP form file into `/forms/` and it appears in the editor automatically.
A generic handler emails submissions to you, with honeypot spam protection and
automatic switching between PHP `mail()` and SMTP (e.g. SMTP2GO).

**SEO and sharing**
Per-page meta descriptions and keywords, plus per-page social share images for
link previews on X, Facebook, LinkedIn and elsewhere.

**Built to be restyled**
The frontend ships deliberately unstyled. Everything a developer touches —
navigation, footer, 404 page, form handling, and all CSS — lives outside the
CMS core and survives upgrades.