<?php
/**
 * zenX Dynamic Price Updater — dynamic price endpoint (v1.0.7).
 *
 * Original zenX clean-room code. Standalone replacement for the
 * legacy Dynamic Price Updater ajax behaviour: given a product,
 * a quantity and the chosen attributes, it returns the unit price and
 * total the cart would charge (special/sale price, quantity discounts,
 * attribute price modifiers including factor / quantity-price /
 * one-time / word / letter charges, wholesale price where the store
 * provides it), plus the exact variant's model and quantity when the
 * chosen combination has a variant row. Variant rows are read from
 * products_options_stock only when that table (and pos_model) exists;
 * this plugin does not require zenX Attribute Stock or any POSM.
 *
 * POST only, session securityToken required. Call-for-price, free and
 * MAP products are skipped, matching the storefront display rules.
 * While the legacy Dynamic Price Updater is still enabled this
 * endpoint stands down so the two never fight over the price display.
 */
class zcZenxDynamicPriceUpdater extends base
{
    private function p(): string
    {
        return defined('DB_PREFIX') ? DB_PREFIX : '';
    }

    private function setting(string $key, string $default = ''): string
    {
        if (defined($key)) {
            return (string)constant($key);
        }
        if (function_exists('zen_config')) {
            $v = zen_config($key);
            return $v === null ? $default : (string)$v;
        }
        return $default;
    }

    private function settingBool(string $key, bool $default): bool
    {
        return in_array(strtolower($this->setting($key, $default ? 'true' : 'false')),
            ['true', '1', 'yes', 'on'], true);
    }

    private function legacyDpuActive(): bool
    {
        if (strtolower($this->setting('DPU_STATUS', 'false')) !== 'true') {
            return false;
        }
        $dir = defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '';
        return $dir !== '' && is_file($dir . 'includes/classes/dynamic_price_updater.php');
    }

    private function hasColumn(string $table, string $column): bool
    {
        global $db;
        static $cache = [];
        $key = $table . '.' . $column;
        if (!isset($cache[$key])) {
            $r = $db->Execute("SHOW COLUMNS FROM " . $this->p() . $table
                . " LIKE '" . zen_db_input($column) . "'");
            $cache[$key] = !$r->EOF;
        }
        return $cache[$key];
    }

    private function hasTable(string $table): bool
    {
        global $db;
        static $cache = [];
        if (!isset($cache[$table])) {
            $r = $db->Execute("SHOW TABLES LIKE '" . $this->p() . zen_db_input($table) . "'");
            $cache[$table] = !$r->EOF;
        }
        return $cache[$table];
    }

    private function format(float $amount): string
    {
        global $currencies;
        if (!$this->settingBool('ZENX_DPU_SHOW_CURRENCY', true)
            && isset($currencies) && is_object($currencies)) {
            $code = $_SESSION['currency'] ?? (defined('DEFAULT_CURRENCY') ? DEFAULT_CURRENCY : 'USD');
            $rate = isset($currencies->currencies[$code]['value'])
                ? (float)$currencies->currencies[$code]['value'] : 1.0;
            $decimals = isset($currencies->currencies[$code]['decimal_places'])
                ? (int)$currencies->currencies[$code]['decimal_places'] : 2;
            $point = $currencies->currencies[$code]['decimal_point'] ?? '.';
            $thousands = $currencies->currencies[$code]['thousands_point'] ?? ',';
            return number_format($amount * $rate, $decimals, $point, $thousands);
        }
        return isset($currencies) && is_object($currencies)
            ? $currencies->format($amount) : number_format($amount, 2);
    }

    private function wholesale($retail, $wholesale): float
    {
        if (function_exists('zen_get_retail_or_wholesale_price')) {
            return (float)zen_get_retail_or_wholesale_price($retail, $wholesale);
        }
        return (float)$retail;
    }

