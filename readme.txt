=== WP Texyla ===
Contributors: krteczek
Tags: texy, editor, markup, typography, czech
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.4
Requires Plugins: wp-texy
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Texyla editor for WP Texy!: toolbar and AJAX preview for Texy! content in WordPress.

== Description ==

WP Texyla adds the Texyla editor to the WordPress post editor for content handled by WP Texy!. When comments are enabled in WP Texy!, the editor also appears in the comment form, including for guests, with a guest-policy preview, a rate limit and the guest source length limit.

WP Texy! provides the engine and the security policy. Texyla provides the editor and the preview. WP Texyla only connects them.

The editor configuration is built on the server from the post policy narrowed by the current user. The preview runs through admin-ajax.php and the unchanged Texyla endpoint; client-supplied preview configuration is discarded and replaced by the server configuration. The preview request limit is 80 KiB for the whole body, the same as in standalone Texyla; it keeps Texy memory use under the common 128M limit. Longer posts can still be saved, the preview of text over roughly 75 KB returns a 413 error.

Requires the WP Texy! plugin.

== Third-party software ==

Texyla
Version: synced runtime, see texyla/MANIFEST.json for the source commit
License: MIT, see texyla/LICENSE
Attributions: see texyla/NOTICE

Texy! is provided by the WP Texy! plugin and is not bundled with WP Texyla.

== Changelog ==

= 0.1.3 =
* Changed: the preview request limit drops from 160 KiB to 80 KiB, the same as in standalone Texyla; dense Texy markup costs roughly 1 MB of memory per 1 KB of input, so the old cap could kill a worker under the common 128M limit. Longer posts can still be saved; the preview of text over roughly 75 KB returns a 413 error. The guest comment ceiling of 16384 B is unchanged.
* Added: brand assets (icon and banner, SVG and PNG) included in the plugin ZIP.
* Fixed: the moderator reply editor works even when comments are closed; an invalid rate-limit filter value no longer disables the comment preview rate limit; exceptions in foreign syntax and rate-limit filters no longer break the preview; the preview accepts POST only and GET no longer consumes the rate limit; the rate limit now actually engages with the string counter WordPress returns from the database; the Classic toolbar is hidden only for textareas Texyla actually took over.

= 0.1.2 =
* Fixed: documentation links in the About Texyla dialog point to the live documentation at texyla.krteczek.cz in the editor language instead of a missing local doc/ folder (404).

= 0.1.1 =
* Fixed: the Texyla editor now also covers the admin comment box on the post screen and the moderator reply in the comments list, with the same guest preview and byte limit as the frontend comment form. In the admin the editor stretches to the full box width.

= 0.1.0 =
* Initial release.
