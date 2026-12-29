<?php
/** Catalog editing only. Purchased benefits and provider order bindings are unchanged. */
if(!defined('access')) exit;

function vipshopSubmittedProducts(array $post): array {
    if(($post['vipshop_form_complete'] ?? null) !== '1') throw new DomainException('The settings form was incomplete. Reload the page and enable JavaScript before saving.');
    if(array_key_exists('products_json', $post)) {
        if(!is_string($post['products_json']) || strlen($post['products_json']) > 1048576) throw new DomainException('Invalid product data.');
        try { $rows = json_decode($post['products_json'], true, 8, JSON_THROW_ON_ERROR); }
        catch(Throwable $error) { throw new DomainException('Invalid product data.'); }
    } else {
        $rows = ['vips' => $post['vip_rows'] ?? [], 'coins' => $post['coin_rows'] ?? []];
    }
    if(!is_array($rows) || !is_array($rows['vips'] ?? null) || !is_array($rows['coins'] ?? null) || count($rows['vips']) + count($rows['coins']) > 402) throw new DomainException('Use at most 200 products.');
    return $rows;
}

/** Inactive drafts can retain incomplete fields until the owner enables them. */
function vipshopProductNumber($value, string $label, bool $active, bool $integer, int $maximum) {
    $text = admincfg_text(is_float($value) ? (string)$value : $value, $label, 40, false);
    try { return $integer ? admincfg_integer($text, $label, 1, $maximum) : admincp_config_number($text, $label, 0, $maximum); }
    catch(DomainException $error) { if($active) throw $error; return $text; }
}

function vipshopValidateProducts(array $cfg, array $post, VIPShop $shop): array {
    $rows = vipshopSubmittedProducts($post);
    $existing = $seen = $submitted = $removed = $levels = [];
    foreach(['vips', 'coins'] as $category) {
        foreach($cfg[$category] ?? [] as $pack) {
            if(!is_array($pack) || !is_string($pack['code'] ?? null)) throw new DomainException('Invalid saved product catalog.');
            $existing[$category][$pack['code']] = $pack;
        }
    }
    $result = ['vips' => [], 'coins' => []];
    $currencyChoices = null;
    foreach($result as $category => $unused) {
        foreach($rows[$category] as $row) {
            if(!is_array($row)) throw new DomainException('Invalid product row.');
            $original = admincfg_text($row['original_code'] ?? '', 'Original product code', 50, false);
            $pack = null;
            if($original !== '') {
                if(!isset($existing[$category][$original]) || isset($submitted[$category][$original])) throw new DomainException('The product catalog changed. Reload the page before saving.');
                $submitted[$category][$original] = true;
                $pack = $existing[$category][$original];
            }
            if(admincfg_bool($row['remove'] ?? '0', 'Remove product')) {
                if($pack !== null) $removed[] = $original;
                continue;
            }
            $active = admincfg_bool($row['active'] ?? '0', 'Product status');
            $code = admincfg_text($row['code'] ?? '', 'Product code', 50, false);
            if($pack === null && $code === '' && !$active) {
                $blank = true;
                foreach(['name', 'days', 'price', 'amount', 'credit_type', 'description', 'perks'] as $key) {
                    if(admincfg_text($row[$key] ?? '', 'Product field', 10000, false) !== '') $blank = false;
                }
                if($blank) continue;
            }
            if(!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]{0,49}\z/D', $code) || isset($seen[$code])) throw new DomainException('Use a unique product code with letters, numbers, underscores or hyphens.');
            if($pack !== null && $code !== $original) throw new DomainException('Existing product codes cannot be changed because purchases use them.');
            if($pack === null && (isset($existing['vips'][$code]) || isset($existing['coins'][$code]))) throw new DomainException('Existing product codes cannot be reused for a new product.');
            $seen[$code] = true;
            $pack = $pack ?? ['code' => $code];
            $pack['active'] = $active;
            $pack['order'] = count($result[$category]) + 1;
            $pack['name'] = admincfg_text($row['name'] ?? '', 'Product name', 100, $active);
            $pack['description'] = admincfg_text($row['description'] ?? '', 'Product description', 2000, false);
            $pack['price'] = vipshopProductNumber($row['price'] ?? '', 'Product price', $active, false, 2100000000);
            if($category === 'vips') {
                $pack['level'] = admincfg_integer($row['level'] ?? $pack['level'] ?? 1, 'VIP level', 1, 3);
                if($active && isset($levels[$pack['level']])) throw new DomainException('Enable only one VIP product for each game level (1, 2 or 3).');
                if($active) $levels[$pack['level']] = true;
                $pack['days'] = vipshopProductNumber($row['days'] ?? '', 'VIP base duration', $active, true, 36500);
                if(array_key_exists('perks', $row)) {
                    if(!is_string($row['perks'])) throw new DomainException('Enter VIP perks as one line per benefit.');
                    $pack['perks'] = \WebEngine\Backend\Commerce\VipPerks::fromText($row['perks']);
                }
            } else {
                $pack['amount'] = vipshopProductNumber($row['amount'] ?? '', 'Currency package amount', $active, true, 2100000000);
                $pack['credit_type'] = admincfg_text($row['credit_type'] ?? '', 'Currency configuration', 50, false);
                if($active) {
                    if($currencyChoices === null) $currencyChoices = $shop->accountCurrencyLabels();
                    $pack['credit_type'] = admincfg_choice($pack['credit_type'], 'Currency configuration', array_keys($currencyChoices));
                    $shop->creditReference($pack['credit_type']);
                }
            }
            $result[$category][] = $pack;
        }
        foreach($existing[$category] ?? [] as $code => $pack) {
            if(!isset($submitted[$category][$code])) throw new DomainException('Product data is incomplete. Reload the page before saving.');
        }
    }
    if(count($result['vips']) + count($result['coins']) > 200) throw new DomainException('Use at most 200 products.');
    $result['removed'] = $removed;
    return $result;
}

