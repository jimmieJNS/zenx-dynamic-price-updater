<?php
/**
 * zenX Dynamic Price Updater storefront auto-loader.
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}
$autoLoadConfig[78][] = [
    'autoType' => 'class',
    'loadFile' => 'observers/class.zenx_dynamic_price_updater_observer.php',
];
$autoLoadConfig[78][] = [
    'autoType' => 'classInstantiate',
    'className' => 'zenxDynamicPriceUpdaterObserver',
    'objectName' => 'zenxDynamicPriceUpdaterObserver',
];
