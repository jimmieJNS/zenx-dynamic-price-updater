<?php
// Variant-stock table is read only when it already exists; name only.
if (!defined('TABLE_PRODUCTS_OPTIONS_STOCK')) {
    define('TABLE_PRODUCTS_OPTIONS_STOCK', DB_PREFIX . 'products_options_stock');
}
