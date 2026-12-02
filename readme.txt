=== Mugvio – Mug Personalizer for WooCommerce ===
Contributors: berkayyavuz61
Tags: mug, personalization, product customizer, woocommerce, print on demand
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers design personalized mugs with live preview, photos and text. Print-ready files for every order.

== Description ==

Mugvio lets your customers design personalized mugs with a live preview — add names, photos and text, and get a print-ready file with every order.

Upgrade to Pro to let shoppers spin their custom mug in a realistic 3D view.

Mugvio is built only for mugs, so every detail is tuned for them: correct wrap sizes for 11 oz and 15 oz mugs, a preview that follows the curve of the mug, warnings near the handle, and a 300 DPI print file that matches the preview exactly — the preview and the print file are drawn by the same engine.

= Free features =

* **"Design your mug" editor on the product page** — shown in place of the product images (or above Add to cart, full width, or with the `[mugvio_designer]` shortcode). Works with block and classic themes.
* **Live 2D mug preview** that follows the curve of the mug, with Left side / Right side / Full wrap views.
* **Edit right on the mug** — select, drag, resize and rotate text, photos and clipart, with snap guides, keyboard shortcuts, undo/redo and reset.
* **Text** — multiple text layers, fonts shown in their own style, colors, size, alignment, bold/italic, letter spacing, curved text and character limits with a counter.
* **Photos** — drag and drop or phone gallery, upload progress, automatic orientation fix, resizing in the browser, shapes (square, rounded, circle, heart) and a print quality indicator (DPI).
* **Clipart** — a categorized starter set (hearts, stars, coffee, cake and more), plus your own PNG clipart (and sanitized SVG for administrators).
* **Mug options** — white, black, colored inside or colored inside & handle; 11 oz and 15 oz. Can be linked to WooCommerce variations.
* **6 templates** — Name mug, Photo mug, Birthday, Mother's Day, Love and Coffee quote.
* **Smart helpers** — safe print area, handle zone and overflow warnings, automatic placement so new items do not cover existing ones, and designs saved on the device.
* **Friendly validation** — required photo or text, with a gentle message that scrolls to the missing field.
* **Cart and checkout** — design thumbnail and readable summary ("Text: Ayşe (Pacifico)") in the classic and block cart and checkout.
* **Orders** — design preview, summary, "Download print file" (transparent 300 DPI PNG in the exact wrap size), "Download original photos" and "Re-create print file" from the saved design.
* **Order emails** — a thumbnail of the designed mug.
* **25 open-licensed fonts** that load only when used, with extended Latin support (Turkish, Polish …) and a Japanese font.
* **Store owner tools** — per-product sizes and print area, allowed fonts and colors, required fields, variation linking, an accent color / corner / light-dark setting, and a quick start guide that creates a sample mug product.
* **Privacy tools** — personal data exporter and eraser, and automatic cleanup of designs that never became an order.
* Accessible (WCAG 2.1 AA), keyboard-friendly and mobile-first, with a bottom sheet on phones and support for reduced motion.

= Pro features =

* **3D mug view** — shoppers spin and zoom a realistic ceramic mug with their design wrapped around it. Devices without 3D support keep the 2D preview.
* Auto-rotating 3D showcase mode.
* "Save image" to download or share the 3D mug.
* 12 extra special-occasion templates (Father's Day, Valentine's Day, Christmas, Graduation, Wedding and more).
* Upload your own fonts.
* Print files as PDF.
* Bulk download of print files for selected orders as one ZIP.

== Installation ==

1. Make sure WooCommerce 8.0 or newer is installed and active.
2. Install Mugvio from Plugins → Add New, or upload the plugin folder to `/wp-content/plugins/`.
3. Activate the plugin.
4. Go to **Mugvio** in the admin menu and follow the quick start guide, or edit a product and tick **Personalized mug** in the **Mugvio** tab.

== Frequently Asked Questions ==

= Does Mugvio work with block themes and the block checkout? =

