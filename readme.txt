=== Oakhammer B2B for WooCommerce ===
Contributors: oakhammer
Tags: wholesale, b2b, wholesale prices, quotes, trade
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Wholesale pricing for WooCommerce: a wholesale role, fixed or % off prices per product, optional guest price hiding and a minimum order.

== Description ==

Oakhammer B2B lets one WooCommerce store sell to retail and trade customers at the same time. Retail shoppers see your normal prices, and so do guests unless you turn on the optional "Hide prices from guests" setting. Customers with the Wholesale role see their wholesale price everywhere: product pages, the classic and block cart and checkout, the mini-cart, the Store API and order emails. Prices are always worked out on the server, so every place shows the same number.

= Free features =

* **Wholesale customer role.** Give a customer the "Wholesale customer" role on their user profile.
* **Wholesale price per product or variation.** A fixed price, or a percentage off the regular price. Variations without a rule use the product's rule.
* **Optional: hide prices from guests.** Off by default. Turn it on under WooCommerce → Settings → B2B and visitors who aren't logged in see a message you choose (default "Log in to see prices") instead of prices and can't add to cart (also in the Store API and product structured data).
* **Wholesale minimum order.** Wholesale customers can't check out below a cart subtotal you choose (classic and block checkout).
* **Cost display.** Every product shows its cost and where it came from, e.g. "Cost $182.40 · from BOM Pricing".
* **Help & feedback.** Docs links and a form to report a bug, suggest a feature or ask a question, from the Plugins screen.
* **WP-CLI.** `wp ohb2b price <id> --user=<customer>`, `wp ohb2b cost <id>`, `wp ohb2b set-rule`, `wp ohb2b set-cost`.
* Compatible with High-Performance Order Storage (HPOS) and the Cart and Checkout blocks. Translation ready.

= Pro and Business add-on =

**Pro** adds unlimited B2B roles (dealer, distributor, …); cost-based pricing (cost + markup % or cost + a fixed amount) set at store, role, category, product or variation level; a margin floor per role, so a price never drops below cost × (1 + floor); quantity breaks per role; a dealer application form with approve/reject and emails; and tax-exempt customers with a tax ID.

**Business** adds quotes: customers click "Request a quote" in the cart or on a product page, you build the quote with cost, price, margin % and margin $ on every line (with a warning when a line is under the margin floor), send it by email with a PDF, and the customer accepts online to create an order at the quoted prices. Quotes expire on the date you set. Business also adds a **Net terms** payment method (Net 15 / 30 / 60) with a per-customer allowance.

= Works with Oakhammer BOM Pricing =

B2B works on its own. If Oakhammer BOM Pricing is also active, cost-based prices use BOM Pricing's rolled-up kit costs, and when a component cost changes, every affected wholesale price follows automatically. Without BOM Pricing, costs come from WooCommerce's cost of goods (when enabled) or the B2B cost field.

= Where costs come from =

In this order: other plugins through the `oakhammer_product_cost` filter; Oakhammer BOM Pricing when active; WooCommerce cost of goods when enabled; the B2B cost field on the product. With no cost, rules that need a cost (the add-on's cost-based rules) are skipped (fixed and % off rules still apply) and margins show "margin not checked".

= Reporting bugs =

Go to Plugins → Oakhammer B2B → Help & feedback, choose "Bug report", and tell us the steps, what you expected and what happened. Bug reports we can confirm earn a free month: we add a month to your license, or send a free 30-day Pro license if you use the free version. See the [bug rewards rules](https://www.oakhammersoftware.com/bug-rewards/). Please report security issues privately to privacy@oakhammer.app.

= Privacy =

B2B never sends your store's customer, order, quote or product data anywhere. Two things can send information to Oakhammer Software, and only when you choose them:

* **Usage data opt-in (Freemius).** The plugin asks once, on its own admin page, whether to share basic, non-sensitive diagnostic data: your name and email, site URL, WordPress, WooCommerce and PHP versions, plugin version, language and active plugins/theme. It is handled by [Freemius](https://freemius.com) for Oakhammer Software. Choose "Skip" and nothing is sent; you can opt out later from the plugin's Account page. See the [Freemius privacy policy](https://freemius.com/privacy/) and [ours](https://www.oakhammersoftware.com/b2b/privacy/).
* **Help & feedback form.** Emails your report to Oakhammer Software. If you leave the diagnostics box ticked it also sends: plugin, WordPress, WooCommerce and PHP versions, active theme and plugins, the HPOS setting, your license plan and license ID (never the license key), your site URL, and counts of B2B roles and customers. You can see the exact list on the form before sending.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin and activate it.
3. Optional: go to WooCommerce → Settings → B2B to turn on guest price hiding and set a wholesale minimum order.
4. Edit a customer and set their role to "Wholesale customer".
5. Edit a product, open the B2B tab and set the wholesale price.

== Frequently Asked Questions ==

= Do retail customers ever see wholesale prices? =

No. Only logged-in customers with a B2B role get B2B prices. Everyone else pays your normal prices.

= Which price does "% off retail" start from? =

The regular price (or the price, when there is no regular price).

= Does it work with the Cart and Checkout blocks? =

Yes. The same prices appear in the classic and block cart and checkout, the mini-cart and the Store API.

= What happens to my data if I delete the plugin? =

It is kept unless you turn on "Remove data on delete" in WooCommerce → Settings → B2B (or define `OHB2B_REMOVE_ALL_DATA` as true). Then settings, wholesale prices, B2B cost fields, customer B2B details and quotes are removed, B2B customers become regular customers, and past orders stay as they are.

== Screenshots ==

1. Wholesale prices on the product B2B tab, with the product's cost and where it came from. (Extra roles such as Dealer and cost-based rules are Pro.)
2. What a wholesale customer sees on the product page: their price, with retail struck through. (The "Request a quote" button is Business.)
3. Settings: hide prices from guests and set a wholesale minimum order.
4. Works with Oakhammer BOM Pricing: a kit's cost comes from its rolled-up bill of materials, and every price shows its margin. (Cost + markup rules are Pro.)

== Changelog ==

= 0.1.4 =
* Plugin Directory review: the free plugin only contains the fixed and % off rule types; other rule types come from add-ons through filters (`ohb2b_rule_types`, `ohb2b_valid_rule_types`, `ohb2b_apply_rule`, `ohb2b_rule_needs_cost`).
* Product-screen styles are now enqueued with `wp_add_inline_style()`.
* readme: guest price hiding is optional and off by default.

= 0.1.3 =
* No redirect after activation and no deactivation survey; the optional usage-data opt-in is offered on the plugin's own page.

= 0.1.2 =
* Help & feedback: separate Bug report / Feature request / Question forms. Bug reports ask for steps, expected and actual result, get a report ID, and qualify for our bug rewards (a free month).
* Diagnostics (optional) now include the active theme and plugins, HPOS setting and license plan.

= 0.1.1 =
* Freemius SDK 2.13.5 bundled: optional usage-data opt-in, in-plugin contact form, and the Pro / Business add-on store and licensing.
* Help & feedback page with docs links and a bug report / feature request form.
* Tested with WordPress 7.1 and WooCommerce 11.2.

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.1.4 =
If you use B2B Pro's cost-based prices, update B2B Pro to 0.1.3 or later first.

= 0.1.3 =
Quieter admin: no redirect after activation and no deactivation survey.

= 0.1.2 =
New bug report form with report IDs and bug rewards. No changes to your prices.

= 0.1.1 =
Adds Freemius for optional usage data and Pro / Business licensing, and a Help & feedback page. No changes to your prices.
