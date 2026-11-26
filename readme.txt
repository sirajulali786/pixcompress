=== PixCompress ===
Contributors: itsolutionspot
Donate link: https://www.itsolutionspot.com
Tags: image-optimization, compress-images, webp, performance, media-library
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compress and optimize JPEG, PNG, and GIF images, and convert them to WebP. URLs stay the same, and originals can be restored.

== Description ==

PixCompress optimizes images in the WordPress media library. It compresses JPEG, PNG, GIF, and WebP pictures, and it can convert images to WebP. Filenames, URLs, and dimensions stay the same, so themes and page builders keep working. Smaller image files help the site load faster. This is an image compressor, not a page-cache or script optimizer.

Lite works as soon as you activate the plugin. No account is required. Lite compresses 25 images on 1 website, and those images can be restored. After 25 images, new compression stops until you add an optional Plus or Unlimited key. Plus covers 3 websites and Unlimited covers 5. Images are still compressed on your server.

= Why it is safe =

* Public URLs never change
* Dimensions stay the same unless you turn on optional resizing
* Animated GIFs and animated WebP are skipped
* If compression does not shrink the file, or the result is invalid, the original is kept
* Originals are backed up privately so any image can be restored
* WebP copies are extra files unless you enable replacement

= Easy admin =

* One-click Compress library from PixCompress → Dashboard
* Image library with search, filters, optimize, re-optimize, and restore
* Quality presets: visually lossless, balanced, smaller files, or custom
* Automatic optimization of new uploads (Settings)
* Media library column and bulk actions
* Optional Plus and Unlimited keys for more images and more websites

= External services =

PixCompress compresses images on your own server with GD or Imagick. Images are never uploaded.

Opening PixCompress → License requests the public plan list from https://licence.itsolutionspot.com/wp-json/pixcompress-license/v1/store . That request sends only a plugin user-agent. No site content, images, or license key are included.

If you paste a license key and click Activate, the plugin sends that key, the account email, and your site URL to https://licence.itsolutionspot.com/wp-json/pixcompress-license/v1/activate . Deactivate sends the key, site URL, and token to the deactivate route. Looking up a paid key sends the account email and site URL to the lookup route.

If a key is already active, opening any PixCompress admin screen may send the key, site URL, and token to the validate route, at most once every 12 hours, to refresh the plan name and expiry. Local compression keeps working either way.

Paid checkout, if you choose it, happens on https://licence.itsolutionspot.com and may use PayPal. Author website: https://www.itsolutionspot.com/ PayPal privacy policy: https://www.paypal.com/privacy

== Installation ==

1. Upload the `pixcompress` folder to `/wp-content/plugins/` or install the zip from Plugins → Add New → Upload Plugin
2. Activate **PixCompress**
3. Open **PixCompress → Dashboard**
4. Click **Compress library**

A license key is not required for the first 25 images.

== Frequently Asked Questions ==

= Can it compress images and convert them to WebP? =

Yes. JPEG, PNG, GIF, and WebP can be compressed in the media library. Settings can also create a WebP copy, or replace the image with WebP when you turn that on. Animated GIF and animated WebP are skipped so motion is kept.

= Will smaller images make the site faster? =

Smaller pictures reduce page weight, which helps pages load faster. PixCompress does not cache pages or minify CSS and JavaScript.

= Will images look worse? =

The default preset is visually lossless (quality 88). PNG compression is lossless. If a file cannot be made smaller without risk, PixCompress keeps the original.

= Will this break my website? =

No. Filenames and URLs stay the same. Layouts that depend on image size stay intact because dimensions are not changed by default.

= Can I undo? =

Yes. Every optimized file can be restored from a private backup, one image at a time or all at once.

= Do I need a license key? =

Not for the first 25 images. Lite compresses 25 images on 1 website with no key. A Plus or Unlimited key is only if you want more images or more websites.

= What data is sent off-site? =

Nothing, unless you open the License screen (public plan list), click Activate or Deactivate, look up a paid key, or already have an active key and open a PixCompress admin screen (plan refresh, at most every 12 hours). Images are never uploaded. Service: https://licence.itsolutionspot.com/wp-json/pixcompress-license/v1/

== Screenshots ==

1. Dashboard: compress images on your server while filenames and URLs stay the same
2. Settings for quality, automation, and WebP
3. Image library with search and status filters

== Changelog ==

= 1.5.0 =
* Keep original JPEG/PNG files by default so the media library does not show unsupported images
* Repair missing images restores files that were converted to WebP
* License requests use the PixCompress license service at licence.itsolutionspot.com
* Admin requests, saved settings, and image records use the pixcompress prefix. Existing licenses, backups, and optimized images are carried over
* An active license is rechecked at most every 12 hours, and only while a PixCompress admin screen is open

= 1.4.9 =
* Library compression keeps running when you open Image Library, Settings, or License

= 1.4.8 =
* Admin CSS enqueued, uploads-only writes, closed output buffer, text domain pixcompress

= 1.4.7 =
* Plugin URI points to the PixCompress page on the author site

= 1.4.6 =
* Plugin header uses Author URI only

= 1.4.5 =
* License cards always show Lite, Unlimited, and Plus

= 1.4.4 =
* Plan labels: Lite, Unlimited, Plus

= 1.4.3 =
* Directory name set to PixCompress

= 1.4.2 =
* Readme and version metadata for the directory listing

= 1.4.1 =
* Updated dashboard labels and color theme

= 1.4.0 =
* Local compression, bulk, folders, and auto-optimize included with the plugin
* Optional author support plans on the License screen
* GPL license file added

= 1.3.1 =
* Show the currently attached plan on the License screen

= 1.3.0 =
* Plugin text domain and prefixes

= 1.0.0 =
* First release with dashboard, library, settings, backups, WebP copies, and bulk compress
