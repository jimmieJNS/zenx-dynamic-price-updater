<?php
/**
 * zenX Dynamic Price Updater — storefront observer (v1.0.7).
 *
 * Original zenX clean-room code. Standalone dynamic price updater:
 * on the product page, choosing attributes or changing the quantity
 * labels the main price "Price" for retail / not-logged-in shoppers
 * and "Your Price" for wholesale shoppers (black label; a main
 * display that already carries Retail Price / Your Price labels is
 * left alone), and when quantity or attributes change the amount,
 * shows that same black label with the updated amount under the
 * main price (cart-mirroring math via the
 * zcZenxDynamicPriceUpdater ajax endpoint; never "Total", no
 * quantity in parentheses, and nothing extra on a single
 * unchanged item; on sold-by-the-box flooring the amount for
 * exactly one box reads "Price: $87.62/per box" with the
 * "/per box" as a small muted suffix after the amount, like the
 * "/sq ft" on the main price line above it),
 * updates the Model
 * line and the In Store quantity to the chosen variant, and updates
 * the weight display when present.
 *
 * Variant model/quantity are read from products_options_stock only
 * when that table exists — this plugin does not require zenX
 * Attribute Stock or any POSM, and never writes variant data.
 * Picture swapping on attribute select is zenX Attribute Stock's job,
 * not this plugin's.
 *
 * Safety: while the legacy Dynamic Price Updater is still enabled
 * this plugin stands down, so the two never fight over the price
 * display; turn the legacy one off and zenX takes over.
 * Call-for-price, free and MAP products are skipped for the price
 * price line (model/quantity still update).
 */
class zenxDynamicPriceUpdaterObserver extends base
{
    public bool $enabled = false;

    public function __construct()
    {
        if (!$this->settingBool('ZENX_DPU_ENABLED', true) || $this->legacyDpuActive()) {
            return;
        }
        $this->enabled = true;
        $this->attach($this, ['NOTIFY_HTML_HEAD_END']);
    }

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

