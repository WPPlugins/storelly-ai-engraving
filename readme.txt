=== Storelly AI Engraving ===
Contributors: storelly
Tags: engraving, personalization, svg, woocommerce, printcart
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SVG engraving preview, 4 product presets, AI setup assistant, RTL/multilingual UI, optional Storelly Cloud, and per-order WooCommerce SVGs.

== Description ==

Storelly AI Engraving adds an interactive engraving personalization experience to WooCommerce product pages and exports exact millimeter-scaled SVG engraving files for every confirmed order line item.

Features:
* Four engraving product presets with physical millimeter dimensions: Wood board / cutting board, Drinkware (tumbler), Pendant / jewellery, and Wood sign / plaque.
* Live SVG engraving preview with 1 to 3 configurable text lines, automatic text scaling to fit the engraving zone, and lightweight minimum text-height (mm) engraving checks.
* Engraving typography styles tagged as Single-line or Outline, plus four material previews (Wood, Metal, Glass, Leather).
* Post-install 4-step AI Setup Assistant ("Let AI suggest") that recommends preset, engraving zone (mm), material, and font with one-line rationales without auto-saving, plus graceful manual fallback if AI is paused.
* Optional Storelly Cloud Connect: pair your store with a Storelly account and fill in the Printcart Store Unauth Token automatically. Every feature of the plugin works without it.
* AI suggestions use the WordPress AI Client (WordPress 7.0 or later) when the site owner has configured a provider, with an optional OpenAI-compatible endpoint as a fallback. No license key, no usage limits.
* Multilingual and RTL support across 8 languages (English, French, German, Spanish, Italian, Portuguese, Arabic, and Hebrew) with automatic RTL layout for Arabic and Hebrew.
* WooCommerce product tab ("Storelly Engraving"), HPOS compatibility, cart validation, and protected per-order SVG engraving file downloads named `{order}-{line}-{sku}.svg`.
* Versioned Preset JSON export and import.
* Optional Printcart Core API (`POST /v1/designs`) design sync using the browser-safe Printcart Store Unauth Token.

Note: Exported files are SVG engraving artwork sized in millimeters. Verify material, machine settings, and text-to-path conversion in your engraving software (such as Inkscape or LightBurn) before production.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate Storelly AI Engraving in Plugins.
3. Open Settings -> Storelly Engraving -> Welcome & AI Setup to run the 4-step AI Setup Assistant and enable engraving on your WooCommerce products.
4. Optionally pair with Storelly Cloud under Settings -> Storelly Engraving -> Storelly Cloud to fill in your Printcart Store Unauth Token automatically.
5. You can also place `[storelly_ai_engraving preset="wood_board"]` (or `tumbler`, `pendant`, `wood_sign`) on any page or product, optionally passing `product_id="123"` for the matching Printcart product ID.

== External services ==

This plugin can optionally connect to external services only when explicitly configured or initiated by the store administrator:

