<?php
/**
 * zenX Dynamic Price Updater — admin (Tools > zenX Dynamic Price Updater).
 * Settings for the standalone dynamic price / model / quantity updater.
 * Original zenX code.
 */
require 'includes/application_top.php';

function zdpu_e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function zdpu_link(string $params): string
{
    return htmlspecialchars(
        html_entity_decode(zen_href_link(FILENAME_ZENX_DYNAMIC_PRICE_UPDATER, $params), ENT_QUOTES, 'UTF-8'),
        ENT_QUOTES, 'UTF-8');
}
function zdpu_setting(string $key, string $default = ''): string
{
    if (defined($key)) return (string)constant($key);
    global $db;
    $p = defined('DB_PREFIX') ? DB_PREFIX : '';
    $r = $db->Execute("SELECT configuration_value FROM " . $p . "configuration"
        . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
    return $r->EOF ? $default : (string)$r->fields['configuration_value'];
}
function zdpu_bool(string $key, bool $default): bool
{
    return in_array(strtolower(zdpu_setting($key, $default ? 'true' : 'false')),
        ['true', '1', 'yes', 'on'], true);
}

$token = (string)($_SESSION['securityToken'] ?? '');
$action = (string)($_GET['action'] ?? '');

if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['securityToken']) || !hash_equals($token, (string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch', 'error');
    } else {
        global $db;
        $values = [];
        foreach (['ZENX_DPU_ENABLED', 'ZENX_DPU_UPDATE_MODEL', 'ZENX_DPU_UPDATE_QTY',
                  'ZENX_DPU_SHOW_CURRENCY', 'ZENX_DPU_SHOW_LOADING'] as $key) {
            $values[$key] = (($_POST[$key] ?? '') === 'true') ? 'true' : 'false';
        }
        foreach (['ZENX_DPU_PRICE_SELECTOR', 'ZENX_DPU_SECOND_PRICE_SELECTOR',
                  'ZENX_DPU_MODEL_SELECTOR', 'ZENX_DPU_WEIGHT_SELECTOR'] as $key) {
            $values[$key] = substr(trim((string)($_POST[$key] ?? '')), 0, 200);
        }
        $groupId = 0;
        $r = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Dynamic Price Updater' LIMIT 1");
        if (!$r->EOF) $groupId = (int)$r->fields['configuration_group_id'];
        foreach ($values as $key => $value) {
            $r = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
            if (!$r->EOF) {
                $db->Execute("UPDATE " . TABLE_CONFIGURATION
                    . " SET configuration_value = '" . zen_db_input($value) . "', last_modified = NOW()"
                    . " WHERE configuration_key = '" . zen_db_input($key) . "'");
            } elseif ($groupId > 0) {
                $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
                    . " (configuration_title, configuration_key, configuration_value,"
                    . " configuration_description, configuration_group_id, sort_order, date_added)"
                    . " VALUES ('" . zen_db_input($key) . "', '" . zen_db_input($key) . "', '"
                    . zen_db_input($value) . "', '', $groupId, 99, NOW())");
            }
        }
        $messageStack->add_session('zenX Dynamic Price Updater settings saved.', 'success');
    }
    zen_redirect(html_entity_decode(zen_href_link(FILENAME_ZENX_DYNAMIC_PRICE_UPDATER), ENT_QUOTES, 'UTF-8'));
}

$legacyDpu = strtolower(zdpu_setting('DPU_STATUS', 'false')) === 'true'
    && defined('DIR_FS_CATALOG')
    && is_file(DIR_FS_CATALOG . 'includes/classes/dynamic_price_updater.php');
