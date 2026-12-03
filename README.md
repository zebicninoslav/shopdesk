<div align="center">

<img src="wporg-assets/icon-128x128.png" width="72" alt="">

# ShopDesk – Simple Store Dashboard for WooCommerce

**A calm, simple admin for WooCommerce store owners: dashboard, orders, products, customers and reports in one place. With agency branding, a simplified menu and a daily summary email.**

[**▶ Try the live demo**](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/shopdesk/main/playground/blueprint.json) · [Run Plugin Check](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zebicninoslav/shopdesk/main/playground/plugin-check.json) · [Download](https://github.com/zebicninoslav/shopdesk/archive/refs/heads/main.zip) · [Author](https://zebicninoslav.github.io/)

![ShopDesk dashboard](docs/preview.png)

</div>

## Why

The WordPress admin was built for websites, not for shopkeepers. A store owner logs in to twenty menus and a stack of notices, while the things they do every day (check sales, ship orders, update a price, restock) live on different screens. ShopDesk gives them one calm place to do it, and can hide the rest of the admin for the people who run the store.

## Features

| Screen | What it does |
|---|---|
| **Dashboard** | Today's sales, 7/30/90-day numbers vs the previous period, keyboard-accessible sales chart, orders ready to ship (two-click *Mark shipped*), low stock with inline restocking, best sellers. Cards can be hidden and reordered per user. |
| **Orders** | Tabs with counts (to ship, awaiting payment, completed, cancelled), search, a side panel with items, addresses, totals and notes. *Payment received*, *Mark as shipped* with carrier and tracking number (added to WooCommerce emails), customer notes, printable packing slip. |
| **Products** | Photo grid with filters (running low, out of stock, drafts), category filter, search, quick edit of price / sale price / stock / visibility, and a short *Add product* form with the media library. |
| **Customers** | Everyone who paid, guest checkouts included, grouped by email: total spent, orders, last order, returning-customer share. |
| **Reports** | Sales by day or month (30 days, 90 days, 12 months, this year) vs the previous period, by category, by payment method, top 10 products, CSV export with spreadsheet-formula protection. |
| **Settings** | Roles that use ShopDesk, start page, which menu items stay in simple mode, agency logo and colour, login logo, footer credit, help card, daily summary email with a test button. |

## How it's built

| Layer | Tech |
|---|---|
| Data | WooCommerce CRUD (`wc_get_orders`, `wc_get_product`), so it works with **HPOS** and legacy storage. Orders are read in batches of 200. |
| Caching | Sales are cached per range in a transient, invalidated by a version bump on every order change, on a new day and after 10 minutes. Orders and stock are always live. |
| API | `shopdesk/v1` REST routes. Every route checks capabilities (`view_woocommerce_reports`, `edit_shop_orders`, `edit_product`), inputs are validated by schema, and writes use the REST cookie nonce. |
| UI | React via `@wordpress/element`, `@wordpress/api-fetch`, `@wordpress/url` and `@wordpress/i18n`; no other runtime dependencies. One bundle for all screens, loaded on ShopDesk screens only. Accessible dialogs (focus trap, Escape), keyboard chart, screen-reader tables. |
| Styles | Scoped CSS that follows the admin colour scheme (`--wp-admin-theme-color`), responsive, respects reduced motion. |
| Build | A small esbuild script that maps `@wordpress/*` to WordPress globals and writes `index.asset.php` (same contract as `@wordpress/scripts`). |

```
shopdesk/
├── shopdesk.php                        # Bootstrap, HPOS compatibility
├── uninstall.php                       # Removes options, transients, user meta
├── includes/
│   ├── class-shopdesk-stats.php        # Shared order iteration, caching, dashboard numbers
│   ├── class-shopdesk-rest.php         # Overview, restock and layout preferences
│   ├── class-shopdesk-orders.php       # Orders list/detail, status, notes, packing slip, tracking in emails
│   ├── class-shopdesk-products.php     # Product grid, quick edit, quick create
│   ├── class-shopdesk-customers.php    # Customers from paid orders (guests included)
│   ├── class-shopdesk-reports.php      # Reports and CSV export
│   ├── class-shopdesk-branding.php     # Logo, colour, login logo, footer credit, help card
│   ├── class-shopdesk-email.php        # Daily summary email (WP-Cron)
│   ├── class-shopdesk-admin.php        # Admin screens and assets
│   ├── class-shopdesk-settings.php     # Settings API screen
│   └── class-shopdesk-simple-mode.php  # Start page, short menu, menu toggle
├── src/                                # React app (readable source)
├── build/                              # Compiled app (committed)
├── playground/                         # Live demo store + Plugin Check blueprint
└── wporg-assets/                       # WordPress.org banner, icon, screenshots, preview blueprint
```

## REST API

All routes are under `shopdesk/v1`, validated by schema and checked against WooCommerce capabilities.

| Method | Route | Permission |
|---|---|---|
| `GET` | `/overview?range=7\|30\|90` | `view_woocommerce_reports` |
| `POST` | `/products/<id>/stock` `{ "add": 10 }` | `edit_product` |
| `POST` | `/preferences` `{ "order": [], "hidden": [] }` | `view_woocommerce_reports` (own layout) |
| `GET` | `/orders?filter&search&page` | `edit_shop_orders` |
| `GET` | `/orders/<id>` | `edit_shop_orders` |
| `POST` | `/orders/<id>/status` `{ "status": "processing\|completed", "tracking", "carrier" }` | `edit_shop_orders`, allowed transitions only |
| `POST` | `/orders/<id>/notes` `{ "note", "customer" }` | `edit_shop_orders` |
| `GET` / `POST` | `/products` | `edit_products` (+ `publish_products` to publish) |
| `POST` | `/products/<id>` | `edit_product` (+ `publish_products` to publish) |
| `GET` | `/customers?search&sort&page` | `view_woocommerce_reports` + `edit_shop_orders` |
| `GET` | `/reports?range=30d\|90d\|12m\|ytd` | `view_woocommerce_reports` |

## Development

```bash
npm install        # esbuild only
npm run build      # build/index.js, build/index.css, build/index.asset.php
npm run start      # watch mode
npm run zip        # shopdesk.zip for WordPress.org (uses .distignore)
```

Requirements: WordPress 6.6+, WooCommerce 8.5+, PHP 7.4+.

## Privacy

No external requests, no tracking, nothing added to the front end of the store.

## License

GPL-2.0-or-later. © Ninoslav Zebic
