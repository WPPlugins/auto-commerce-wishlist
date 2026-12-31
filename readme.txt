=== Auto Commerce Wishlist ===
Contributors: same2cool
Tags: wishlist, woocommerce, ecommerce, save for later, product wishlist
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free WooCommerce wishlist with automatic theme-aware styling, product variation support, sharing and cart integration.

== Description ==

Auto Commerce Wishlist by SEPlugins lets customers save products for later, share their wishlist, and move eligible products to the WooCommerce cart. The plugin reuses your theme's button styling and detects its accent color.

Official website: https://seplugins.com/product/auto-commerce-wishlist/

= Customer features =
* Save and remove products from classic product and shop pages.
* Save selected WooCommerce variations from classic variation forms.
* Save products from the classic cart without removing them from the cart.
* Wishlist link in WooCommerce My Account navigation.
* Live wishlist counts and saved states loaded independently from the page HTML.
* Responsive, searchable wishlist with prices, availability and individual or bulk cart transfer.
* Items that require options, are unavailable, or fail cart validation stay saved.
* Share a read-only wishlist link or share through WhatsApp (up to 100 products).
* Guests can save up to 100 items for 30 days using a browser cookie. Registered customers can save up to 500 items and merge guest items when logging in.
* Heart, star, bookmark and diamond icons with theme-aware color.
* Optional reminders and back-in-stock emails for logged-in customers.
* Most Wishlisted Products report for registered customer activity.

= WooCommerce compatibility =
Classic WooCommerce templates are supported; product-button block integration uses available product context. Actual display depends on the theme and WooCommerce version. Custom product add-ons and configurations must be selected on the product page when direct cart validation rejects a product. This plugin does not store third-party custom add-on field values.

= Privacy =
Personal wishlist data is requested from the store after page load. Guest wishlists use a first-party cookie; account wishlists use WordPress user metadata. Shared URLs include product IDs and are readable by anyone who receives the link. WhatsApp opens its own sharing service only when selected. Customer email features are disabled by default; enable them only when you have appropriate permission.

== Installation ==
1. Install and activate WooCommerce.
2. Install Auto Commerce Wishlist from Plugins > Add New, or upload the ZIP.
3. Activate the plugin. A Wishlist page is created if needed.
4. Go to WooCommerce > Icon & Display to select the wishlist page, icon and placements.
5. Add the Wishlist page to your navigation. The My Account link can also be enabled or disabled.
6. Test saving, removing, selecting variations and moving products to cart.

== Frequently Asked Questions ==

= What shortcodes are available? =
[auto_commerce_wishlist] displays the wishlist.
[auto_commerce_wishlist_count] displays a live count.
[auto_commerce_wishlist_button id="123"] displays a button for a product ID.

= Can customers save variable products? =
Yes. In classic WooCommerce variation forms, selecting a variation changes the wishlist button to that variation. Fully specified purchasable variations may be moved directly; other configurations require the product page.

= Can I enable customer emails? =
Yes. WooCommerce > Icon & Display has separate switches for reminders and back-in-stock notifications plus a reminder delay of 1–90 days.

= Is it free? =
Yes. All features in this release are included in the free plugin.

== Changelog ==

= 1.3.0 =
* Rebranded to SEPlugins and updated the official product URL.
* Corrected wishlist normalization to preserve existing product IDs and timestamps.
* Added classic selected-variation saving, individual cart transfer and safer bulk cart transfer.
* Added My Account navigation, classic cart save buttons and reusable product button shortcode.
* Added product-button block integration when product context is available.
* Added live uncached AJAX state, responsive cards, search and accessible status feedback.
* Prevented sharing unpublished and password-protected products and bounded share token parsing.
* Added optional email settings, reminder delay and improved notification bookkeeping.
* Updated reporting, settings and installation guidance.

= 1.2.2 =
* Removed an unavailable Plugin URI from the plugin header.
* Escaped generated product image and price HTML.
* Updated the contributor username.

= 1.2.1 =
* Updated the tested WordPress version to 7.1.

= 1.2.0 =
* Renamed the plugin to Auto Commerce Wishlist.
* Updated the plugin slug and text domain to auto-commerce-wishlist.
* Kept all administration pages together under WooCommerce.