function vipshopProductEditor(string $category, $index, array $pack, array $currencies): void {
    $field = ($category === 'vips' ? 'vip_rows' : 'coin_rows').'['.$index.']';
    $id = 'shop-'.$category.'-'.$index;
    $new = !isset($pack['code']);
    $presentation = \WebEngine\Backend\Commerce\VipPerks::presentation($pack);
    echo '<section class="admin-config-card vipshop-product" data-shop-product="'.$category.'" aria-label="'.($category === 'vips' ? 'VIP product' : 'Currency product').'">';
    echo '<input type="hidden" name="'.$field.'[original_code]" value="'.admincp_e($pack['code'] ?? '').'">';
    echo '<header class="vipshop-product-heading"><h4>'.admincp_e($new ? 'New product' : ($pack['name'] ?? $pack['code'])).'</h4><label><input type="checkbox" name="'.$field.'[remove]" value="1" data-shop-remove> Remove product</label></header>';
    echo '<div class="vipshop-product-fields">';
    echo '<div class="admin-config-field"><span class="admin-vip-field-label">Status</span>'.vipshopCheckbox($field.'[active]', $pack['active'] ?? false).'</div>';
    foreach(['code' => 'Product code', 'name' => 'Display name'] as $key => $label) {
        echo '<div class="admin-config-field"><label for="'.$id.'-'.$key.'">'.$label.'</label><input id="'.$id.'-'.$key.'" class="form-control" name="'.$field.'['.$key.']" maxlength="'.($key === 'code' ? 50 : 100).'" value="'.admincp_e($pack[$key] ?? '').'"'.($key === 'code' && !$new ? ' readonly' : '').'></div>';
    }
    if($category === 'vips') {
        echo '<div class="admin-config-field"><label for="'.$id.'-level">Game VIP level</label>'.str_replace('<select ', '<select id="'.$id.'-level" ', admincfg_select($field.'[level]', [1 => '1 — Bronze', 2 => '2 — Silver', 3 => '3 — Gold'], $pack['level'] ?? 1, false)).'</div>';
    } else {
        echo '<div class="admin-config-field"><label for="'.$id.'-currency">Credits Configuration</label>'.str_replace('<select ', '<select id="'.$id.'-currency" ', admincfg_select($field.'[credit_type]', $currencies, $pack['credit_type'] ?? '', true)).'</div>';
    }
    $quantity = $category === 'vips' ? 'days' : 'amount';
    foreach([$quantity => $category === 'vips' ? 'Base days' : 'Amount', 'price' => 'Base price'] as $key => $label) {
        echo '<div class="admin-config-field"><label for="'.$id.'-'.$key.'">'.$label.'</label><input id="'.$id.'-'.$key.'" class="form-control" inputmode="'.($key === 'price' ? 'decimal' : 'numeric').'" name="'.$field.'['.$key.']" value="'.admincp_e($pack[$key] ?? '').'"></div>';
    }
    echo '<div class="admin-config-field vipshop-product-copy"><label for="'.$id.'-description">Description (optional)</label><textarea id="'.$id.'-description" class="form-control" rows="2" maxlength="2000" name="'.$field.'[description]">'.admincp_e($presentation['description']).'</textarea></div>';
    if($category === 'vips') echo '<div class="admin-config-field vipshop-product-copy"><label for="'.$id.'-perks">Perks — one per line</label><textarea id="'.$id.'-perks" class="form-control" rows="4" name="'.$field.'[perks]">'.admincp_e(implode("\n", $presentation['perks'])).'</textarea></div>';
    echo '</div></section>';
}
