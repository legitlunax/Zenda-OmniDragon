<?php
declare(strict_types=1);
namespace WebEngine\Backend\Config;

/**
 * Dynamic Schema-Driven Configuration Renderer Engine.
 *
 * Automatically generates categorized tabs, collapsible card groups,
 * preset quick-loader bars, live search filters, human-readable lookup
 * selectors, synchronized range sliders with unit tags, visual bitmask
 * checkbox matrices, conditional `depends_on` bindings, and impact warnings.
 */
final class SchemaRenderer
{
    private LookupRegistry $lookups;

    public function __construct(?LookupRegistry $lookups = null)
    {
        $this->lookups = $lookups ?? new LookupRegistry();
    }

    /**
     * Escape scalar values safely for HTML attributes and text nodes.
     */
    public static function escape($value): string
    {
        return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Convert a human category/group label into a safe DOM slug.
     */
    public static function slug(string $label): string
    {
        $slug = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '-', trim($label)));
        return trim($slug, '-') !== '' ? trim($slug, '-') : 'section';
    }

    /**
     * Render a complete categorized configuration workspace with tabs, preset loader,
     * live search filter, collapsible groups, and CSRF-protected form.
     *
     * @param SchemaRegistry $registry Decoupled schema registry
     * @param array<string,mixed> $current Current stored configuration values
     * @param array<string,mixed> $options Optional form action, csrf html, revision token, title
     */
    public function renderWorkspace(SchemaRegistry $registry, array $current = [], array $options = []): string
    {
        $values = array_replace($registry->defaults(), $current);
        $grouped = $registry->grouped();
        $presets = $registry->presets();
        $action = (string)($options['action'] ?? '');
        $csrfHtml = (string)($options['csrf_field'] ?? '');
        $revision = (string)($options['revision'] ?? '');
        $title = (string)($options['title'] ?? 'Dynamic Server & Platform Configuration');
        $subtitle = (string)($options['subtitle'] ?? 'Schema-driven configuration with human-readable lookups, bitmask helpers, and impact safeguards.');

        $presetPayload = [];
        foreach ($presets as $presetKey => $presetMeta) {
            $presetPayload[$presetKey] = [
                'label' => $presetMeta['label'],
                'description' => $presetMeta['description'],
                'values' => $presetMeta['values'],
            ];
        }
        $encodedPresets = self::escape((string)json_encode($presetPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $html = '<div class="admin-schema-workspace" data-schema-workspace data-config-presets="' . $encodedPresets . '">';
        $html .= '<header class="admin-schema-header">';
        $html .= '<div><span class="admin-config-eyebrow">OMNIDRAGON CONFIGURATION ENGINE</span>';
        $html .= '<h1 class="page-header">' . self::escape($title) . '</h1>';
        $html .= '<p class="setting-description">' . self::escape($subtitle) . '</p></div>';
        $html .= '</header>';

        // Toolbar: Live Search Filter + Preset Quick-Loader + Help Toggle
        $html .= '<div class="admin-config-toolbar admin-schema-toolbar" role="region" aria-label="Configuration tools">';
        $html .= '<label class="admin-schema-search-box" for="admin-config-filter">';
        $html .= '<i class="fas fa-search" aria-hidden="true"></i>';
        $html .= '<input id="admin-config-filter" type="search" class="form-control" placeholder="Search settings by name, key, or description…" aria-label="Search settings by name, key, or description" autocomplete="off">';
        $html .= '</label>';

        if ($presets !== []) {
            $html .= '<div class="admin-preset-loader" data-config-preset-bar>';
            $html .= '<label for="admin-config-preset-select" class="admin-preset-label"><i class="fas fa-bolt" aria-hidden="true"></i> Preset Profile:</label>';
            $html .= '<select id="admin-config-preset-select" class="form-select form-control" data-config-preset-select aria-label="Configuration preset profile">';
            $html .= '<option value="">— Select a quick-load preset —</option>';
            foreach ($presets as $presetId => $preset) {
                $badgeText = isset($preset['badge']) && $preset['badge'] !== '' ? ' (' . $preset['badge'] . ')' : '';
                $html .= '<option value="' . self::escape($presetId) . '">' . self::escape($preset['label'] . $badgeText) . '</option>';
            }
            $html .= '</select>';
            $html .= '<button type="button" class="btn btn-sm btn-outline-primary" data-config-preset-apply>Apply Preset</button>';
            $html .= '<span class="admin-preset-status" data-config-preset-status aria-live="polite"></span>';
            $html .= '</div>';
        }

        $html .= '<button type="button" class="admin-help-toggle" id="admin-help-toggle" aria-pressed="true">Hide help</button>';
        $html .= '</div>';

        // Category Visual Tabs
        $categories = array_keys($grouped);
        if (count($categories) > 1) {
            $html .= '<nav class="admin-backend-tabs admin-schema-tabs" role="tablist" aria-label="Configuration categories">';
            $html .= '<span class="admin-backend-tabs-label"><i class="fas fa-layer-group" aria-hidden="true"></i> Categories</span>';
            $html .= '<a href="#schema-cat-all" role="tab" aria-selected="true" aria-current="page" data-schema-tab="all">All Categories (' . count($registry->all()) . ')</a>';
            foreach ($grouped as $categoryName => $groups) {
                $catSlug = self::slug($categoryName);
                $catCount = 0;
                $catWarnings = 0;
                foreach ($groups as $fields) {
                    $catCount += count($fields);
                    foreach ($fields as $fieldDef) {
                        if (!empty($fieldDef['impact'])) {
                            ++$catWarnings;
                        }
                    }
                }
                $warnBadge = $catWarnings > 0 ? ' <span class="admin-impact-count" title="Contains high-impact settings">!</span>' : '';
                $html .= '<a href="#schema-cat-' . self::escape($catSlug) . '" role="tab" aria-selected="false" data-schema-tab="' . self::escape($catSlug) . '">'
                    . self::escape($categoryName) . ' (' . $catCount . ')' . $warnBadge . '</a>';
            }
            $html .= '</nav>';
        }

        $html .= '<form method="post"' . ($action !== '' ? ' action="' . self::escape($action) . '"' : '') . ' class="admin-schema-form" data-schema-form>';
        $html .= $csrfHtml;
        if ($revision !== '') {
            $html .= '<input type="hidden" name="settings_revision" value="' . self::escape($revision) . '">';
        }

        foreach ($grouped as $categoryName => $groups) {
            $catSlug = self::slug($categoryName);
            $html .= '<section class="admin-schema-category" id="schema-cat-' . self::escape($catSlug) . '" data-schema-category="' . self::escape($catSlug) . '">';
            $html .= '<h2 class="admin-schema-category-title">' . self::escape($categoryName) . '</h2>';

            foreach ($groups as $groupName => $fields) {
                $groupSlug = self::slug($categoryName . '-' . $groupName);
                $html .= '<details class="card admin-config-card admin-config-service admin-schema-group" id="schema-group-' . self::escape($groupSlug) . '" open>';
                $html .= '<summary>' . self::escape($groupName) . ' <span>' . count($fields) . ' ' . (count($fields) === 1 ? 'setting' : 'settings') . '</span></summary>';
                $html .= '<div class="admin-config-grid">';
                foreach ($fields as $fieldId => $definition) {
                    $html .= $this->renderField($definition, $values[$fieldId] ?? $definition['default'], $values);
                }
                $html .= '</div>';
                $html .= '</details>';
            }
            $html .= '</section>';
        }

        $html .= '<footer class="admin-config-actions admin-schema-footer">';
        $html .= '<button type="submit" class="btn btn-primary" name="schema_settings_submit" value="1"><i class="fas fa-check" aria-hidden="true"></i> Save Configuration</button>';
        $html .= '</footer>';
        $html .= '</form>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Render a list of schema fields inside an existing form container.
     *
     * @param array<string,array> $schema Normalized or flat schema map
     * @param array<string,mixed> $values Current values map
     */
    public function renderFields(array $schema, array $values): string
    {
        $normalized = SchemaRegistry::normalizeAll($schema);
        $html = '';
        foreach ($normalized as $id => $definition) {
            $value = array_key_exists($id, $values) ? $values[$id] : $definition['default'];
            $html .= $this->renderField($definition, $value, $values);
        }
        return $html;
    }

    /**
     * Render a single schema field with its control, unit badge, dependency attributes,
     * and impact warnings.
     *
     * @param array $definition Normalized field definition
     * @param mixed $value Current value of the field
     * @param array<string,mixed> $allValues Full values dictionary for dependency evaluation
     */
    public function renderField(array $definition, $value, array $allValues = []): string
    {
        $definition = isset($definition['id'], $definition['validation'])
            ? $definition
            : SchemaRegistry::normalizeEntry((string)($definition['id'] ?? 'field'), $definition);

        $id = (string)$definition['id'];
        $label = (string)$definition['label'];
        $description = (string)$definition['description'];
        $unit = $definition['unit'] ?? null;
        $impact = $definition['impact'] ?? null;
        $dependsOn = $definition['depends_on'] ?? null;
        $visible = SchemaRegistry::isDependencyMet($definition, $allValues);

        $wrapperAttrs = ' class="admin-config-field' . ($impact !== null ? ' has-impact is-impact-' . self::escape($impact['level']) : '') . '"';
        $wrapperAttrs .= ' data-field-id="' . self::escape($id) . '"';
        $wrapperAttrs .= ' data-field-category="' . self::escape((string)($definition['category'] ?? '')) . '"';
        if (is_array($dependsOn) && !empty($dependsOn['field'])) {
            $depValue = is_bool($dependsOn['value']) ? ($dependsOn['value'] ? '1' : '0') : (string)$dependsOn['value'];
            $wrapperAttrs .= ' data-depends-on-field="' . self::escape((string)$dependsOn['field']) . '"';
            $wrapperAttrs .= ' data-depends-on-operator="' . self::escape((string)($dependsOn['operator'] ?? '==')) . '"';
            $wrapperAttrs .= ' data-depends-on-value="' . self::escape($depValue) . '"';
            if (!$visible) {
                $wrapperAttrs .= ' hidden';
            }
        }

        $badgesHtml = '';
        if ($unit !== null && $unit !== '') {
            $badgesHtml .= ' <span class="admin-unit-badge">' . self::escape($unit) . '</span>';
        }
        if (is_array($impact)) {
            $badgesHtml .= ' <span class="admin-impact-badge is-' . self::escape($impact['level']) . '">'
                . '<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> '
                . self::escape($impact['badge']) . '</span>';
        }

        $controlHtml = $this->renderControl($definition, $value);

        $impactConfirmHtml = '';
        if (is_array($impact) && !empty($impact['require_confirm'])) {
            $impactConfirmHtml = '<label class="admin-impact-confirm-check">'
                . '<input type="checkbox" name="' . self::escape($id) . '_impact_confirm" value="1" data-impact-ack="' . self::escape($id) . '"> '
                . '<span>I understand the operational impact: ' . self::escape($impact['badge']) . '</span>'
                . '</label>';
        }

        $helpHtml = $description !== ''
            ? '<p class="setting-description">' . self::escape($description) . '</p>'
            : '';

        return '<div' . $wrapperAttrs . '>'
            . '<label for="' . self::escape($id) . '">' . self::escape($label) . $badgesHtml . '</label>'
            . $controlHtml
            . $impactConfirmHtml
            . $helpHtml
            . '</div>';
    }

    /**
     * Render the form control element(s) for a normalized field definition.
     *
     * @param array $definition
     * @param mixed $value
     */
    private function renderControl(array $definition, $value): string
    {
        $id = (string)$definition['id'];
        $type = (string)$definition['type'];
        $validation = is_array($definition['validation'] ?? null) ? $definition['validation'] : [];
        $unit = $definition['unit'] ?? null;
        $impact = $definition['impact'] ?? null;
        $confirmAttr = is_array($impact) && !empty($impact['confirm'])
            ? ' data-impact-confirm="' . self::escape($impact['confirm']) . '"'
            : '';

        switch ($type) {
            case 'switch':
                $checked = in_array($value, [true, 1, '1', 'true', 'on'], true);
                return '<div class="admin-switch-control" data-switch-control="' . self::escape($id) . '">'
                    . '<select class="form-select form-control admin-switch-select" name="' . self::escape($id) . '" id="' . self::escape($id) . '" data-switch-input' . $confirmAttr . '>'
                    . '<option value="1"' . ($checked ? ' selected' : '') . '>Enabled</option>'
                    . '<option value="0"' . (!$checked ? ' selected' : '') . '>Disabled</option>'
                    . '</select>'
                    . '</div>';

            case 'select':
            case 'search_select':
                $choices = $this->lookups->resolveOptions($definition['options_source'] ?? []);
                $currentStr = is_scalar($value) ? (string)$value : '';
                if (!empty($definition['allow_saved']) && $currentStr !== '' && !array_key_exists($currentStr, $choices)) {
                    $choices[$currentStr] = 'Saved custom value: ' . $currentStr;
                }
                $searchAttr = $type === 'search_select' ? ' data-admin-search-select="1"' : '';
                $filterInput = '';
                if ($type === 'search_select') {
                    $filterInput = '<input type="search" class="form-control admin-config-option-filter" '
                        . 'placeholder="Search ' . self::escape((string)$definition['label']) . '…" '
                        . 'aria-label="Filter options for ' . self::escape((string)$definition['label']) . '" '
                        . 'data-search-select-filter="' . self::escape($id) . '" autocomplete="off">';
                }
                $selectHtml = '<select class="form-select form-control" name="' . self::escape($id) . '" id="' . self::escape($id) . '"' . $searchAttr . $confirmAttr . '>';
                foreach ($choices as $optKey => $optLabel) {
                    $labelStr = is_array($optLabel) ? (string)($optLabel['label'] ?? $optKey) : (string)$optLabel;
                    $selected = (string)$optKey === $currentStr ? ' selected' : '';
                    $selectHtml .= '<option value="' . self::escape($optKey) . '"' . $selected . '>' . self::escape($labelStr) . '</option>';
                }
                $selectHtml .= '</select>';
                return $filterInput !== '' ? '<div class="admin-search-select-wrap" data-admin-search-ready="1">' . $filterInput . $selectHtml . '</div>' : $selectHtml;

            case 'slider':
            case 'range_number':
                $min = (int)($validation['min'] ?? 0);
                $max = (int)($validation['max'] ?? 2100000000);
                $step = $validation['step'] ?? 1;
                $required = ($validation['required'] ?? true) !== false;
                $numVal = $value === '' || $value === null ? '' : (string)$value;
                $sliderMax = min($max, 100000);
                $sliderVal = is_numeric($numVal) ? max($min, min($sliderMax, (int)$numVal)) : $min;

                $numberInput = '<input type="number" class="form-control admin-range-number" name="' . self::escape($id) . '" id="' . self::escape($id) . '"'
                    . ' value="' . self::escape($numVal) . '" min="' . self::escape($min) . '" max="' . self::escape($max) . '" step="' . self::escape($step) . '"'
                    . ($required ? ' required' : '') . ' data-range-number="' . self::escape($id) . '"' . $confirmAttr . '>';

                if ($type === 'slider') {
                    $rangeInput = '<input type="range" class="admin-range-slider" id="' . self::escape($id) . '_slider"'
                        . ' value="' . self::escape($sliderVal) . '" min="' . self::escape($min) . '" max="' . self::escape($sliderMax) . '" step="' . self::escape($step) . '"'
                        . ' aria-label="' . self::escape((string)$definition['label']) . ' slider" data-range-slider="' . self::escape($id) . '">';
                    $unitSuffix = $unit !== null && $unit !== '' ? '<span class="admin-range-unit">' . self::escape($unit) . '</span>' : '';
                    return '<div class="admin-range-control" data-range-sync="' . self::escape($id) . '">' . $rangeInput . $numberInput . $unitSuffix . '</div>';
                }
                if ($unit !== null && $unit !== '') {
                    return '<div class="admin-range-control">' . $numberInput . '<span class="admin-range-unit">' . self::escape($unit) . '</span></div>';
                }
                return $numberInput;

            case 'bitmask':
                $flags = $this->lookups->resolveOptions($definition['options_source'] ?? 'lookup:operator_permissions');
                $maskInt = is_array($value)
                    ? LookupRegistry::encodeBitmask($value, $flags)
                    : (int)$value;
                $activeBits = LookupRegistry::decodeBitmask($maskInt, $flags);

                $html = '<div class="admin-bitmask-group" id="' . self::escape($id) . '" data-bitmask-group="' . self::escape($id) . '">';
                $html .= '<input type="hidden" name="' . self::escape($id) . '_present" value="1">';
                $html .= '<div class="admin-bitmask-summary">';
                $html .= '<span>Selected Flags: <strong data-bitmask-count="' . self::escape($id) . '">' . count($activeBits) . ' / ' . count($flags) . '</strong></span>';
                $html .= '<output class="admin-unit-badge" data-bitmask-output="' . self::escape($id) . '">Bitmask = ' . $maskInt . '</output>';
                $html .= '</div>';
                $html .= '<div class="admin-bitmask-grid">';
                foreach ($flags as $bit => $meta) {
                    $bitInt = (int)$bit;
                    $flagLabel = is_array($meta) ? (string)($meta['label'] ?? ('Bit ' . $bitInt)) : (string)$meta;
                    $flagBadge = is_array($meta) ? (string)($meta['badge'] ?? ('+' . $bitInt)) : ('+' . $bitInt);
                    $flagDesc = is_array($meta) ? (string)($meta['description'] ?? '') : '';
                    $checked = in_array($bitInt, $activeBits, true) ? ' checked' : '';
                    $html .= '<label class="admin-config-class admin-bitmask-item" title="' . self::escape($flagDesc) . '">'
                        . '<input type="checkbox" name="' . self::escape($id) . '[]" value="' . $bitInt . '"' . $checked . ' data-bitmask-bit="' . $bitInt . '">'
                        . '<span class="admin-bitmask-label">' . self::escape($flagLabel) . '</span>'
                        . '<code class="admin-bitmask-code">' . self::escape($flagBadge) . '</code>'
                        . '</label>';
                }
                $html .= '</div></div>';
                return $html;

            case 'multi_select':
                $choices = $this->lookups->resolveOptions($definition['options_source'] ?? []);
                $selectedList = is_array($value) ? array_map('strval', $value) : (is_string($value) && $value !== '' ? array_map('trim', explode(',', $value)) : []);
                $html = '<div class="admin-multiselect-group" id="' . self::escape($id) . '" data-multiselect-group="' . self::escape($id) . '">';
                $html .= '<input type="hidden" name="' . self::escape($id) . '_present" value="1">';
                foreach ($choices as $optKey => $optLabel) {
                    $keyStr = (string)$optKey;
                    $labelStr = is_array($optLabel) ? (string)($optLabel['label'] ?? $keyStr) : (string)$optLabel;
                    $checked = in_array($keyStr, $selectedList, true) ? ' checked' : '';
                    $html .= '<label class="admin-config-class">'
                        . '<input type="checkbox" name="' . self::escape($id) . '[]" value="' . self::escape($keyStr) . '"' . $checked . '> '
                        . '<span>' . self::escape($labelStr) . '</span>'
                        . '</label>';
                }
                $html .= '</div>';
                return $html;

            case 'tag_input':
                $tags = is_array($value) ? implode(', ', array_map('strval', $value)) : (string)$value;
                return '<input type="text" class="form-control admin-tag-input" name="' . self::escape($id) . '" id="' . self::escape($id) . '"'
                    . ' value="' . self::escape($tags) . '" placeholder="Comma-separated values (e.g. 192.0.2.1, 198.51.100.0/24)"'
                    . ' data-tag-input="' . self::escape($id) . '">';

            case 'textarea':
                $max = (int)($validation['max'] ?? 2000);
                return '<textarea class="form-control" name="' . self::escape($id) . '" id="' . self::escape($id) . '" maxlength="' . $max . '" rows="3">'
                    . self::escape($value) . '</textarea>';

            case 'secret':
                $max = (int)($validation['max'] ?? 1024);
                return '<input type="password" class="form-control" name="' . self::escape($id) . '" id="' . self::escape($id) . '" value=""'
                    . ' autocomplete="new-password" maxlength="' . $max . '" placeholder="Leave blank to keep the current value">';

            default:
                $inputType = in_array($type, ['url', 'email', 'color', 'number'], true) ? $type : 'text';
                $max = (int)($validation['max'] ?? 255);
                $required = ($validation['required'] ?? true) !== false;
                return '<input type="' . $inputType . '" class="form-control" name="' . self::escape($id) . '" id="' . self::escape($id) . '"'
                    . ' value="' . self::escape($value) . '" maxlength="' . $max . '"' . ($required ? ' required' : '') . $confirmAttr . '>';
        }
    }
}
