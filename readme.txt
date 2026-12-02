=== LogicWeft Meals – Meal Subscriptions, Weekly Menus and Tiffin Plans for WooCommerce ===
Contributors: logicweft
Tags: meal subscription, meal prep, tiffin, weekly menu, meal delivery
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.1
WC requires at least: 9.5
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Meal plan subscriptions for WooCommerce: weekly menus, meal picks before a cut-off, skips and pauses, pay each cycle, kitchen totals and deliveries.

== Description ==

LogicWeft Meals is for businesses that sell meals by the week or the month: meal prep companies, tiffin services, diet and fitness meal plans, and kitchens with regular customers, anywhere in the world. You publish your plans and each week's menu; customers subscribe, pick their meals before the cut-off, and skip a day or pause a week without phoning you. The kitchen sees exactly how many of each dish to cook, packers and drivers work from the same numbers on a tablet or phone, and the owner closes the day with the cash collected.

Every billing cycle is a normal WooCommerce order that the customer pays with any payment method your store offers, including cash on delivery and bank transfer, so your gateways, taxes, coupons, emails and reports keep working. Nothing is locked, there are no limits on plans, meals or subscribers, there is no monthly fee, and the plugin itself sends no data to outside services. The one time a customer's details go to another app is when a driver taps a phone number or "Open in maps" in the Operator App: the address or number is then handed to the phone or maps app on the driver's own device (see External services).

= Meal plans and weekly menus =
* Plans as WooCommerce products: weekly or monthly billing, meals per delivery, delivery days, and either "customers choose from the menu" or a set menu (a tiffin)
* A menu planner: each week's dishes per plan, the chef's defaults, extras customers can add, copy last week, publish
* Allergens (the 14 EU allergens) and diet labels on every meal, shown on the menu
* Food preferences from a list you set (for example "No nuts", "Jain" or "No pork"); the chef's defaults never choose a dish that does not suit them
* Kitchen days: meals per day, closed days and holidays

= For customers =
* A plans block and shortcode with a postcode check, a delivery time, a start date and food preferences
* A meal picker with a counter, the cut-off and the locked week, on the menu block and in My Account → My meal plan
* Skip a day, pause a week or more, change plan from the next cycle, cancel with a reason, restart a lapsed plan, and change the address or delivery time
* "Pay now" on each cycle's own WooCommerce order
* Emails: welcome, pick your meals, your week is locked, payment due, out for delivery, paused, resumed and cancelled, held back during quiet hours

= Cut-offs that never move =
* A cut-off per menu week (for example two days before the first delivery) or per delivery (a tiffin's "skip until 8 pm the day before"), worked out in your site's time zone so a clock change never moves a cut-off or a 12:30 lunch
* At the cut-off, every delivery without enough picks gets the chef's defaults (or last week's choices), exactly once, and the kitchen's totals freeze; later changes show as adjustments

= Pay each cycle =
* The first cycle at checkout (block or classic), with a fair first-cycle price when a customer starts mid-week
* Each later cycle's order is created a few days before it starts, with a "Payment due" email; unpaid cycles become payment due, then lapse after a grace period, and never get deliveries
* Staff can mark a cycle paid when they collect cash or a transfer
* Skips after payment come off the next order or go to the customer's credit, as you choose
* Delivery fees per zone, per delivery, on each cycle's order
* No card data is stored and no saved card is charged

= The Operator App for the kitchen, packers and drivers =
* A web app at yoursite.com/meals-app/ that installs to a tablet or phone home screen
* Today: the day's deliveries by slot, meals to cook, and alerts (no dish fits, kitchen full, slot full, payments overdue, day not closed)
* Production: dishes per day or week, split by food preference, frozen at the cut-off, with a prep sheet to print
* Packing by slot, with bag slips and a QR code per box
* Routes: the day's stops in your order, tap to call, open the address in the phone's maps app, mark delivered with the cash collected, or failed with a reason
* Subscribers: find a customer, see their plan, deliveries and payments, and skip, pause, change or cancel for them
* Day close: deliveries, cash by the person who collected it against what they hand in, payments received and outstanding, notes, and a reason needed to reopen
* Keeps packed, out, delivered and failed changes when the Wi-Fi drops and sends them when it is back; capacity is never taken offline

