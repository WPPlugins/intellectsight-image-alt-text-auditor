=== IntellectSight Image Alt Text Auditor ===
Contributors: intellectsight
Tags: alt text, accessibility, images, seo, media
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find every image with missing, empty, file-name, generic or over-long alt text, and fix them in one click. No account, no AI credits, no cloud.

== Description ==

Good alt text helps people who use screen readers and helps search engines understand your images. Most sites have hundreds of images with no alt text, or with alt text like `IMG_2041.jpg`.

**IntellectSight Image Alt Text Auditor** scans the images that are actually used in your posts, pages, custom post types and featured images, and tells you exactly which ones need attention and why.

= What it finds =

* **Missing alt** – no alt attribute at all.
* **File name as alt** – `IMG_2041.jpg`, `hero-banner-final_v2`.
* **Generic alt** – “image”, “photo”, “logo”, “screenshot”.
* **“Image of…”** – redundant, because screen readers already announce an image.
* **Too long** – over 125 characters.
* **Empty alt** – listed separately so you can confirm each one really is decorative.

= How it fixes them =

* Each row shows a suggested alt text built from information your site already has: the image title, caption or a cleaned-up file name, falling back to the post title.
* Edit the suggestion, then press **Save**. Or press **Decorative** to save `alt=""`.
* **Apply suggestions to all on this page** fixes a whole page of results at once.
* The fix is written into the post content itself, so it works with the block editor, classic editor and page builders that store plain `<img>` tags. A normal WordPress revision is kept.

= Private by design =

* Runs entirely on your own server.
* No account, no API key, no AI credits, no image limits.
* No data is sent anywhere.

Find the tool under **Media → Alt Text Auditor**.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it.
3. Go to **Media → Alt Text Auditor** and press **Scan my site**.

== Frequently Asked Questions ==

= Does it use AI to write alt text? =

No. Suggestions come from your own image titles, captions, file names and post titles. Suggestions are a starting point; review them before saving, especially for important images.

= Is an empty alt text always wrong? =

No. `alt=""` is the correct way to mark a purely decorative image. That is why empty alts are listed separately and are not counted as problems.

= Does it change my images or files? =

No. It only changes the `alt` attribute in post content and the alt text field of the featured image.

= Does it work with page builders? =

It works with any builder that keeps images as `<img>` tags in the post content. Images stored in builder-specific data are not scanned.

= What happens when I uninstall it? =

The scan results table and options are removed. Your alt text changes stay.

== Screenshots ==

1. The audit list with each problem, a suggested alt text and one-click fixes.
2. Filter by problem, for example every image with missing alt text.
3. Images whose alt text is just a file name.

== Changelog ==

= 1.0.0 =
* Initial release.
