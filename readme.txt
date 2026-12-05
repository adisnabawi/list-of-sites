=== List of Sites ===
Contributors: adisnabawi
Tags: multisite, sites, shortcode, directory, list
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display a list of sites from a JSON endpoint (e.g. a multisite network) using a shortcode.

== Description ==

Add one or more JSON API URLs under **List Sites** in the admin. Each URL gets a shortcode, for example `[iium_list_of_sites id=1]`, which renders the sites as Bootstrap cards with a name, description, link and last-updated date.

Designed to work with the `/wp-json/iium-wp-theme/v1/sites/` endpoint of the IIUM 2021 theme.

== Installation ==

1. Upload the `list-of-sites` folder to `/wp-content/plugins/`, or upload the zip under Plugins > Add New.
2. Activate the plugin.
3. Go to **List Sites**, add an API URL and copy the generated shortcode into a page.

== Frequently Asked Questions ==

= Why is the first site missing? =

Index 0 of the JSON array is treated as the main network site and is skipped on purpose.

= How often is the list refreshed? =

Responses are cached for 15 minutes.

== Changelog ==

= 0.2.1 =
* Compatibility: declared tested up to WordPress 7.1, with PHP 8.4 as the default runtime (minimum 7.4). Requires WordPress 6.5 or newer.
* Hardened request input handling for PHP 8 strict types. The admin script is now deferred.

= 0.2.0 =
* Security hardening: nonces, escaping, SSRF-safe requests and URL validation.
* The table is created on activation. Added caching and uninstall cleanup.

= 0.1 =
* Initial release.