global $db;
$p = defined('DB_PREFIX') ? DB_PREFIX : '';
$r = $db->Execute("SHOW TABLES LIKE '" . $p . "products_options_stock'");
$variantTable = !$r->EOF;
$check = static function (string $key, bool $default, string $label, string $help): void { ?>
    <div class="zdpu-row">
      <div class="zdpu-label"><label for="<?= $key ?>"><?= zdpu_e($label) ?></label>
        <span class="zdpu-help"><?= zdpu_e($help) ?></span></div>
      <div class="zdpu-field"><label class="zdpu-switch">
        <input type="checkbox" name="<?= $key ?>" value="true"
          id="<?= $key ?>"<?= zdpu_bool($key, $default) ? ' checked' : '' ?>>
        <span class="zdpu-badge <?= zdpu_bool($key, $default) ? 'on' : 'off' ?>"><?= zdpu_bool($key, $default) ? 'On' : 'Off' ?></span>
      </label></div>
    </div>
<?php };
$text = static function (string $key, string $default, string $label, string $help): void { ?>
    <div class="zdpu-row">
      <div class="zdpu-label"><label for="<?= $key ?>"><?= zdpu_e($label) ?></label>
        <span class="zdpu-help"><?= zdpu_e($help) ?></span></div>
      <div class="zdpu-field"><input type="text" id="<?= $key ?>" name="<?= $key ?>"
        value="<?= zdpu_e(zdpu_setting($key, $default)) ?>"></div>
    </div>
<?php };
$zdpuEnabled = zdpu_bool('ZENX_DPU_ENABLED', true);
?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zdpu{--zx-card:#fff;--zx-text:#1c2b3a;--zx-muted:#5b6b7b;--zx-border:#cfdbe6;--zx-head:#eef4fa;--zx-accent:#1769c2;--zx-input:#fff}
.zdpu form{display:block!important}
.zdpu h1{margin-bottom:8px}
.zdpu-badges{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px}
.zdpu-badge{display:inline-block;padding:3px 11px;border-radius:999px;font-weight:700;font-size:12px;border:1px solid var(--zx-border);background:var(--zx-head);color:var(--zx-text);text-decoration:none}
.zdpu-badge.on{background:#e9f9ef;color:#147a39;border-color:#1a9e4b}
.zdpu-badge.off{background:#eef2f6;color:#43586b}
.zdpu-badge.warn{background:#fff4e5;color:#92400e;border-color:#d97706}
.zdpu-card{background:var(--zx-card);color:var(--zx-text);border:1px solid var(--zx-border);border-radius:10px;padding:14px 16px;margin:0 0 14px}
.zdpu-card p{color:var(--zx-text)}
.zdpu-toolbar{position:sticky;top:0;z-index:30;background:var(--zx-card);border:1px solid var(--zx-border);border-radius:10px;padding:10px 12px;margin:0 0 14px;box-shadow:0 2px 8px rgba(0,0,0,.08)}
.zdpu-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 10px}
.zdpu-tab{appearance:none;border:1px solid var(--zx-accent);background:var(--zx-card);color:var(--zx-accent);border-radius:999px;padding:7px 15px;font-weight:700;cursor:pointer}
.zdpu-tab:hover{background:var(--zx-head)}
.zdpu-tab.active{background:var(--zx-accent);color:#fff}
.zdpu-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.zdpu-tools input[type=search]{flex:1 1 220px;max-width:420px;padding:7px 10px;border:1px solid var(--zx-border);border-radius:8px;background:var(--zx-input);color:var(--zx-text)}
.zdpu-unsaved{display:none;font-weight:700;color:#92400e}
.zdpu-unsaved.show{display:inline}
.zdpu-pane{display:none}
.zdpu-pane.active{display:block}
.zdpu.show-all .zdpu-pane{display:block}
.zdpu h2.zdpu-sec{font-size:17px;margin:0 0 4px;padding:8px 12px;background:var(--zx-head);color:var(--zx-text);border:1px solid var(--zx-border);border-radius:8px}
.zdpu-sec-help{color:var(--zx-muted);margin:8px 2px 12px}
.zdpu-row{display:grid;grid-template-columns:290px 1fr;gap:8px 18px;padding:10px 2px;border-bottom:1px solid var(--zx-border);align-items:start}
.zdpu-row:last-child{border-bottom:0}
.zdpu-label{font-weight:700;color:var(--zx-text)}
.zdpu-help{display:block;font-weight:400;color:var(--zx-muted);font-size:12px;margin-top:3px;line-height:1.45}
.zdpu-field input[type=text]{max-width:420px;width:100%;padding:7px 9px;border:1px solid var(--zx-border);border-radius:8px;background:var(--zx-input);color:var(--zx-text);box-sizing:border-box}
.zdpu-field label{font-weight:400;color:var(--zx-text)}
.zdpu-switch{display:inline-flex;gap:8px;align-items:center;cursor:pointer}
.zdpu-switch input[type=checkbox]{width:18px;height:18px}
.zdpu-empty{display:none}
@media(max-width:760px){.zdpu-row{grid-template-columns:1fr}}
@media (prefers-color-scheme:dark){
.zdpu{--zx-card:#232b35;--zx-text:#e8eef5;--zx-muted:#a9b8c7;--zx-border:#3d4c5e;--zx-head:#2b3644;--zx-accent:#5b9bd9;--zx-input:#1b222c}
.zdpu-badge.on{background:#14301f;color:#7ee2a3;border-color:#1a9e4b}
.zdpu-badge.off{background:#2b3644;color:#c3d2e0}
.zdpu-badge.warn{background:#3a2a12;color:#f5c177;border-color:#d97706}
.zdpu-tab.active{background:#2f6fb3;color:#fff}
.zdpu-unsaved{color:#f5c177}
}
html[data-theme="dark"] .zdpu,body.dark .zdpu,body.zenx-dark .zdpu{--zx-card:#232b35;--zx-text:#e8eef5;--zx-muted:#a9b8c7;--zx-border:#3d4c5e;--zx-head:#2b3644;--zx-accent:#5b9bd9;--zx-input:#1b222c}
html[data-theme="dark"] .zdpu .zdpu-badge.on,body.dark .zdpu .zdpu-badge.on,body.zenx-dark .zdpu .zdpu-badge.on{background:#14301f;color:#7ee2a3}
html[data-theme="dark"] .zdpu .zdpu-badge.off,body.dark .zdpu .zdpu-badge.off,body.zenx-dark .zdpu .zdpu-badge.off{background:#2b3644;color:#c3d2e0}
html[data-theme="dark"] .zdpu .zdpu-badge.warn,body.dark .zdpu .zdpu-badge.warn,body.zenx-dark .zdpu .zdpu-badge.warn{background:#3a2a12;color:#f5c177}
html[data-theme="dark"] .zdpu .zdpu-tab.active,body.dark .zdpu .zdpu-tab.active,body.zenx-dark .zdpu .zdpu-tab.active{background:#2f6fb3;color:#fff}
html[data-theme="dark"] .zdpu .zdpu-unsaved,body.dark .zdpu .zdpu-unsaved,body.zenx-dark .zdpu .zdpu-unsaved{color:#f5c177}
</style>
<noscript><style>.zdpu-pane{display:block}</style></noscript>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zdpu" id="zdpuWrap" data-default-tab="settings">
  <h1>zenX Dynamic Price Updater <span class="zdpu-badge">v1.0.8</span></h1>
  <div class="zdpu-badges">
    <span class="zdpu-badge <?= $zdpuEnabled ? 'on' : 'off' ?>">Module <?= $zdpuEnabled ? 'ON' : 'off' ?></span>
    <span class="zdpu-badge">9 settings</span>
    <?php if ($legacyDpu) { ?><span class="zdpu-badge warn">Legacy updater on — zenX standing down</span>
    <?php } else { ?><span class="zdpu-badge on">zenX active</span><?php } ?>
    <span class="zdpu-badge <?= $variantTable ? 'on' : 'off' ?>">Variant table <?= $variantTable ? 'present' : 'not present' ?></span>
  </div>
  <div class="zdpu-card">
    <p style="margin:0">On the product page, choosing attributes or changing the quantity
       labels the main price Price (retail) / Your Price (wholesale) in black and replaces the static/top price with the updated amount when quantity or attributes change it (the static price returns on a single unchanged item), the Model line and the In Store
       quantity for the chosen variant. Call-for-price, free and MAP products are skipped.
       Picture swapping on attribute select is zenX Attribute Stock, not this plugin.</p>
  </div>

  <?php if ($legacyDpu) { ?>
  <div class="alert alert-warning">Legacy Dynamic Price Updater is still enabled, so zenX
    stands down. Turn the legacy updater off (Configuration &gt; Dynamic Price Updater
    Config) and zenX takes over. Its settings were carried into the options below on install.</div>
  <?php } ?>
  <?php if (!$variantTable) { ?>
  <div class="alert alert-info">No variant-stock table (<code>products_options_stock</code>)
    on this store, so model/quantity updating has nothing to read — the dynamic price
    still updates.</div>
  <?php } ?>

  <div class="zdpu-toolbar">
    <nav class="zdpu-tabs" role="tablist" aria-label="Dynamic Price Updater sections">
      <button type="button" class="zdpu-tab" role="tab" data-zdpu-tab="settings">Settings</button>
      <button type="button" class="zdpu-tab" role="tab" data-zdpu-tab="selectors">Selectors</button>
      <button type="button" class="zdpu-tab" role="tab" data-zdpu-tab="help">Help</button>
    </nav>
    <div class="zdpu-tools">
      <input type="search" id="zdpuSearch" placeholder="Search settings…" aria-label="Search settings">
      <button type="button" class="btn btn-default" id="zdpuExpand">Expand all</button>
      <button type="button" class="btn btn-default" id="zdpuCollapse" style="display:none">Collapse to tabs</button>
      <span class="zdpu-unsaved" id="zdpuUnsaved">Unsaved changes</span>
      <button type="submit" form="zdpuForm" class="btn btn-primary" style="margin-left:auto">Save settings</button>
    </div>
  </div>

  <form id="zdpuForm" method="post" action="<?= zdpu_link('action=save_settings') ?>">
    <input type="hidden" name="securityToken" value="<?= zdpu_e($token) ?>">

    <section class="zdpu-pane zdpu-card" id="settings" role="tabpanel">
      <h2 class="zdpu-sec">Settings</h2>
      <p class="zdpu-sec-help">The on/off switches for the Price / Your Price label and the dynamic price, model and quantity updating.</p>
      <?php $check('ZENX_DPU_ENABLED', true, 'zenX Dynamic Price Updater enabled',
          'Master switch for the Price / Your Price label and dynamic price, model and quantity updating.'); ?>
      <?php $check('ZENX_DPU_UPDATE_MODEL', true, 'Update model on attribute select',
          'Show the chosen variant model/SKU in the Model line.'); ?>
      <?php $check('ZENX_DPU_UPDATE_QTY', true, 'Update quantity on attribute select',
          'Show the chosen variant quantity (In Store) under the price.'); ?>
      <?php $check('ZENX_DPU_SHOW_CURRENCY', true, 'Show currency symbols',
          'Include currency symbols in the updated price line.'); ?>
      <?php $check('ZENX_DPU_SHOW_LOADING', false, 'Show loading',
          'Fade the price block while the price is recalculated.'); ?>
    </section>

    <section class="zdpu-pane zdpu-card" id="selectors" role="tabpanel">
      <h2 class="zdpu-sec">Selectors</h2>
      <p class="zdpu-sec-help">CSS selectors for the price, model and weight blocks on the product page. The defaults fit the standard template.</p>
      <?php $text('ZENX_DPU_PRICE_SELECTOR', '#productPrices', 'Price selector',
          'Main price block the Price / Your Price label and updated line are added to/under.'); ?>
      <?php $text('ZENX_DPU_SECOND_PRICE_SELECTOR', '', 'Second price selector',
          'Optional second price block. Blank = one price location only.'); ?>
      <?php $text('ZENX_DPU_MODEL_SELECTOR', '', 'Model selector',
          'Blank = find the Model line automatically.'); ?>
      <?php $text('ZENX_DPU_WEIGHT_SELECTOR', '#productWeight', 'Weight selector',
          'Weight display updated with attribute weight, when present.'); ?>
    </section>
  </form>

  <section class="zdpu-pane zdpu-card" id="help" role="tabpanel">
    <h2 class="zdpu-sec">Help</h2>
    <p class="zdpu-sec-help">How the updater behaves on the product page, and where the same settings live.</p>
    <div class="zdpu-row"><div class="zdpu-label">One Price shows<span class="zdpu-help">Static and dynamic prices read in one style.</span></div>
      <div class="zdpu-field"><p style="margin:0">When quantity or attributes change the amount, the updated Price / Your Price line replaces the static top price. On a single unchanged item no dynamic line appears and the static price stays; go back to unchanged and it returns. It is never labelled &quot;Total&quot;.</p></div></div>
    <div class="zdpu-row"><div class="zdpu-label">Sold by the box<span class="zdpu-help">Flooring priced per square foot, sold per box.</span></div>
      <div class="zdpu-field"><p style="margin:0">The amount for exactly one box reads &quot;Price: $87.62/per box&quot; (&quot;Your Price&quot; wholesale), with the &quot;/per box&quot; as a small muted suffix after the amount. More than one box reads plain Price / Your Price.</p></div></div>
    <div class="zdpu-row"><div class="zdpu-label">Model and quantity<span class="zdpu-help">Read from the variant-stock table when it exists.</span></div>
      <div class="zdpu-field"><p style="margin:0">Variant model/quantity are read from <code>products_options_stock</code> only when that table exists — no variant-stock plugin is required, and nothing is written. Picture swapping on attribute select is zenX Attribute Stock, not this plugin.</p></div></div>
    <div class="zdpu-row"><div class="zdpu-label">Legacy updater<span class="zdpu-help">zenX stands down while the legacy one is enabled.</span></div>
      <div class="zdpu-field"><p style="margin:0">If the legacy Dynamic Price Updater is still enabled, turn it off in Configuration &gt; Dynamic Price Updater Config and zenX takes over; its settings were carried into zenX on install. The legacy files and settings are left in place.</p></div></div>
    <div class="zdpu-row"><div class="zdpu-label">Same settings elsewhere<span class="zdpu-help">Configuration menu mirror.</span></div>
      <div class="zdpu-field"><p style="margin:0">These settings also live in Configuration &gt; zenX Dynamic Price Updater. Saving here or there updates the same values.</p></div></div>
  </section>

  <p class="zdpu-empty" id="zdpuNoMatch">Nothing matches that search.</p>
</div>
<script>
(function(){
  var wrap=document.getElementById('zdpuWrap');
  var tabs=[].slice.call(document.querySelectorAll('.zdpu-tab'));
  var panes=[].slice.call(document.querySelectorAll('.zdpu-pane'));
  var search=document.getElementById('zdpuSearch');
  var expandBtn=document.getElementById('zdpuExpand');
  var collapseBtn=document.getElementById('zdpuCollapse');
  var current=wrap.getAttribute('data-default-tab')||'settings';
  function show(id){
    if(!panes.some(function(p){return p.id===id;})) id=wrap.getAttribute('data-default-tab')||'settings';
    current=id;
    wrap.classList.remove('show-all');
    expandBtn.style.display=''; collapseBtn.style.display='none';
    panes.forEach(function(p){p.style.display='';p.classList.toggle('active',p.id===id);});
    tabs.forEach(function(t){var on=t.getAttribute('data-zdpu-tab')===id;t.classList.toggle('active',on);t.setAttribute('aria-selected',on?'true':'false');});
  }
  tabs.forEach(function(t){t.addEventListener('click',function(){
    var id=t.getAttribute('data-zdpu-tab');
    if(search.value){search.value='';applySearch('');}
    if(history.replaceState) history.replaceState(null,'','#'+id); else location.hash=id;
    show(id);
  });});
  expandBtn.addEventListener('click',function(){
    wrap.classList.add('show-all');
    panes.forEach(function(p){p.classList.add('active');p.style.display='';});
    expandBtn.style.display='none'; collapseBtn.style.display='';
  });
  collapseBtn.addEventListener('click',function(){show(current);});
  function applySearch(q){
    q=(q||'').trim().toLowerCase();
    var rows=[].slice.call(document.querySelectorAll('.zdpu-row'));
    if(!q){
      rows.forEach(function(r){r.style.display='';});
      document.getElementById('zdpuNoMatch').style.display='none';
      show(current);
      return;
    }
    wrap.classList.add('show-all');
    expandBtn.style.display='none'; collapseBtn.style.display='';
    var any=false;
    panes.forEach(function(p){
      var hit=false;
      [].slice.call(p.querySelectorAll('.zdpu-row')).forEach(function(r){
        var m=r.textContent.toLowerCase().indexOf(q)>-1;
        r.style.display=m?'':'none';
        if(m) hit=true;
      });
      var headHit=(p.querySelector('.zdpu-sec')||{textContent:''}).textContent.toLowerCase().indexOf(q)>-1;
      if(headHit){hit=true;[].slice.call(p.querySelectorAll('.zdpu-row')).forEach(function(r){r.style.display='';});}
      p.classList.toggle('active',hit);
      p.style.display=hit?'':'none';
      if(hit) any=true;
    });
    document.getElementById('zdpuNoMatch').style.display=any?'none':'block';
  }
  search.addEventListener('input',function(){
    if(!search.value.trim()){panes.forEach(function(p){p.style.display='';});}
    applySearch(search.value);
  });
  var form=document.getElementById('zdpuForm');
  var dirty=false;
  function markDirty(){dirty=true;document.getElementById('zdpuUnsaved').classList.add('show');}
  if(form){
    form.addEventListener('input',markDirty);
    form.addEventListener('change',markDirty);
    form.addEventListener('submit',function(){dirty=false;});
  }
  window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
  window.addEventListener('hashchange',function(){show(location.hash.replace('#',''));});
  show(location.hash.replace('#','')||current);
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
