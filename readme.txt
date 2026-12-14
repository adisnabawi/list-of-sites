=== List of Sites ===
Contributors: adisnabawi
Tags: multisite, sites, shortcode, directory, list
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show a polished, customisable directory of sites, with pictures, from a JSON endpoint using a shortcode.

== Description ==

Add one or more JSON API URLs under **List Sites** in the admin. Each URL gets a shortcode, for example `[iium_list_of_sites id=1]`, which renders the sites as responsive cards with a picture, name, address, description, last-updated date and a button.

* Grid or list layout, three card styles, accent colour, corner roundness and picture shape, all with a live preview.
* Pictures from the source, chosen per site from the media library, pasted as an address, a default picture, or coloured initials.
* Your own words: heading, intro, search hint, empty message and date label. Per site: name, description, email and phone (shown as contact chips).
* A modern search box with a clear button and live count, plus sorting and a limit. Every setting can be overridden per shortcode.
* Reads the IIUM 2021 theme `/wp-json/iium-wp-theme/v1/sites/` list and any WordPress REST list of posts or pages (with featured images).

Example for the IIUM divisions directory: add `https://division.iium.edu.my/wp-json/wp/v2/posts?per_page=100&_embed=wp:featuredmedia` and use `[iium_list_of_sites id=1 fit="contain" ratio="3:2" description="no" search="yes" orderby="name"]`.

== Installation ==

1. Upload the `list-of-sites` folder to `/wp-content/plugins/`, or upload the zip under Plugins > Add New.
2. Activate the plugin.
3. Go to **List Sites**, add an API URL and copy the generated shortcode into a page.

== Frequently Asked Questions ==

= Why is the first site missing? =

For the IIUM theme list, index 0 is the main network site and is skipped on purpose (switch this off under Appearance). WordPress REST lists are never skipped.

= How often is the list refreshed? =

Responses are cached for 15 minutes.

== Changelog ==

= 0.3.0 =
* Security: automated checks on GitHub (PHP lint, WordPress security and PHP compatibility scans, secrets check).
* Descriptions: show all, only the ones you write per site, or none.
* Site details per site (picture, name, description, contact), editable texts and a redesigned search bar.
* New standalone design (grid and list, no Bootstrap needed), pictures, Appearance settings with live preview, per-shortcode overrides, search, sorting and limit.
* Reads standard WordPress REST posts and pages with featured images.
* Security hardening: response size and item limits, source validation, validated image attachments, allow-listed settings.
* New admin tabs and a plugin icon.

= 0.2.1 =
* Compatibility: declared tested up to WordPress 7.1, with PHP 8.4 as the default runtime (minimum 7.4). Requires WordPress 6.5 or newer.
* Hardened request input handling for PHP 8 strict types. The admin script is now deferred.

= 0.2.0 =
* Security hardening: nonces, escaping, SSRF-safe requests and URL validation.
* The table is created on activation. Added caching and uninstall cleanup.

= 0.1 =
* Initial release.
