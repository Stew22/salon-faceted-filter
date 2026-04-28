# Salon Filter Pro

AJAX-powered WooCommerce faceted product filter with brand filtering, attribute multi-select, a dynamic price range slider, live keyword search, and a sticky sidebar. Fully rendered via shortcode with zero theme dependency.

## Features

- **AJAX Filtering** — All filter changes update the product grid instantly without page reloads
- **Brand Filter** — Filter by WooCommerce product brand taxonomy (or any custom taxonomy)
- **Attribute Multi-Select** — Filter by multiple product attribute terms simultaneously; terms are ANDed across attributes
- **Dynamic Price Slider** — Price range slider updates min/max bounds based on the current filtered result set
- **Live Search** — Keyword search field filters products as you type (debounced AJAX)
- **Sticky Sidebar** — Filter panel remains in view as the user scrolls through results
- **Pagination** — Configurable products-per-page with AJAX pagination
- **Price Bounds** — Min/max price is calculated from the actual filtered result set for accurate slider range
- **Shortcode** — Embed the complete filter + product grid with `[salon_filter]`
- **Mobile Responsive** — Filter collapses on mobile; products reflow to a single-column layout

## Requirements

- WordPress 5.8+
- PHP 7.4+
- WooCommerce 6.0+

## Installation

1. Upload the `salon-faceted-filter` folder to `/wp-content/plugins/`
2. Activate via **Plugins → Installed Plugins**
3. Embed on any page with the shortcode

## Shortcode

```
[salon_filter]
```

Place this shortcode on a dedicated shop or catalogue page. The shortcode renders the full filter sidebar and product grid.

## Configuration (Code)

Adjust the default products per page in the plugin file:

```php
private $per_page = 12;
```

## Filter Query Logic

- **Multiple attributes** — Each attribute's selected terms are ANDed (product must match all selected attribute filters)
- **Price filter** — Applied as a `meta_query` on `_price`; numeric comparison
- **Search** — Passed as the `s` parameter to the WP_Query
- **All filters combined** — ANDed together; narrowing with each additional filter

## Author

Domonique Dantu