= For the business owner =
* Business owner, meals manager, kitchen, packer and driver roles, each seeing only what it needs
* Delivery zones by postcode (WooCommerce's shipping-zone syntax, with wildcards and ranges, so UK, US, Indian and other postcodes work) and delivery slots with their own capacity
* Two customers can never take the last place on a full kitchen day or delivery slot at the same moment
* The plan on the order everywhere: the order received page, emails, My Account and the admin order screen
* A setup wizard with starting values for a meal prep company, a tiffin service or diet meal plans, and an optional demo
* WP-CLI commands for the demo, the cut-off job and the capacity counters
* Privacy tools: personal data export and erasure, and suggested privacy policy text
* Works with HPOS and the older order storage, the Cart and Checkout blocks and the classic checkout
* Translation-ready, with right-to-left support

== Installation ==

1. Install and activate WooCommerce 9.5 or later.
2. Install LogicWeft Meals from Plugins → Add New, or upload the zip under Plugins → Add New → Upload Plugin, and activate it.
3. Open Meals → Set up and follow the steps: your kind of business, a first plan, where and when you deliver, and your staff. It takes under 10 minutes, and you can load a demo to try everything first.
4. Add your meals as products of the "Meal" type, then plan the week under Meals → Menu planner and publish it.
5. Add the "Meal plans" block (or the `[lwmeals_plans]` shortcode) to a page so customers can subscribe.
6. Staff open the Operator App at yoursite.com/meals-app/ on a tablet or phone and sign in with their WordPress account.

== Frequently Asked Questions ==

= Does it need WooCommerce? =

Yes. Plans and meals are WooCommerce products and every billing cycle is a WooCommerce order, so WooCommerce 9.5 or later must be active.

= Are there limits on plans, meals or subscribers? =

No. There are no limits on plans, meals, subscribers, staff or deliveries, and nothing is time-limited.

= Does it charge cards automatically? =

No. Each cycle is a normal WooCommerce order the customer pays, with a "Payment due" email and a link to pay, using any payment method your store offers. Staff can mark a cycle paid when they collect cash. LogicWeft Meals never stores card details.

= What happens if a customer does not pick their meals? =

At the cut-off, each delivery without enough picks gets the chef's defaults for that day (or last week's choices, if you choose that rule), never a dish that does not suit the customer's food preferences. The customer gets a "Your week is locked" email.

= Can customers skip a day or pause? =

Yes, until the cut-off of the day they skip or the first day they pause. You can turn pausing, plan changes and cancelling off in the settings.

= Does it work for tiffin services and monthly plans? =

Yes. Choose a monthly plan with a set menu and a cut-off per delivery, for example "skip until 8 pm the day before". The setup wizard has a tiffin preset.

= Does it store health information? =

No. Allergens and diet labels belong to your meals. Customers choose food preferences from a list you set; nothing else about their health is asked or stored.

= What happens when two customers want the last meal of a full kitchen day? =

Only one of them gets it. Every pick, default and staff change takes its place in a single database transaction, and the other customer is asked to choose another meal or day.

= Does it work with the Cart and Checkout blocks and HPOS? =

Yes, both, as well as the classic checkout and the older order storage.

= Can I run more than one kitchen from one site? =

LogicWeft Meals runs one kitchen per site.

= Does it work with page cache plugins? =

Yes. The Operator App, the account pages and every REST answer tell cache plugins and LiteSpeed, Cloudflare and host caches not to cache them, and the plans page fetches a fresh form token when a cached copy is older than its token. If a cache plugin delays JavaScript until the visitor moves or scrolls (for example LiteSpeed Cache's "Delay" setting or WP Rocket's "Delay JavaScript execution"), the plans and menu show "Loading…" until then: add `lwmeals-storefront` to that setting's exclusions.

= Does the Operator App work offline? =

Packed, out, delivered and failed changes made while the connection is down are kept on the device and sent when it is back. Changes that take a kitchen or slot place, such as picks and skips, need a connection.

= Where is my data stored? =

In your own WordPress database. Nothing is sent to LogicWeft or anyone else. Customers' data can be exported and erased with the WordPress privacy tools.

= What happens to my data if I remove the plugin? =

Nothing is deleted unless you turn on "Delete all data on uninstall" in the settings. WooCommerce orders and products always stay.

== Screenshots ==

