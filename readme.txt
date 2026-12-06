=== ShopDesk – Simple Store Dashboard for WooCommerce ===
Contributors: zebicninoslav
Tags: woocommerce, dashboard, orders, white label, reports
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A calm, simple admin for store owners: dashboard, orders, products, customers and reports in one place.

== Description ==

The WordPress admin was built for websites, not for shopkeepers. Store owners log in to twenty menus, plugin notices and settings they never need, while the things they do every day (check sales, ship orders, update a price, restock) are spread across many screens.

**ShopDesk gives the people who run the store one calm place to do it.**

= Dashboard =

* A friendly greeting with today's orders and sales.
* Sales, orders, average order and items sold for 7, 30 or 90 days, each compared with the period before.
* Daily sales chart that works with mouse and keyboard, with a data table for screen readers.
* **Ready to ship:** paid orders waiting for you. Mark an order as shipped in two clicks.
* **Running low:** products at or below your low stock threshold, with one-click restocking.
* **Best sellers** for the selected period.
* **Customizable:** show, hide and reorder the cards. Saved per user.
* **First steps** for brand-new stores until the first order arrives.

= Orders =

* Tabs for To ship, Awaiting payment, Completed and Cancelled, with counts.
* Search by name, email or order number.
* Order details in a side panel: items, addresses, customer note, totals and notes.
* **Payment received** for bank transfer and cash orders, **Mark as shipped** with an optional delivery company and tracking number (added to the customer's email).
* Add private notes or notes that are emailed to the customer.
* **Printable packing slip** without prices.

= Products =

* Product grid with photos, prices and stock, filters for Running low, Out of stock and Drafts, category filter and search.
* **Quick edit** of price, sale price, stock and visibility right on the card.
* **Quick add:** name, price, photo, stock and category in one short form.

= Customers =

* Everyone who has paid for an order, guest checkouts included, grouped by email.
* Total spent, number of orders and last order, with search and sorting.
* How many customers came back for more, and the average spend per customer.

= Reports =

* Sales by day or by month for 30 days, 90 days, 12 months or this year, compared with the period before.
* Sales by category and by payment method, and the top 10 products.
* **Export paid orders to CSV** (opens in Excel and Google Sheets).

= Simple mode =

In **ShopDesk → Settings** choose which roles use ShopDesk (Shop Manager by default). For those people ShopDesk can open after login instead of the WordPress Dashboard, and show a short menu: ShopDesk plus only the menu items you tick. Administrators who use simple mode themselves get a one-click switch to the full menu. Simple mode only changes navigation; it never adds or removes permissions.

= Made for agencies and freelancers =

* Your **logo and brand colour** on ShopDesk, the daily email and packing slips.
* Optional logo on the **login screen** and a "Website care by …" **footer credit**.
* A **help card** on the dashboard with your email, phone and website, so clients know where to find you.
* A **daily summary email** every morning: yesterday's sales, orders waiting to be shipped, best sellers and products running low.

= Built the WordPress way =

* Works with HPOS (High-Performance Order Storage) and with classic order storage, through the WooCommerce CRUD API.
* WordPress REST API with capability checks on every route, schema validation on every input and nonces on every change.
* Numbers are cached and cleared automatically whenever an order changes.
* Uses WordPress' own React (`wp-element`), no extra frameworks. Scripts load on ShopDesk screens only.
* Follows your admin colour scheme, store currency settings and language. Fully translatable.

= Privacy =

ShopDesk does not connect to any external service: it makes no remote requests, has no tracking and adds no code to your shop's front end.

The only data that leaves the site is the optional daily summary email, which is off by default. If you turn it on, your own site sends it with WordPress's mail function, only to the email addresses you enter in ShopDesk → Settings. It contains store figures: yesterday's sales total and number of orders, the best-selling products, how many orders are waiting to be shipped and which products are low in stock. It contains no customer names, addresses or other personal data.

= Source code =

The readable source of the app is in the `src` folder; `build` contains the compiled files. The development repository, with build instructions, is on GitHub: https://github.com/zebicninoslav/shopdesk

== Installation ==

1. Make sure WooCommerce is installed and active.
2. Install ShopDesk from **Plugins → Add New** (search for "ShopDesk") and activate it.
3. Open **ShopDesk** in the admin menu.
4. Optional: go to **ShopDesk → Settings** to choose who gets the simple admin.

== Frequently Asked Questions ==

= Which numbers count as sales? =

Paid orders: the WooCommerce statuses that count as paid (Processing and Completed by default). Refunds are subtracted. Pending, on-hold, cancelled and failed orders are not counted. Sales include shipping and taxes, the same total the customer paid.

= Does "Mark as shipped" email my customer? =

Yes. It changes the order status to Completed, which sends WooCommerce's normal "completed order" email (if that email is enabled in WooCommerce → Settings → Emails). If you add a tracking number, it is included in that email. A note is added to the order saying who shipped it in ShopDesk.

= Who can see ShopDesk? =

Anyone who can view WooCommerce reports: administrators and shop managers by default. Marking orders as shipped and changing stock also need the matching WooCommerce permissions.

= Does simple mode make my site more secure? =

No. Simple mode tidies the menu so the admin is easier to use. It does not restrict what anyone can do. Use roles and capabilities for access control.

= Does it work with large stores? =

Yes. Orders are read in batches and the results are cached until an order changes. On very large stores the first load of the 90-day view can take a few seconds; after that it is instant.

= How are customers counted? =

From paid orders, grouped by billing email, so guest checkouts count too. On very large stores the list is built from the most recent 20,000 paid orders.

= The daily email does not arrive. =

The email is sent by WordPress. Many hosts need an SMTP plugin to deliver email reliably. Use the "Send a test email now" button in ShopDesk → Settings to check.

= Will it slow down my store? =

No. ShopDesk adds nothing to the front end of your site, and its scripts load only on the ShopDesk screen.

= Can I translate it? =

Yes. All text is translatable through translate.wordpress.org.

== Screenshots ==

1. Dashboard: today's numbers, sales chart, orders to ship, low stock, best sellers and the help card.
2. Orders with filters and search; the side panel ships an order with a tracking number.
3. Products with quick edit of price, stock and visibility.
4. Reports by month, category and payment method, with CSV export.
5. Customers, including guest checkouts.
6. With your agency's colour and welcome message.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
