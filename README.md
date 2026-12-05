# List of Sites (WordPress plugin)

Displays a list of websites as Bootstrap cards using a shortcode. The list is read from a JSON endpoint, usually the `/sites/` endpoint of the **IIUM 2021** theme on a multisite network.

| | |
|---|---|
| Version | 0.2.1 |
| Requires WordPress | 6.5+ (tested up to 7.1) |
| Requires PHP | 7.4+ (PHP 8.4 is the default and recommended version) |
| Author | Adis Nabawi, Azizan ([LinkedIn](https://www.linkedin.com/in/adisazizan/)) |
| License | GPL-2.0-or-later |

## Installation

1. Zip the `list-of-sites` folder (exclude `.git`), or copy it to `wp-content/plugins/`.
2. Go to **Plugins → Add New → Upload Plugin**, upload the zip, then click **Activate**.

Activation creates the table `{prefix}iium_site_list_url`. Sites upgrading from 0.1 are migrated automatically the next time an admin page loads.

## Usage

1. Open **List Sites** in the admin sidebar. Administrators only (`manage_options`).
2. Enter an API URL and click **Save**, e.g.

   ```
   https://www.iium.edu.my/wp-json/iium-wp-theme/v1/sites/
   ```

3. Copy the generated shortcode and paste it into any page or post:

   ```
   [iium_list_of_sites id=1]
   ```

### Expected JSON format

An array of objects. The **first item (index 0) is skipped**, because it is the main network site.

```json
[
  { "name": "Main site", "url": "https://www.iium.edu.my", "description": "", "last_updated": "2026-01-01 00:00:00" },
  { "name": "Kulliyyah of ICT", "url": "https://kict.iium.edu.my", "description": "…", "last_updated": "2026-01-02 08:00:00" }
]
```

The cards use Bootstrap 4 classes (`row`, `col-md-4`, `card`, `btn`). The IIUM 2021 theme already loads Bootstrap. With other themes, load Bootstrap yourself or style `.iium-list-of-sites` manually.

## Caching

Remote responses are cached for **15 minutes** with transients. Deleting a URL clears its cache. To refresh one sooner, delete the URL and add it again, or clear transients.

## Security

- Adding and deleting URLs goes through `admin-post.php` with nonces and capability checks, which protects against CSRF.
- URLs are validated (`http`/`https` only). They are fetched with `wp_safe_remote_get()`, which blocks requests to local or private network addresses (SSRF).
- Every value from the remote JSON is escaped before output, so a compromised source site cannot inject scripts.
- Admin assets load only on the plugin's own page. Front-end CSS loads only when the shortcode is used.
- Deleting the plugin (not just deactivating it) removes its table, option and cache (`uninstall.php`).

## Changelog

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