1. The plans block: a postcode check, the delivery time, the start date and food preferences.
2. The meal picker: this week's menu with allergens and diet labels, the counter and the cut-off.
3. My meal plan in My Account: upcoming deliveries with skip, pause, change plan and the week's picker.
4. The menu planner in the admin: the week's dishes, defaults and extras.
5. The Operator App's Today screen on a tablet: deliveries by slot, meals to cook and alerts.
6. Production totals per dish and day, split by food preference, frozen at the cut-off.
7. Packing by slot, with bag slips to print.
8. The driver's route on a phone, with call, maps and cash on delivery.
9. Day close: deliveries, cash by the person who collected it, and payments.
10. The setup wizard's first step: starting values for your kind of business.

== External services ==

LogicWeft Meals does not send data from your site to any outside service by itself, and it loads no remote scripts, styles, fonts, images, sounds or map tiles. It has no analytics, no geocoding and no update checks. The one exception is a staff tap on a phone or maps link, described below: the delivery address or phone number is then handed to an app on the staff member's own device, and that app may contact its own service.

= Phone and maps links in the Operator App (on a staff tap only) =
The Routes screen shows the customer's phone number as a `tel:` link and an "Open in maps" button. Nothing is sent when the page loads. When a driver taps the phone number, their device's phone app dials it. When a driver taps "Open in maps", the delivery address is handed to the maps app installed on their own device (a `geo:` link, or a `maps:` link on Apple devices), which then shows it under that app's own terms. The plugin itself contacts no map service.

Which app opens depends on the device: usually Google Maps on Android (terms: https://policies.google.com/terms, privacy: https://policies.google.com/privacy) and Apple Maps on iPhone and iPad (terms and privacy: https://www.apple.com/legal/privacy/en-ww/). The business decides whether its drivers use these links; nothing is handed over unless a driver taps one.

== Source code and build ==

The JavaScript and CSS in `assets/` are compiled. Their human-readable source ships with the plugin in `apps/`: the plans block, menu block, meal picker and My meal plan (`apps/storefront`), the Operator App and its service worker (`apps/operator`), the admin screens for plans, the menu planner, kitchen days, delivery zones, delivery slots and settings (`apps/admin`), the shared stylesheets (`apps/ui`) and the shared Operator App shell, components and design tokens (`apps/wc-ops-core-ui`), written in TypeScript and React.

To rebuild `assets/` from that source, use Node.js 20 or newer and pnpm 10 or newer in the plugin folder:

`pnpm install && pnpm build`

The build uses Vite, TypeScript and React, as listed in the `package.json` files. React itself is not bundled: the apps use the copy that ships with WordPress. The PHP code is not compiled. The shared operations library it uses ships as readable PHP in `vendor-prefixed/` (GPL-2.0-or-later), namespaced under `LogicWeft\Meals\Vendor` so it never clashes with other plugins.

== Third-party libraries ==

Everything bundled is GPL-compatible. The licence texts are in the plugin's `licenses/` folder.

* wc-ops-core, LogicWeft's shared WooCommerce operations library (GPLv2 or later, by the same author). PHP in `vendor-prefixed/` under the `LogicWeft\Meals\Vendor` namespace, so it cannot clash with another plugin's copy; its UI source in `apps/wc-ops-core-ui`.
* Delivery-zone matching, delivery slots, the capacity guard, packing, routes and day close adapted from LogicWeft Dispatch, and menu options and allergens from Plattivo (GPLv2 or later, LogicWeft's own code).
* QR code encoder for bag slips, from LogicWeft Salon (GPLv2 or later, LogicWeft's own code), in `src/Printing/Qr/`.
* Workbox 7 (MIT) with idb (ISC), in the Operator App's service worker.

== Changelog ==

= 1.0.0 =
* First public release.
* Meal and meal plan product types with allergens, diet labels and food preferences; plan rules for weekly and monthly plans, chosen or set menus.
* Menu planner, kitchen days with capacity and closed days, delivery zones by postcode and delivery slots.
* A cycle engine with cut-offs per week or per delivery in the site's time zone, defaults at the cut-off and first-cycle proration.
* Subscriptions with skips, pauses, plan changes, cancel and restart; pay each cycle through WooCommerce orders, payment due, lapsed and mark paid; a capacity guard that never overbooks.
* Plans block, menu block, meal picker and My meal plan; customer emails with quiet hours.
* Operator App: Today, production, packing with bag slips, routes, subscribers and day close, with offline delivery changes.
* Setup wizard with presets, an optional demo and WP-CLI commands.
* Privacy: personal data export and erasure, and suggested policy text.
* Translation template and right-to-left support.

== Upgrade Notice ==

= 1.0.0 =
First public release.
