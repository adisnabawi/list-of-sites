# <img src="docs/screenshots/icon.png" alt="" width="40" align="center"> List of Sites

[![Security](https://github.com/adisnabawi/list-of-sites/actions/workflows/security.yml/badge.svg?branch=main)](https://github.com/adisnabawi/list-of-sites/actions/workflows/security.yml)
![PHP 7.4 to 8.4](https://img.shields.io/badge/PHP-7.4%20to%208.4-777bb4)
![WordPress 6.5 to 7.1](https://img.shields.io/badge/WordPress-6.5%20to%207.1-21759b)
[![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/gpl-2.0.html)

Show a polished, customisable directory of sites anywhere with a shortcode. Works with a WordPress multisite network, the **IIUM 2021** theme's `/sites/` endpoint, or any WordPress site's posts and pages (featured images are picked up automatically).

![Grid of IIUM divisions](docs/screenshots/front-grid.png)

| | |
|---|---|
| Version | 0.3.0 |
| Requires WordPress | 6.5+ (tested up to 7.1) |
| Requires PHP | 7.4+ (PHP 8.4 is the default and recommended version) |
| Author | Adis Nabawi, Azizan ([LinkedIn](https://www.linkedin.com/in/adisazizan/)) |
| License | GPL-2.0-or-later |

## Features

- **Standalone design.** No Bootstrap needed. Responsive grid or list, three card styles, keyboard accessible, respects reduced motion.
- **Pictures.** A picture you choose per site from the media library, a picture address you paste, the picture from the source, a default picture, or coloured initials, in that order.
- **Your own words.** Heading, intro, search hint, empty-results message, date label and button text. Per site you can also set a name, a description and contact details.
- **Contact.** Optional email and phone per site, shown as tidy chips on the card.
- **Customise everything** under **List Sites → Appearance** with a live preview: layout, columns, card style, accent colour, corner roundness, picture shape and fit, what to show, sorting and limit.
- **Per-shortcode overrides.** Every setting can be changed for a single shortcode.
- **Search box** with a clear button, live count and a friendly empty state. It filters the cards instantly and no data leaves the page.
- **Two data formats.** The IIUM theme list and any WordPress REST list.

## Screenshots

### Appearance with live preview

![Appearance tab with live preview](docs/screenshots/admin-appearance.png)

### Sources, shortcodes and a live example

![Sources tab with an example of the list](docs/screenshots/admin-sources.png)

### Site details: picture, words and contact for each site

![Site details tab](docs/screenshots/admin-details.png)

### List layout

![List layout](docs/screenshots/front-list.png)

## Installation

1. Zip the `list-of-sites` folder (exclude `.git`), or copy it to `wp-content/plugins/`.
2. Go to **Plugins → Add New → Upload Plugin**, upload the zip, then click **Activate**.

Activation creates the table `{prefix}iium_site_list_url`. Sites upgrading from an older version are migrated automatically.

## Usage

1. Open **List Sites** in the admin sidebar (administrators only, `manage_options`).
2. On **Sources**, add a JSON address and click **Add source**, then copy its shortcode:

   ```
   [iium_list_of_sites id=1]
   ```

3. Style it on **Appearance**, and give each site a picture, your own words and contact details on **Site details**.

### Example: IIUM divisions directory

[division.iium.edu.my](https://division.iium.edu.my) lists every division as a post with a featured image. Add this source:

```
https://division.iium.edu.my/wp-json/wp/v2/posts?per_page=100&_embed=wp:featuredmedia
```

and use:

```
[iium_list_of_sites id=1 columns="4" fit="contain" ratio="3:2" description="custom" search="yes" orderby="name" intro="Select a division to visit its website." placeholder="Search divisions…"]
```

Those posts reuse placeholder excerpts, so the example uses `description="custom"`: a card shows a description only when you wrote one under **Site details**, and the source's own text stays hidden. Most featured images are the IIUM crest, so `fit="contain"` stops it being cropped. Where a division has its own logo or a photo of its building, add it under **Site details**: choose it from the media library or paste its address, set **Picture fit** to *Photo* (fill the space) or *Logo* (show the whole picture), and add the division's email to show a contact chip. Fit can differ per site, so logos and photos can sit in the same list. A compact variant:

```
[iium_list_of_sites id=1 layout="list" image="no" updated="no" limit="8"]
```

### Shortcode options

| Option | Values | Default (set on Appearance) |
|---|---|---|
| `id` | source number | `1` |
| `layout` | `grid`, `list` | `grid` |
| `columns` | `2`, `3`, `4` | `3` |
| `style` | `elevated`, `outline`, `flat` | `elevated` |
| `accent` | hex colour, e.g. `#0f6e6c` | `#0f6e6c` |
| `radius` | `0`–`32` (px) | `14` |
| `image` | `yes`, `no` | `yes` |
| `ratio` | `16:9`, `3:2`, `4:3`, `1:1` | `16:9` |
| `fit` | `cover`, `contain` | `cover` |
| `host`, `updated`, `button` | `yes`, `no` | `yes` |
| `description` | `yes`, `custom`, `no` | `yes` |
| `button_text` | any text (40 characters) | "Visit site" |
| `new_tab` | `yes`, `no` | `yes` |
| `search` | `yes`, `no` | `no` |
| `contact` | `yes`, `no` | `yes` |
| `heading` | any text (100 characters) | none |
| `intro` | any text (300 characters) | none |
| `placeholder` | search box hint | "Search sites…" |
| `orderby` | `default`, `name`, `updated` | `default` |
| `limit` | number, `0` = all | `0` |
| `class` | extra CSS class | none |

### Supported data

1. **IIUM theme list** (`/wp-json/iium-wp-theme/v1/sites/`): an array of `{ name, url, description, last_updated }`, with an optional `image`, `thumbnail` or `logo`. Item 0 (the main network site) is skipped.
2. **WordPress REST list** (`/wp-json/wp/v2/posts` or `pages`, with `_embed=wp:featuredmedia`): title, link, excerpt, modified date and featured image.

### Custom styling

Styles are CSS variables on `.los` (`--los-accent`, `--los-radius`, …), so a theme can restyle the list without touching the plugin. Add a class with `class="my-list"`.

## Caching

Remote responses are cached for **15 minutes** (a failed request for 1 minute). Use **Refresh** on the Sources tab to clear one source.

## Security

- Every change (add, delete, refresh, save appearance, save pictures) goes through `admin-post.php` with a **capability check and a nonce**. Nothing changes on a GET request.
- Source URLs must be `http(s)`, at most 255 characters, unique, and limited to 50 sources. They are fetched with `wp_safe_remote_get()`, which blocks local and private network addresses (SSRF). Responses are limited to 2 MB, 500 items and a JSON depth of 16.
- Everything from the remote JSON is untrusted: text is stripped of tags and escaped, links and pictures must be `http(s)` (so `javascript:` and `data:` URLs are dropped), and picture URLs are sent with `referrerpolicy="no-referrer"`.
- All settings are validated against allow-lists and clamped. The accent colour must be a hex colour, so no CSS can be injected.
- Pictures you choose are verified to be real image attachments you can read. Picture addresses must be `http(s)`. Names, descriptions, emails and phone numbers are validated and length-limited. SQL uses prepared statements.
- External links open with `rel="noopener noreferrer"`. The remote request sends a generic user agent and does not reveal your site address.
- **Automated checks.** The *Security* badge above is a GitHub Action that runs on `main` only (every push, every pull request into `main`, and weekly). It lints all PHP files on PHP 7.4 and 8.4, scans the code with PHP_CodeSniffer using the WordPress security rules (nonces, input validation and sanitising, output escaping, prepared SQL, dangerous PHP functions) and the PHP compatibility rules (`phpcs.xml.dist`), and fails if a secret or environment file is committed. A green badge means those checks pass. It is not a substitute for a manual review.
- Admin assets load only on the plugin's page, and front-end assets only when the shortcode is used. Deleting the plugin removes its table, options and cache (`uninstall.php`).

## Icon

`assets/icon.svg` is the source. `.wordpress-org/icon-128x128.png` and `icon-256x256.png` are for a WordPress.org listing (excluded from the release zip by `.distignore`).

## Changelog

### 0.3.0
- Security: a GitHub Action (main branch only) runs PHP lint, the WordPress security and PHP compatibility scans and a secrets check; the README shows its status badge.
- New division descriptions in the example data, and retaken Sources and Site details screenshots.
- New standalone front-end design (grid and list, three card styles, no Bootstrap needed). The old `.iiumcard` / Bootstrap markup is gone; custom CSS targeting it needs updating.
- Pictures: from the source, per site from the media library, a default picture, or coloured initials.
- New admin: Sources, Appearance (with live preview), Site details and Help tabs; a plugin icon.
- Site details: per site, a picture (media library or address), name, description, email and phone. Contact shows as chips on the card.
- Your own words: heading, intro, search hint, empty message and date label, all editable with live preview.
- A redesigned search bar with a clear button and a live count.
- Descriptions can be shown for all sites, only for the ones you write under Site details, or none (`description="custom"`). The per-site description is now a proper text box.
- Per-site picture fit, so a photo can fill its tile while a logo next to it shows whole.
- Settings with per-shortcode overrides, search box, sorting and limit.
- Reads standard WordPress REST posts and pages (with featured images) as well as the theme list.
- Security: responses limited to 2 MB / 500 items, duplicate and length checks on sources, validated image attachments, allow-listed settings, safe class names, generic user agent, failed fetches cached for a minute.
- Refresh button per source. Uninstall also removes the new options.
- The Sources tab shows an example of the list (your first source, or sample data) using your Appearance settings.
- Cards show the web address with its path (e.g. `division.iium.edu.my/itd`), whole-picture logos sit on a soft background with breathing room, and link styles hold up against theme page styles. Search only matches text that is visible on the cards.

### 0.2.1
- Compatibility: declared tested up to WordPress 7.1, with PHP 8.4 as the default runtime (minimum 7.4). Requires WordPress 6.5 or newer.
- Hardened request input handling for PHP 8 strict types (array input no longer causes a fatal error).
- The admin script is now deferred.

### 0.2.0
- Security: nonces/CSRF protection, escaped output (fixes XSS from remote data and from `REQUEST_URI`), SSRF-safe fetching, URL validation.
- The table is now created on activation instead of on every admin page view.
- Added response caching, admin notices, a clipboard API copy button and delete confirmation.
- Fixed the unclosed `</div` in the shortcode output.
- Renamed the asset handles (`styles`/`script` clashed with other plugins).
- Added `uninstall.php`, `readme.txt` and plugin header requirements.

### 0.1
- Initial release.