    /** Legacy Dynamic Price Updater still driving the price display? */
    private function legacyDpuActive(): bool
    {
        if (strtolower($this->setting('DPU_STATUS', 'false')) !== 'true') {
            return false;
        }
        $dir = defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '';
        return $dir !== '' && is_file($dir . 'includes/classes/dynamic_price_updater.php');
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

    /** Wholesale shopper? (logged-in wholesale account) */
    private function isWholesale(): bool
    {
        return class_exists('Customer')
            && method_exists('Customer', 'isWholesaleCustomer')
            && Customer::isWholesaleCustomer();
    }

    /**
     * Sq ft per box when this product is sold by the box, else 0.
     * Box detection is the store's own: the template helpers
     * (zenx_is_box_product / jns_is_box_product, calculator mode 2
     * on the master category or an ancestor) when loaded, else the
     * same calculator_mode column read directly. Coverage is the
     * order units when set, else the order minimum. A plain
     * minimum-order quantity on a non-box product is NOT a box.
     */
    private function boxCoverage(array $prod): float
    {
        $units = (float)($prod['products_quantity_order_units'] ?? 0);
        $min = (float)($prod['products_quantity_order_min'] ?? 0);
        $coverage = $units > 1 ? $units : $min;
        if ($coverage <= 1) {
            return 0.0;
        }
        foreach (['zenx_is_box_product', 'jns_is_box_product'] as $fn) {
            if (function_exists($fn)) {
                return $fn($prod) ? $coverage : 0.0;
            }
        }
        if (!$this->hasColumn('categories_description', 'calculator_mode')) {
            return 0.0;
        }
        global $db;
        $cat = (int)($prod['master_categories_id'] ?? 0);
        for ($depth = 0; $cat > 0 && $depth < 20; $depth++) {
            $r = $db->Execute("SELECT cd.calculator_mode, c.parent_id"
                . " FROM " . $this->p() . "categories c"
                . " LEFT JOIN " . $this->p() . "categories_description cd"
                . " ON cd.categories_id = c.categories_id"
                . " WHERE c.categories_id = $cat LIMIT 1");
            if ($r->EOF) {
                break;
            }
            if ((int)($r->fields['calculator_mode'] ?? 0) === 2) {
                return $coverage;
            }
            $cat = (int)($r->fields['parent_id'] ?? 0);
        }
        return 0.0;
    }

    protected function notify_html_head_end(&$class, string $e, $currentPageBase = null): void
    {
        $pid = isset($_GET['products_id']) ? (int)zen_get_prid($_GET['products_id']) : 0;
        if ($pid <= 0) {
            return;
        }
        $page = (string)($currentPageBase ?? ($GLOBALS['current_page_base'] ?? ''));
        if ($page !== '' && function_exists('zen_get_info_page') && $page !== zen_get_info_page($pid)) {
            return;
        }
        global $db;
        $updateModel = $this->settingBool('ZENX_DPU_UPDATE_MODEL', true);
        $updateQty = $this->settingBool('ZENX_DPU_UPDATE_QTY', true);
        $mapCol = $this->hasColumn('products', 'map_enabled') ? ', map_enabled' : '';
        $prod = $db->Execute("SELECT products_model, product_is_free, master_categories_id, products_quantity_order_min, products_quantity_order_units" . $mapCol
            . " FROM " . $this->p() . "products"
            . " WHERE products_id = $pid AND products_status = 1 LIMIT 1");
        if ($prod->EOF) {
            return;
        }
        $dynamic = !((string)$prod->fields['product_is_free'] === '1'
            || (function_exists('zen_get_products_price_is_call') && zen_get_products_price_is_call($pid))
            || (!empty($prod->fields['map_enabled']) && (int)$prod->fields['map_enabled'] === 1));

        // Variant rows (model / qty per combination), when present.
        $variants = [];
        if (($updateModel || $updateQty)
            && $this->hasTable('products_options_stock')
            && $this->hasTable('products_options_stock_attributes')) {
            $modelCol = $this->hasColumn('products_options_stock', 'pos_model')
                ? 'pos.pos_model' : "'' AS pos_model";
            $r = $db->Execute("SELECT pos.pos_id, pos.products_quantity, " . $modelCol
                . ", posa.options_id, posa.options_values_id"
                . " FROM " . $this->p() . "products_options_stock pos"
                . " INNER JOIN " . $this->p() . "products_options_stock_attributes posa"
                . " ON posa.pos_id = pos.pos_id"
                . " WHERE pos.products_id = $pid ORDER BY pos.pos_id");
            $byId = [];
            while (!$r->EOF) {
                $posId = (int)$r->fields['pos_id'];
                if (!isset($byId[$posId])) {
                    $byId[$posId] = [
                        'pairs' => [],
                        'qty' => (float)$r->fields['products_quantity'],
                        'model' => (string)($r->fields['pos_model'] ?? ''),
                    ];
                }
                $byId[$posId]['pairs'][(int)$r->fields['options_id']] = (int)$r->fields['options_values_id'];
                $r->MoveNext();
            }
            $variants = array_values($byId);
        }
        if (!$variants) {
            $updateModel = false;
            $updateQty = false;
        }
        if (!$dynamic && !$updateModel && !$updateQty) {
            return;
        }
        $priceLabel = $this->isWholesale()
            ? (defined('ZENX_DPU_TEXT_YOUR_PRICE')
                ? ZENX_DPU_TEXT_YOUR_PRICE : 'Your Price')
            : (defined('ZENX_DPU_TEXT_PRICE')
                ? ZENX_DPU_TEXT_PRICE : 'Price');
        $config = [
            'dynamicPrice' => $dynamic,
            'updateModel' => $updateModel,
            'updateQty' => $updateQty,
            'priceSelector' => $this->setting('ZENX_DPU_PRICE_SELECTOR', '#productPrices'),
            'secondPriceSelector' => $this->setting('ZENX_DPU_SECOND_PRICE_SELECTOR', ''),
            'modelSelector' => $this->setting('ZENX_DPU_MODEL_SELECTOR', ''),
            'weightSelector' => $this->setting('ZENX_DPU_WEIGHT_SELECTOR', '#productWeight'),
            'showLoading' => $this->settingBool('ZENX_DPU_SHOW_LOADING', false),
            'ajaxUrl' => defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG . 'ajax.php' : 'ajax.php',
            'token' => (string)($_SESSION['securityToken'] ?? ''),
            'productsId' => $pid,
            'priceLabel' => $priceLabel,
            'perBoxSuffix' => '/'
                . (defined('ZENX_DPU_TEXT_PER_BOX')
                    ? ZENX_DPU_TEXT_PER_BOX : 'per box'),
            'boxCoverage' => $dynamic ? $this->boxCoverage($prod->fields) : 0,
            'inStoreLabel' => defined('ZENX_DPU_TEXT_IN_STORE')
                ? ZENX_DPU_TEXT_IN_STORE : 'In Store',
            'modelLabel' => defined('ZENX_DPU_TEXT_MODEL')
                ? ZENX_DPU_TEXT_MODEL : 'Model',
        ];
        echo '<script>window.zenxDynamicPriceUpdater=' . json_encode(
            ['variants' => $variants, 'config' => $config],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ";</script>\n";
        echo '<script>' . $this->productPageJs() . "</script>\n";
    }

    private function productPageJs(): string
    {
        return <<<'JS'
(function(){
  var data = window.zenxDynamicPriceUpdater; if(!data) return;
  var cfg = data.config || {};
  function fields(){
    var out = {};
    document.querySelectorAll('select[name^="id["], input[type="radio"][name^="id["], input[type="checkbox"][name^="id["]').forEach(function(el){
      var m = el.name.match(/^id\[(\d+)(?:_chk(\d+))?\]/); if(!m) return;
      (out[m[1]] = out[m[1]] || []).push(el);
    });
    return out;
  }
  function chosen(f){
    var sel = {};
    Object.keys(f).forEach(function(oid){
      f[oid].forEach(function(el){
        if(el.tagName === 'SELECT' && el.value) sel[oid] = parseInt(el.value,10);
        if((el.type === 'radio' || el.type === 'checkbox') && el.checked){
          var m = el.name.match(/_chk(\d+)\]/);
          sel[oid] = m ? parseInt(m[1],10) : parseInt(el.value,10);
        }
      });
    });
    return sel;
  }
  function consistent(variant, sel){
    return Object.keys(sel).every(function(oid){
      return variant.pairs[oid] === sel[oid];
    });
  }
  function exactVariant(sel){
    return data.variants.filter(function(v){
      var keys = Object.keys(v.pairs);
      return keys.length && keys.length === Object.keys(sel).length
        && keys.every(function(oid){ return sel[oid] === v.pairs[oid]; });
    })[0] || null;
  }
  function matchingQty(sel){
    var rows = data.variants.filter(function(v){ return consistent(v, sel); });
    if(!rows.length) return null;
    return rows.reduce(function(sum, v){ return sum + v.qty; }, 0);
  }
  function fmtQty(q){ return String(Math.round(q * 100) / 100).replace(/\.?0+$/, ''); }

  // ---- model + quantity display ----
  var modelEl = null, modelOriginal = null;
  function findModelEl(){
    if(modelEl) return modelEl;
    if(cfg.modelSelector) modelEl = document.querySelector(cfg.modelSelector);
    if(!modelEl){
      var nodes = document.querySelectorAll('p, div, span, li');
      for(var i = 0; i < nodes.length; i++){
        var t = (nodes[i].textContent || '').trim();
        if(nodes[i].children.length === 0 && /^Model:\s*\S/.test(t) && t.length < 80){
          modelEl = nodes[i]; break;
        }
      }
    }
    if(modelEl) modelOriginal = modelEl.textContent;
    return modelEl;
  }
  function updateModelQty(sel, exact){
    if(cfg.updateModel){
      var el = findModelEl();
      if(el){
        el.textContent = (exact && exact.model)
          ? cfg.modelLabel + ': ' + exact.model : modelOriginal;
        el.setAttribute('data-zenx-variant-model', exact && exact.model ? exact.model : '');
      }
    }
    if(cfg.updateQty){
      var box = document.getElementById('zenx-dpu-qty');
      if(!box){
        box = document.createElement('div');
        box.id = 'zenx-dpu-qty'; box.className = 'zenx-dpu-qty small text-muted';
        var price = cfg.priceSelector ? document.querySelector(cfg.priceSelector) : null;
        if(price && price.parentNode) price.parentNode.insertBefore(box, price.nextSibling);
        else {
          var first = document.querySelector('select[name^="id["], input[name^="id["]');
          var form = first ? first.closest('form') : null;
          if(form) form.appendChild(box);
        }
      }
      if(box){
        var text = '';
        if(data.variants.length && Object.keys(sel).length){
          var q = exact ? exact.qty : matchingQty(sel);
          if(q !== null && q !== undefined)
            text = cfg.inStoreLabel + ': ' + fmtQty(q);
        }
        box.textContent = text;
        box.style.display = text ? '' : 'none';
        box.setAttribute('data-zenx-variant-qty',
          exact ? fmtQty(exact.qty) : '');
      }
    }
  }

  // ---- dynamic price ----
  var priceTimer = null, priceSeq = 0;
  function qtyValue(){
    var input = document.querySelector('input[name="cart_quantity"]');
    var q = input ? parseFloat(input.value) : 1;
    return isFinite(q) && q > 0 ? q : 1;
  }
  function labelMainPrice(){
    if(!cfg.dynamicPrice || !cfg.priceSelector) return;
    var el = document.querySelector(cfg.priceSelector);
    if(!el || el.querySelector('[data-zenx-dpu-main-label]')) return;
    var text = (el.textContent || '').trim();
    // Already labelled (wholesale Retail Price / Your Price stack,
    // Starting at, etc.) or no amount to label: leave it alone.
    if(!/\d/.test(text) || /^(price|your price|retail price|starting at|was|now)\b/i.test(text)) return;
    var label = document.createElement('span');
    label.className = 'zenx-dpu-main-label';
    label.setAttribute('data-zenx-dpu-main-label', '1');
    label.style.color = '#000000';
    label.style.fontWeight = '800';
    label.textContent = cfg.priceLabel + ': ';
    el.insertBefore(label, el.firstChild);
  }
  function staticPrice(el){
    var stat = el.querySelector('[data-zenx-dpu-static-price]');
    if(stat) return stat;
    stat = document.createElement('span');
    stat.setAttribute('data-zenx-dpu-static-price', '1');
    Array.prototype.slice.call(el.childNodes).forEach(function(node){
      if(node.nodeType === 1 && node.hasAttribute('data-zenx-dynamic-price')) return;
      stat.appendChild(node);
    });
    el.insertBefore(stat, el.firstChild);
    return stat;
  }
  function setPriceLine(html){
    [cfg.priceSelector, cfg.secondPriceSelector].forEach(function(selector){
      if(!selector) return;
      var el = document.querySelector(selector); if(!el) return;
      var stat = staticPrice(el);
      var line = el.querySelector('[data-zenx-dynamic-price]');
      if(!html){
        if(line) line.remove();
        stat.style.display = '';
        return;
      }
      if(!line){
        line = document.createElement('div');
        line.className = 'zenx-dpu-price-line';
        line.style.color = '#000000';
        line.style.fontWeight = '800';
        line.setAttribute('data-zenx-dynamic-price', '1');
        el.appendChild(line);
      }
      line.innerHTML = html;
      // Dynamic amount replaces the static/top price; a single
      // unchanged item never reaches here, so its price stays.
      stat.style.display = 'none';
    });
  }
  function updatePrice(){
    if(!cfg.dynamicPrice) return;
    clearTimeout(priceTimer);
    priceTimer = setTimeout(function(){
      var seq = ++priceSeq;
      var body = new URLSearchParams();
      body.append('securityToken', cfg.token || '');
      body.append('products_id', cfg.productsId);
      body.append('qty', qtyValue());
      document.querySelectorAll('select[name^="id["], input[name^="id["]').forEach(function(el){
        if((el.type === 'radio' || el.type === 'checkbox') && !el.checked) return;
        if(el.value === '' || el.value === undefined) return;
        body.append(el.name, el.value);
      });
      var priceEl = cfg.priceSelector ? document.querySelector(cfg.priceSelector) : null;
      if(cfg.showLoading && priceEl) priceEl.style.opacity = '0.55';
      fetch(cfg.ajaxUrl + '?act=zenxDynamicPriceUpdater&method=dynamicPrice', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
        body: body.toString(),
        credentials: 'same-origin'
      }).then(function(r){ return r.json(); }).then(function(res){
        if(priceEl) priceEl.style.opacity = '';
        if(seq !== priceSeq || !res || !res.ok || res.skip){ if(res && res.skip) setPriceLine(''); return; }
        if(!res.differs){ setPriceLine(''); }
        else {
          var oneBox = cfg.boxCoverage > 1
            && Math.abs(res.qty - cfg.boxCoverage) < 0.01;
          var html = cfg.priceLabel + ': <strong style="font-weight:800">' + res.totalFormatted + '</strong>';
          if(oneBox) html += '<span class="zenx-unit"'
            + ' style="color:#6c757d;font-size:.85rem;font-weight:400;margin-left:.15rem">'
            + (cfg.perBoxSuffix || '/per box') + '</span>';
          if(res.onetimeFormatted) html += ' <span>(incl. one-time '
            + res.onetimeFormatted + ')</span>';
          setPriceLine(html);
        }
        if(cfg.weightSelector && res.weight !== undefined){
          var w = document.querySelector(cfg.weightSelector);
          if(w && /\d/.test(w.textContent || ''))
            w.textContent = w.textContent.replace(/[\d.,]+/, fmtQty(res.weight));
        }
        document.dispatchEvent(new CustomEvent('zenx:dynamic-price', {detail: res}));
      }).catch(function(){ if(priceEl) priceEl.style.opacity = ''; });
    }, 200);
  }

  function refresh(){
    var sel = chosen(fields());
    updateModelQty(sel, exactVariant(sel));
    updatePrice();
  }
  document.addEventListener('DOMContentLoaded', function(){
    labelMainPrice();
    document.addEventListener('change', function(ev){
      var name = (ev.target && ev.target.name) || '';
      if(/^id\[/.test(name) || name === 'cart_quantity') refresh();
    });
    document.addEventListener('input', function(ev){
      var name = (ev.target && ev.target.name) || '';
      if(name === 'cart_quantity' || /^id\[txt_/.test(name)) updatePrice();
    });
    refresh();
  });
})();
JS;
    }
}