1. Storelly Cloud (https://app.storelly.com)
* Purpose: Optional store account pairing that creates a Storelly store account and returns a Printcart Store Unauth Token for this site. No requests are made on plugin activation or passive page loads.
* Data transmitted:
  - When the administrator explicitly clicks "1-Click Connect to Storelly Cloud" (`POST /api/v1/register`): site URL, site/display name, current admin user's email, first name, generated username, WooCommerce store base address (country, state, city, postcode), WordPress timezone, generated store UUID, and plugin slug (`storelly-ai-engraving`).
* Terms of service: https://storelly.com/terms
* Privacy policy: https://storelly.com/privacy

2. Printcart Core API (https://api.printcart.com/v1)
* Purpose: Optionally stores finalized customer engraving SVG designs on Printcart when a Store Unauth Token and Printcart product ID are configured.
* Data transmitted: Serialized SVG engraving markup, design label, and the configured Printcart product ID when the customer clicks "Confirm engraving design".
* Terms of service: https://www.printcart.com/connect/terms
* Privacy policy: https://www.printcart.com/privacy-policy

3. AI provider for "Let AI suggest" (WordPress AI Client or merchant-configured endpoint)
* Purpose: Generates preset, engraving zone (mm), material, and font suggestions inside the admin AI Setup Assistant. When the site owner has configured an AI provider in the WordPress AI Client (WordPress 7.0 or later), the request goes through core to that provider. Otherwise, if an external endpoint URL and API key are entered in Settings (for example OpenAI, https://api.openai.com/v1/chat/completions), the plugin calls that endpoint directly. With neither configured, no AI requests are made and the built-in local Engraving Advisor runs entirely on your WordPress server.
* Data transmitted: Selected product title, description, and target store language, only when the administrator clicks "Let AI suggest".
* Terms & privacy: Governed by the AI provider chosen by the site owner. For OpenAI: Terms of use https://openai.com/policies/terms-of-use and Privacy policy https://openai.com/policies/privacy-policy.

== Screenshots ==

1. Shoppers type a name and see the engraving on the material before they buy.
2. The live preview checks the text against the engraving zone in millimetres, then the shopper confirms the design.
3. Every product keeps its own fields: a family sign gets a headline, a place name and an established line.
4. Wood, glass, leather and metal each get their own preview colours.
5. Small zones work too: initials and a date on a 40 × 25 mm leather wallet.
6. Shoppers see how many characters are left on each line, so the text always fits.
7. Turn on engraving for glasses, boards, signs, wallets and more from one plugin.
8. Choose the shopper experience (Simple, Guided or Full), the language and the accent colour in Settings.
9. The engraving form and preview work on phones.

== Changelog ==

= 0.4.1 =
* Removed the license manager, plan checkout and license key screens. All plugin features are fully available with no license, trial or usage limit.
* Removed the AI suggestion token allowance; AI suggestions are no longer counted or capped.
* Added support for the WordPress AI Client (WordPress 7.0+); a merchant-configured OpenAI-compatible endpoint remains as a fallback.
* Label font family is now restricted to safe font-family syntax before it is printed in inline CSS.
* The welcome notice now shows only on the Plugins screen and can be dismissed permanently.

= 0.4.0 =
* Added Storelly Cloud Connect: 1-click merchant registration and connection, automatic Printcart unauth token retrieval, and clean disconnect handling.
* Full WordPress.org compliance: All local engraving features, presets, SVG exports, and offline preview remain 100% free with no phoning home.

= 0.3.0 =
* Replaced generic presets with the four engraving product presets: Wood board / cutting board, Drinkware (tumbler), Pendant / jewellery, and Wood sign / plaque, including millimeter engraving zones, 1–3 text lines, Single-line/Outline fonts, auto-fit scaling, and minimum text-height engraving checks.
* Added post-install 4-step AI Setup Assistant with "Let AI suggest" recommendations, one-line rationales in the store language, explicit Apply flow (never auto-saves), and graceful "AI is paused" manual fallback.
* Added multilingual and RTL support across 8 languages (EN, FR, DE, ES, IT, PT, AR, HE) with automatic RTL layout for Arabic and Hebrew, zero hardcoded storefront JS strings, and a complete `.pot` translation template.
* Added WooCommerce Product Data tab, HPOS compatibility, protected per-order SVG engraving file generation and authenticated merchant downloads (`{order}-{line}-{sku}.svg`), and Order Engraving Files admin screen.
* Added versioned Preset JSON export/import and storefront Settings validation (#RRGGBB accent color, locale, label font family).

= 0.2.1 =
* Use the browser-safe Printcart Store Unauth Token and documented design upload field names.
* Require a successful design upload before the WooCommerce add-to-cart form can submit.
* Update Printcart dashboard settings link and WordPress compatibility metadata.

= 0.2.0 =
* Added WooCommerce cart and checkout integration: attach engraving design ID and SVG URL to line items.
* Added Printcart Core API connection to upload SVG designs.
* Added admin settings screen under Settings -> Storelly Engraving for API key configuration.
* Added confirm engraving action with feedback status.

= 0.1.0 =
* Initial release with standalone preview builder and local SVG download.
