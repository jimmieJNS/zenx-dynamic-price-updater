# zenX Dynamic Price Updater v1.0.8

Standalone dynamic price updater for Zen Cart 2.2.2 / 2.2.3.
Encapsulated plugin, no core edits.

## What it does

- **Dynamic price** — on the product page, choosing attributes or
  changing the quantity labels the main price **Price** for retail shoppers and
  **Your Price** for wholesale shoppers (black label, weight 800,
  same size/weight/colour as the dynamic amount so static and
  dynamic prices read in one style), and replaces
  the static/top price with the updated amount when quantity or
  attributes change it — only one Price shows (nothing extra on a
  single unchanged item, whose static price stays; never labelled
  "Total"; no quantity in parentheses).
  On sold-by-the-box flooring the amount for one box reads
  **Price: $87.62/per box** (**Your Price** wholesale), with the
  "/per box" as a small muted suffix after the amount, like the
  "/sq ft" on the main price line above it. The math
  mirrors the cart: special/sale price, quantity discounts, attribute
  modifiers including factor / quantity-price / one-time / word / letter
  charges, wholesale price where the store provides it, tax display and
  currency formatting. Call-for-price, free and MAP products are skipped.
  One price location by default; an optional second price selector is
  configurable, as are model/weight selectors for other templates.
- **Model + quantity on select** — when the chosen combination has a
  variant row, the Model line and the In Store quantity update to that
  variant; a partial selection shows the matching variants' total
  quantity. Variant rows are read from `products_options_stock` only
  when that table exists — this plugin does **not** require zenX
  Attribute Stock or any POSM, and never writes variant data.
- **Not picture swapping** — swapping the main picture on attribute
  select is zenX Attribute Stock's job, not this plugin's.
- **Legacy Dynamic Price Updater** — its settings are carried into the
  zenX equivalents on install, and zenX stands down while the legacy
  updater is still enabled: turn the legacy one off
  (Configuration > Dynamic Price Updater Config) and zenX takes over.
  The legacy files/config are left in place.
- **Upgrading from zenX Attribute Stock v1.2.0** — install this plugin
  first: it carries Attribute Stock's dynamic-price settings into its
  own `ZENX_DPU_*` keys, then Attribute Stock v1.2.1 removes its copies
  on upgrade.

## Install

Copy `ZenxDynamicPriceUpdater` into `zc_plugins/`, then
Admin > Modules > Plugin Manager > zenX Dynamic Price Updater > Install.
Settings: Tools > zenX Dynamic Price Updater (also
Configuration > zenX Dynamic Price Updater). The Tools page is tabbed
(Settings / Selectors / Help) with settings search, expand/collapse,
a sticky save bar and an unsaved-changes warning (v1.0.8 admin layout
cleanup only — no config or price behaviour changes).

Uninstall removes the admin page and settings only.