    /**
     * POST: products_id, qty, id[option]=value (form field names),
     * securityToken. Returns the dynamic price payload as an array
     * (core ajax.php JSON-encodes it).
     */
    public function dynamicPrice(): array
    {
        global $db;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return ['ok' => false, 'error' => 'method', 'message' => 'POST required.'];
        }
        $token = (string)($_POST['securityToken'] ?? '');
        $sessionToken = (string)($_SESSION['securityToken'] ?? '');
        if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
            return ['ok' => false, 'error' => 'token',
                'message' => 'Your session expired. Please reload the page and try again.'];
        }
        if (!$this->settingBool('ZENX_DPU_ENABLED', true)
            || $this->legacyDpuActive()) {
            return ['ok' => false, 'error' => 'disabled', 'skip' => true];
        }
        $pid = isset($_POST['products_id']) ? (int)zen_get_prid($_POST['products_id']) : 0;
        $qty = isset($_POST['qty']) && is_numeric($_POST['qty']) ? (float)$_POST['qty'] : 1.0;
        if ($qty <= 0) {
            $qty = 1.0;
        }
        $qty = min($qty, 99999.0);
        if ($pid <= 0) {
            return ['ok' => false, 'error' => 'product'];
        }
        $mapCol = $this->hasColumn('products', 'map_enabled') ? ', map_enabled' : '';
        $wholesaleCol = $this->hasColumn('products', 'products_price_w')
            ? 'products_price_w' : '0 AS products_price_w';
        $prod = $db->Execute("SELECT products_id, products_model, products_price,"
            . " " . $wholesaleCol . ", products_weight, products_tax_class_id,"
            . " products_priced_by_attribute, products_discount_type, product_is_free,"
            . " products_quantity" . $mapCol
            . " FROM " . $this->p() . "products WHERE products_id = $pid"
            . " AND products_status = 1 LIMIT 1");
        if ($prod->EOF) {
            return ['ok' => false, 'error' => 'product'];
        }
        $p = $prod->fields;
        if ((string)$p['product_is_free'] === '1'
            || (function_exists('zen_get_products_price_is_call') && zen_get_products_price_is_call($pid))
            || (!empty($p['map_enabled']) && (int)$p['map_enabled'] === 1)) {
            return ['ok' => true, 'skip' => true];
        }

        // Chosen attributes, validated against this product's assignments.
        $chosen = [];   // option_id => value_id
        $texts = [];    // option_id => text value
        foreach ((array)($_POST['id'] ?? []) as $key => $value) {
            $k = (string)$key;
            if (str_starts_with($k, 'txt_')) {
                $oid = (int)substr($k, 4);
                if ($oid > 0 && is_string($value)) {
                    $texts[$oid] = mb_substr($value, 0, 1000);
                }
                continue;
            }
            if (str_contains($k, '_chk')) {
                [$oid, $vid] = array_map('intval', explode('_chk', $k, 2));
                if ($oid > 0 && $vid > 0) {
                    $chosen[$oid] = $vid;
                }
                continue;
            }
            $oid = (int)$k;
            $vid = is_array($value) ? (int)reset($value) : (int)$value;
            if ($oid > 0 && $vid > 0) {
                $chosen[$oid] = $vid;
            }
        }

        // Unit price, mirroring the core cart calculation.
        $rawPrice = $this->wholesale($p['products_price'], $p['products_price_w'] ?? 0);
        $pricedByAttr = (string)$p['products_priced_by_attribute'] === '1';
        $special = function_exists('zen_get_products_special_price')
            ? zen_get_products_special_price($pid) : false;
        $unit = $rawPrice;
        if ($special !== false && !$pricedByAttr) {
            $unit = (float)$special;
        }
        if ($pricedByAttr) {
            $unit = $special !== false ? (float)$special : $rawPrice;
        } elseif ((string)$p['products_discount_type'] !== '0'
            && function_exists('zen_get_products_discount_price_qty')) {
            $unit = (float)zen_get_products_discount_price_qty($pid, $qty);
        }
        $baseUnit = $special !== false && !$pricedByAttr ? (float)$special : $rawPrice;
        $weight = (float)$p['products_weight'];
        $onetime = 0.0;

        foreach ($chosen as $oid => $vid) {
            $attr = $db->Execute("SELECT * FROM " . $this->p() . "products_attributes"
                . " WHERE products_id = $pid AND options_id = $oid"
                . " AND options_values_id = $vid LIMIT 1");
            if ($attr->EOF) {
                continue;
            }
            $a = $attr->fields;
            $weight += ((string)($a['products_attributes_weight_prefix'] ?? '') === '-' ? -1 : 1)
                * (float)($a['products_attributes_weight'] ?? 0);
            if ((string)($a['product_attribute_is_free'] ?? '0') === '1'
                && function_exists('zen_get_products_price_is_free')
                && zen_get_products_price_is_free($pid)) {
                continue;
            }
            $attrPrice = $this->wholesale($a['options_values_price'],
                $a['options_values_price_w'] ?? 0);
            $attrId = (int)$a['products_attributes_id'];
            if ((string)$a['price_prefix'] === '-') {
                $unit -= (string)$a['attributes_discounted'] === '1'
                    && function_exists('zen_get_discount_calc')
                    ? (float)zen_get_discount_calc($pid, $attrId, $attrPrice, $qty)
                    : $attrPrice;
            } else {
                if ((string)$a['attributes_discounted'] === '1'
                    && function_exists('zen_get_discount_calc')) {
                    $base = $pricedByAttr ? $rawPrice : 0.0;
                    $unit += (float)zen_get_discount_calc($pid, $attrId, $attrPrice + $base, $qty) - $base;
                } else {
                    $unit += $attrPrice;
                }
            }
            // Factor / quantity-price charges (per unit).
            if ((float)($a['attributes_price_factor'] ?? 0) > 0
                && function_exists('zen_get_attributes_price_factor')
                && function_exists('zen_get_products_base_price')) {
                $unit += (float)zen_get_attributes_price_factor(
                    zen_get_products_base_price($pid),
                    $special !== false ? $special : zen_get_products_base_price($pid),
                    (float)$a['attributes_price_factor'],
                    (float)($a['attributes_price_factor_offset'] ?? 0));
            }
            if (!empty($a['attributes_qty_prices'])
                && function_exists('zen_get_attributes_qty_prices_onetime')) {
                $unit += (float)zen_get_attributes_qty_prices_onetime(
                    (string)$a['attributes_qty_prices'], $qty);
            }
            // One-time charges (once per line, not per unit).
            if ((float)($a['attributes_price_onetime'] ?? 0) > 0) {
                $onetime += (float)$a['attributes_price_onetime'];
            }
            if ((float)($a['attributes_price_factor_onetime'] ?? 0) > 0
                && function_exists('zen_get_attributes_price_factor')
                && function_exists('zen_get_products_base_price')) {
                $onetime += (float)zen_get_attributes_price_factor(
                    zen_get_products_base_price($pid),
                    $special !== false ? $special : zen_get_products_base_price($pid),
                    (float)$a['attributes_price_factor_onetime'],
                    (float)($a['attributes_price_factor_onetime_offset'] ?? 0));
            }
            if (!empty($a['attributes_qty_prices_onetime'])
                && function_exists('zen_get_attributes_qty_prices_onetime')) {
                $onetime += (float)zen_get_attributes_qty_prices_onetime(
                    (string)$a['attributes_qty_prices_onetime'], $qty);
            }
        }
        foreach ($texts as $oid => $text) {
            if (trim($text) === '') {
                continue;
            }
            $attr = $db->Execute("SELECT * FROM " . $this->p() . "products_attributes"
                . " WHERE products_id = $pid AND options_id = $oid LIMIT 1");
            if ($attr->EOF) {
                continue;
            }
            $a = $attr->fields;
            if (function_exists('zen_get_word_count_price')) {
                $unit += (float)zen_get_word_count_price($text,
                    (int)($a['attributes_price_words_free'] ?? 0),
                    (float)($a['attributes_price_words'] ?? 0));
            }
            if (function_exists('zen_get_letters_count_price')) {
                $unit += (float)zen_get_letters_count_price($text,
                    (int)($a['attributes_price_letters_free'] ?? 0),
                    (float)($a['attributes_price_letters'] ?? 0));
            }
        }

        $taxRate = 0.0;
        if (defined('DISPLAY_PRICE_WITH_TAX') && DISPLAY_PRICE_WITH_TAX === 'true'
            && function_exists('zen_get_tax_rate')) {
            $taxRate = (float)zen_get_tax_rate((int)$p['products_tax_class_id']);
        }
        $unitDisplay = $unit * (1 + $taxRate / 100);
        $totalDisplay = ($unit * $qty + $onetime) * (1 + $taxRate / 100);

        // Exact variant (model / qty) for the chosen combination, when
        // variant-stock tables are present on this store.
        $variant = null;
        if ($chosen && $this->hasTable('products_options_stock')
            && $this->hasTable('products_options_stock_attributes')) {
            $modelCol = $this->hasColumn('products_options_stock', 'pos_model')
                ? 'pos.pos_model' : "'' AS pos_model";
            $conds = [];
            foreach ($chosen as $oid => $vid) {
                $conds[] = "(posa.options_id = $oid AND posa.options_values_id = $vid)";
            }
            $r = $db->Execute("SELECT pos.pos_id, pos.products_quantity, " . $modelCol
                . ", COUNT(posa.pos_attribute_id) AS hits,"
                . " (SELECT COUNT(*) FROM " . $this->p() . "products_options_stock_attributes x"
                . "  WHERE x.pos_id = pos.pos_id) AS pairs"
                . " FROM " . $this->p() . "products_options_stock pos"
                . " INNER JOIN " . $this->p() . "products_options_stock_attributes posa"
                . " ON posa.pos_id = pos.pos_id"
                . " WHERE pos.products_id = $pid AND (" . implode(' OR ', $conds) . ")"
                . " GROUP BY pos.pos_id HAVING hits = " . count($chosen)
                . " AND pairs = " . count($chosen) . " LIMIT 1");
            if (!$r->EOF) {
                $variant = [
                    'model' => (string)($r->fields['pos_model'] ?? ''),
                    'qty' => (float)$r->fields['products_quantity'],
                ];
            }
        }

        return [
            'ok' => true,
            'skip' => false,
            'qty' => $qty,
            'unit' => round($unitDisplay, 4),
            'total' => round($totalDisplay, 4),
            'unitFormatted' => $this->format($unitDisplay),
            'totalFormatted' => $this->format($totalDisplay),
            'onetimeFormatted' => $onetime > 0
                ? $this->format($onetime * (1 + $taxRate / 100)) : '',
            'differs' => abs($qty - 1) > 0.0001 || abs($unit - $baseUnit) > 0.005
                || $onetime > 0,
            'weight' => round($weight, 4),
            'variant' => $variant,
        ];
    }
}
