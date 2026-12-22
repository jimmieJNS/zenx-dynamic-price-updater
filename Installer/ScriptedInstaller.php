<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Dynamic Price Updater installer (v1.0.8).
 * Creates Configuration > zenX Dynamic Price Updater settings and the
 * Tools > zenX Dynamic Price Updater admin page. No tables are
 * created or changed; variant model/quantity are read from
 * products_options_stock only when that table already exists.
 *
 * Settings are carried, in priority order, from:
 *  1. zenX Attribute Stock v1.2.0's dynamic-price settings
 *     (ZENX_ATTRIBUTE_STOCK_CATALOG_*), where present — Attribute
 *     Stock v1.2.1 removes those keys on its upgrade once this
 *     plugin is installed, so install this plugin first;
 *  2. the legacy Dynamic Price Updater (DPU_*), where present and
 *     the zenX key is still at its shipped default.
 * The legacy updater's files/config are left in place; this plugin
 * stands down while it is enabled.
 * Uninstall removes the page and settings only.
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    private function installSettings(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';

        $bool = "zen_cfg_select_option(['true', 'false'], ";
        $settings = [
            'ZENX_DPU_ENABLED' => ['zenX Dynamic Price Updater Enabled', 'true',
                'Master switch. On the product page, choosing attributes or changing quantity labels the main price Price (retail) / Your Price (wholesale) in black and updates that line when quantity or attributes change the amount (replaces the legacy Dynamic Price Updater; stands down while that is enabled). Call-for-price, free and MAP products are skipped.', $bool],
            'ZENX_DPU_UPDATE_MODEL' => ['Update Model On Attribute Select', 'true',
                'Show the chosen variant model/SKU in the product Model line; restores the base model when no exact variant is chosen. Needs variant-stock rows (products_options_stock).', $bool],
            'ZENX_DPU_UPDATE_QTY' => ['Update Quantity On Attribute Select', 'true',
                'Show the chosen variant quantity (In Store) under the price; a partial selection shows the matching variants total. Needs variant-stock rows (products_options_stock).', $bool],
            'ZENX_DPU_PRICE_SELECTOR' => ['Price Selector', '#productPrices',
                'CSS selector of the main price block the updated Price / Your Price line is added under.', null],
            'ZENX_DPU_SECOND_PRICE_SELECTOR' => ['Second Price Selector', '',
                'Optional CSS selector of a second price block that also gets the updated Price / Your Price line. Blank = one price location only.', null],
            'ZENX_DPU_MODEL_SELECTOR' => ['Model Selector', '',
                'CSS selector of the Model line. Blank = find the Model line automatically.', null],
            'ZENX_DPU_WEIGHT_SELECTOR' => ['Weight Selector', '#productWeight',
                'CSS selector of the weight display, updated with attribute weight when present.', null],
            'ZENX_DPU_SHOW_LOADING' => ['Show Loading', 'false',
                'Fade the price block while the price is recalculated.', $bool],
            'ZENX_DPU_SHOW_CURRENCY' => ['Show Currency Symbols', 'true',
                'Include currency symbols in the updated price line.', $bool],
        ];

        // Values carried from Attribute Stock v1.2.0 (newest source:
        // wins outright where present) and from legacy DPU (fills
        // only keys still at default, and only where Attribute Stock
        // had nothing to carry).
        $asMap = [
            'ZENX_ATTRIBUTE_STOCK_CATALOG_DYNAMIC_PRICE' => 'ZENX_DPU_ENABLED',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_UPDATE_MODEL' => 'ZENX_DPU_UPDATE_MODEL',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_UPDATE_QTY' => 'ZENX_DPU_UPDATE_QTY',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_PRICE_SELECTOR' => 'ZENX_DPU_PRICE_SELECTOR',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_SECOND_PRICE_SELECTOR' => 'ZENX_DPU_SECOND_PRICE_SELECTOR',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_MODEL_SELECTOR' => 'ZENX_DPU_MODEL_SELECTOR',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_WEIGHT_SELECTOR' => 'ZENX_DPU_WEIGHT_SELECTOR',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_DYNAMIC_SHOW_LOADING' => 'ZENX_DPU_SHOW_LOADING',
            'ZENX_ATTRIBUTE_STOCK_CATALOG_DYNAMIC_SHOW_CURRENCY' => 'ZENX_DPU_SHOW_CURRENCY',
        ];
        $asValues = [];
        foreach ($asMap as $asKey => $zenxKey) {
            $r = $db->Execute("SELECT configuration_value FROM " . $configTable
                . " WHERE configuration_key = '" . $asKey . "' LIMIT 1");
            if (!$r->EOF) {
                $asValues[$zenxKey] = (string)$r->fields['configuration_value'];
            }
        }
        $dpuValues = [];
        foreach (['DPU_STATUS' => 'ZENX_DPU_ENABLED',
                  'DPU_SHOW_QUANTITY' => 'ZENX_DPU_UPDATE_QTY',
                  'DPU_SHOW_LOADING_IMAGE' => 'ZENX_DPU_SHOW_LOADING',
                  'DPU_SHOW_CURRENCY_SYMBOLS' => 'ZENX_DPU_SHOW_CURRENCY']
                 as $dpuKey => $zenxKey) {
            $r = $db->Execute("SELECT configuration_value FROM " . $configTable
                . " WHERE configuration_key = '" . $dpuKey . "' LIMIT 1");
            if (!$r->EOF) {
                $dpuValues[$zenxKey] = (string)$r->fields['configuration_value'];
            }
        }
        foreach (['DPU_PRICE_ELEMENT_ID' => 'ZENX_DPU_PRICE_SELECTOR',
                  'DPU_WEIGHT_ELEMENT_ID' => 'ZENX_DPU_WEIGHT_SELECTOR',
                  'DPU_SECOND_PRICE' => 'ZENX_DPU_SECOND_PRICE_SELECTOR']
                 as $dpuKey => $zenxKey) {
            $r = $db->Execute("SELECT configuration_value FROM " . $configTable
                . " WHERE configuration_key = '" . $dpuKey . "' LIMIT 1");
            if (!$r->EOF && trim((string)$r->fields['configuration_value']) !== '') {
                $v = trim((string)$r->fields['configuration_value']);
                $dpuValues[$zenxKey] = ($v[0] === '#' || $v[0] === '.' || str_contains($v, ' '))
                    ? $v : '#' . $v;
            }
        }

        // Reuse the existing group on upgrade/reinstall.
        $existingGroup = $db->Execute("SELECT configuration_group_id FROM " . $groupTable
            . " WHERE configuration_group_title = 'zenX Dynamic Price Updater'"
            . " ORDER BY configuration_group_id LIMIT 1");
        $groupId = !$existingGroup->EOF
            ? (int)$existingGroup->fields['configuration_group_id']
            : $this->addConfigurationGroup([
                'configuration_group_title' => 'zenX Dynamic Price Updater',
                'configuration_group_description' => 'Price / Your Price label, model and quantity on the product page',
                'visible' => 1,
            ]);
        $sort = 1;
        foreach ($settings as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            $this->addConfigurationKey($key, $properties);
        }
        $db->Execute("UPDATE " . $configTable
            . " SET configuration_group_id = " . (int)$groupId
            . " WHERE configuration_key LIKE 'ZENX_DPU_%'");
        foreach ($dpuValues as $key => $value) {
            if (!isset($settings[$key]) || isset($asValues[$key])) continue;
            $cur = $db->Execute("SELECT configuration_value FROM " . $configTable
                . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
            if (!$cur->EOF && (string)$cur->fields['configuration_value'] === (string)$settings[$key][1]) {
                $db->Execute("UPDATE " . $configTable
                    . " SET configuration_value = '" . zen_db_input($value) . "', last_modified = NOW()"
                    . " WHERE configuration_key = '" . zen_db_input($key) . "'");
            }
        }
        foreach ($asValues as $key => $value) {
            if (!isset($settings[$key])) continue;
            $db->Execute("UPDATE " . $configTable
                . " SET configuration_value = '" . zen_db_input($value) . "', last_modified = NOW()"
                . " WHERE configuration_key = '" . zen_db_input($key) . "'");
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('toolsZenxDynamicPriceUpdater')) {
                zen_register_admin_page('toolsZenxDynamicPriceUpdater', 'BOX_TOOLS_ZENX_DYNAMIC_PRICE_UPDATER',
                    'FILENAME_ZENX_DYNAMIC_PRICE_UPDATER', '', 'tools', 'Y', 23);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('toolsZenxDynamicPriceUpdater','BOX_TOOLS_ZENX_DYNAMIC_PRICE_UPDATER','FILENAME_ZENX_DYNAMIC_PRICE_UPDATER','','tools','Y',23)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'toolsZenxDynamicPriceUpdater')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'toolsZenxDynamicPriceUpdater')");
    }

    protected function executeInstall()
    {
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['toolsZenxDynamicPriceUpdater']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'toolsZenxDynamicPriceUpdater'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'toolsZenxDynamicPriceUpdater'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_DPU_%'");
        $db->Execute("DELETE FROM " . $groupTable . " WHERE configuration_group_title = 'zenX Dynamic Price Updater'");
        parent::executeUninstall();
    }
}