Yes. The editor works with block and classic themes, and designs are shown in both the classic and the block cart and checkout.

= What file do I get for printing? =

A flat, transparent PNG at 300 DPI in the exact wrap size of the chosen mug (by default 2550 × 1050 px for 11 oz and 2550 × 1200 px for 15 oz; sizes can be changed per product). Preview effects such as shading are never included in the print file.

= What if the print file did not arrive with an order? =

Every order also stores the design itself. Click "Re-create print file" on the order screen and Mugvio draws it again with the same engine.

= Does Mugvio use external services or CDNs? =

The editor, fonts, images and print files all run from your own site; no CDN is used. The only external service is the Freemius SDK used for licensing the optional Pro version: it sends data only if the site administrator explicitly opts in (the opt-in can be skipped). See "Privacy" below.

= Which image types can customers upload? =

JPG, PNG and WEBP. Photos are checked, re-encoded and stored under random file names. SVG uploads are not possible for customers.

= Is the 3D view included in the free version? =

No. The 3D view is part of Mugvio Pro. The free version includes the full 2D live preview and every feature listed under "Free features".

= Can I translate Mugvio? =

Yes. All texts are translatable, including the editor.

== Screenshots ==

1. Live mug preview on the product page: names, photos and clipart appear on the mug instantly and follow its curve.
2. 3D mug view (Pro): shoppers spin and zoom their mug and see it from every angle.
3. Mobile-first editor with a bottom sheet, large touch targets and the preview always in view.
4. Photos with shapes such as a heart, and a print quality indicator in DPI.
5. 25 open-licensed fonts shown in their own style, with colors, curved text and letter spacing.
6. Ready-made templates: Name mug, Photo mug, Birthday, Mother's Day, Love and Coffee quote.
7. Order screen: design preview, readable summary, and one-click print file and original photo downloads.
8. Settings: accent color, corners, light or dark panel, editor position and a quick start guide.

== Changelog ==

= 1.0.2 =
* New: quick links to rate Mugvio, request a feature or get help (settings page and Plugins screen). They open the plugin's WordPress.org pages; the settings card can be dismissed.

= 1.0.1 =
* Full plugin name: "Mugvio – Mug Personalizer for WooCommerce".
* Tested up to WordPress 7.2.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Adds links to rate Mugvio and request features.

= 1.0.1 =
Display name update only; no functional changes.

= 1.0.0 =
Initial release.

== Third-party libraries ==

* Freemius WordPress SDK — GPLv3 — https://github.com/Freemius/wordpress-sdk
* Fonts — SIL Open Font License 1.1 (Montserrat, Poppins, Nunito, Raleway, Playfair Display, Lora, Merriweather, DM Serif Display, Pacifico, Dancing Script, Great Vibes, Satisfy, Sacramento, Kaushan Script, Lobster, Bebas Neue, Anton, Abril Fatface, Righteous, Caveat, Indie Flower, Shadows Into Light, Amatic SC, Patrick Hand, Kosugi Maru); license files are included in `assets/fonts/`.
* Mugvio Pro additionally bundles three.js (MIT, https://github.com/mrdoob/three.js) for the 3D view. It is not part of the free version.

All JavaScript is shipped as readable, unminified ES modules; no build step is needed.

== Privacy ==

Mugvio stores the designs and photos customers create on your own site, in `wp-content/uploads/mugvio/`. Photos are re-encoded and location data (EXIF/GPS) is removed in the browser before upload. Designs that do not become orders are deleted automatically after 30 days (adjustable). Designs attached to orders are kept with the order and are included in WordPress' personal data export and erase tools. A suggested privacy policy text is added under Settings → Privacy.

Mugvio itself does not send customer or design data to external services. The Freemius SDK (licensing for the optional Pro version) connects to Freemius (https://freemius.com) only if the site administrator explicitly opts in; it then sends site and administrator data such as the site URL, WordPress/PHP/plugin versions and the administrator's name and e-mail. Freemius terms: https://freemius.com/terms/ · privacy policy: https://freemius.com/privacy/
