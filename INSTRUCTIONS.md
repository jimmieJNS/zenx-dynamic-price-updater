# zenX Dynamic Price Updater — Instructions

1. Copy `ZenxDynamicPriceUpdater` into `zc_plugins/`.
2. Admin > Modules > Plugin Manager: install **zenX Dynamic Price Updater**.
3. Settings live under **Tools > zenX Dynamic Price Updater** (tabbed:
   Settings / Selectors / Help, with search and a sticky save bar) and in
   Configuration > zenX Dynamic Price Updater.

Notes:

- On the product page, choosing attributes or changing the quantity
  labels the main price "Price" (retail) / "Your Price"
  (wholesale) in black (weight 800, matching the dynamic amount;
  template CSS should let the static amount inherit the price
  element size/colour, e.g. #productPrices .zenx-price{font-size:inherit;font-weight:800;color:#000})
  and replaces/hides the static top price with
  the updated amount when quantity or attributes change it, so only
  one Price shows (on a single unchanged item the dynamic line stays
  hidden and the static price remains; one-box amount on
  sold-by-the-box flooring
  reads "Price: $87.62/per box" with a small muted "/per box"
  suffix after the amount, like the "/sq ft" above it, and no
  quantity in parentheses), the Model line and the
  In Store quantity for the chosen variant. Call-for-price, free and
  MAP products are skipped for the dynamic price.
- Model/quantity updating reads variant rows from
  `products_options_stock` when that table exists; no variant-stock
  plugin is required, and nothing is written.
- Picture swapping on attribute select is **zenX Attribute Stock**, not
  this plugin.
- If the legacy Dynamic Price Updater is still enabled, zenX stands
  down — turn the legacy one off in Configuration > Dynamic Price
  Updater Config and zenX takes over (its settings were carried into
  zenX on install).
- Coming from zenX Attribute Stock v1.2.0: install this plugin **first**
  so it carries the dynamic-price settings over, then upgrade Attribute
  Stock to v1.2.1, which removes its copies.
- Uninstalling removes the admin page and settings only.
