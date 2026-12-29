<?php
/**
 * Catalog section of Commerce Core.
 *
 * The catalog is the global one: the item definitions every feature reads. It
 * is imported as a version, reviewed, and only then activated. The products
 * and packages that sell those items are edited in the products section.
 */
if (!defined('access') || access !== 'admincp' || !isset($commerceData)) return;

$catalogVersions = (array)($commerceData['versions'] ?? []);
$catalogVersionId = (int)($commerceData['version_id'] ?? 0);
$catalogItems = (array)($commerceData['items'] ?? []);
$catalogGalleryCollections = (array)($commerceData['gallery_collections'] ?? []);
$catalogGalleryCount = (int)($commerceData['gallery_count'] ?? 0);

echo '<section class="commerce-catalog-workspace" aria-label="Item catalog">';
echo '<div class="server-mode-panel">';

// -- Catalog versions --------------------------------------------------------
echo '<div class="commerce-recipe-section-head"><h4>Catalog Versions</h4></div>';
echo '<p class="commerce-recipe-help">A catalog version is an imported set of item definitions. The active version is the one the platform reads; earlier versions stay available so a bad import can be rolled back.</p>';
if ($catalogVersions === []) {
    echo '<p class="text-muted mb-0">No catalog version has been imported yet.</p>';
} else {
    echo '<div class="table-responsive"><table class="table table-hover">';
    echo '<thead><tr><th>Version</th><th>Tag</th><th>State</th><th>Checksum</th><th>Created</th><th>Actions</th></tr></thead><tbody>';
    foreach ($catalogVersions as $catalogVersion) {
        if (!is_array($catalogVersion)) continue;
        $catalogVersionIdValue = (int)($catalogVersion['id'] ?? 0);
        $catalogVersionTag = (string)($catalogVersion['version_tag'] ?? $catalogVersion['tag'] ?? '');
        $catalogVersionActive = !empty($catalogVersion['is_active']);
        echo '<tr>';
        echo '<td>#' . $catalogVersionIdValue . '</td>';
        echo '<td>' . admincfg_escape($catalogVersionTag) . '</td>';
        echo '<td>' . ($catalogVersionActive ? 'Active' : 'Available') . '</td>';
        echo '<td><code>' . admincfg_escape((string)($catalogVersion['checksum'] ?? '')) . '</code></td>';
        echo '<td>' . admincfg_escape((string)($catalogVersion['created_at'] ?? '')) . '</td>';
        echo '<td>';
        echo '<a class="btn btn-sm btn-outline-secondary" href="' . admincfg_escape($commerceUrl('catalog') . '&version=' . $catalogVersionIdValue) . '">Inspect</a> ';
        if (!$catalogVersionActive) {
            echo '<form method="post" action="' . admincfg_escape($commerceUrl('catalog')) . '" class="d-inline">';
            echo csrf_field();
            echo '<input type="hidden" name="commerce_action" value="activate_catalog">';
            echo '<input type="hidden" name="commerce_complete" value="1">';
            echo '<input type="hidden" name="version_id" value="' . $catalogVersionIdValue . '">';
            echo '<button type="submit" class="btn btn-sm btn-outline-primary">Activate catalog version</button>';
            echo '</form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}

// -- The items the selected version holds ------------------------------------
echo '<div class="commerce-recipe-section-head"><h4>Catalog Items</h4></div>';
if ($catalogVersionId > 0) {
    echo '<p class="commerce-recipe-help">Version #' . $catalogVersionId . ' holds ' . count($catalogItems) . ' item definition(s). The products and packages that sell them are edited in the '
        . '<a href="' . admincfg_escape($commerceUrl('products')) . '">products section</a>.</p>';
    if ($catalogItems !== []) {
        echo '<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">';
        echo '<input type="search" id="catalog-item-filter" class="form-control form-control-sm" placeholder="Filter by name, group, or index…" style="max-width: 280px; font-size: 12px;" aria-label="Filter catalog items" oninput="(function(inp){ var q = inp.value.toLowerCase().trim(); document.querySelectorAll(\'#catalog-items-table tbody tr\').forEach(function(r){ r.style.display = (!q || r.innerText.toLowerCase().indexOf(q) !== -1) ? \'\' : \'none\'; }); })(this)">';
        echo '<span class="text-muted small">' . count($catalogItems) . ' total items</span>';
        echo '</div>';
        echo '<div class="table-responsive commerce-catalog-items-scroll" style="max-height: 520px; overflow-y: auto; overflow-x: auto; border: 1px solid #22374f; border-radius: 6px; background: #0a1320;">';
        echo '<table class="table table-hover table-striped mb-0" id="catalog-items-table" style="position: relative; font-size: 12px; margin: 0;">';
        echo '<thead style="position: sticky; top: 0; background-color: #142238; border-bottom: 2px solid #29415f; z-index: 2;">';
        echo '<tr><th style="width: 80px; color: #9eb6d1; padding: 10px;">Group</th><th style="width: 80px; color: #9eb6d1; padding: 10px;">Index</th><th style="color: #9eb6d1; padding: 10px;">Name</th><th style="width: 80px; color: #9eb6d1; padding: 10px;">Width</th><th style="width: 80px; color: #9eb6d1; padding: 10px;">Height</th><th style="width: 120px; color: #9eb6d1; padding: 10px;">Maximum level</th></tr></thead><tbody>';
        foreach ($catalogItems as $catalogItem) {
            if (!is_array($catalogItem)) continue;
            echo '<tr><td style="padding: 8px 10px; vertical-align: middle;">' . (int)($catalogItem['item_group'] ?? $catalogItem['group'] ?? 0) . '</td>';
            echo '<td style="padding: 8px 10px; vertical-align: middle;">' . (int)($catalogItem['item_index'] ?? $catalogItem['index'] ?? 0) . '</td>';
            echo '<td style="padding: 8px 10px; vertical-align: middle;">' . admincfg_escape((string)($catalogItem['name'] ?? '')) . '</td>';
            echo '<td style="padding: 8px 10px; vertical-align: middle;">' . (int)($catalogItem['width'] ?? 0) . '</td>';
            echo '<td style="padding: 8px 10px; vertical-align: middle;">' . (int)($catalogItem['height'] ?? 0) . '</td>';
            echo '<td style="padding: 8px 10px; vertical-align: middle;">' . (int)($catalogItem['max_level'] ?? 0) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
} else {
    echo '<p class="text-muted mb-0">No catalog version is selected. Import one to review its item definitions.</p>';
}

// -- Importing a new version -------------------------------------------------
echo '<div class="commerce-recipe-section-head"><h4>Import Item Definitions (Item.txt / Item.xml)</h4></div>';
$commerceStart('import_catalog', 'catalog', true);
echo '<div class="commerce-recipe-fields">';
echo '<div class="commerce-recipe-field"><label for="catalog-definition-file">Item definitions</label><input type="file" class="form-control" id="catalog-definition-file" name="definition" aria-label="The Item.txt or Item.xml file to import"><small>The file is imported as a new version. Nothing is active until it is activated.</small></div>';
$catalogAvailableParsers = \WebEngine\Backend\Database\Universal\Commerce\ProfileVocabulary::parserLabels();
$catalogSelectedParser = (string)($commerceValues['parser_profile'] ?? $_POST['parser_profile'] ?? '');
if ($catalogSelectedParser === '' || !isset($catalogAvailableParsers[$catalogSelectedParser])) {
    $catalogSelectedParser = 'kayito97k';
    try {
        $activeServerMode = \WebEngine\Backend\Game\ServerModes::activeMode();
        $serverFamily = (string)($activeServerMode['family'] ?? '');
        $mappedParser = \WebEngine\Backend\Database\Universal\Commerce\ProfileVocabulary::commerceForServerFamily($serverFamily);
        if ($mappedParser && isset($catalogAvailableParsers[$mappedParser])) {
            $catalogSelectedParser = $mappedParser;
        }
    } catch (\Throwable $e) {}
}
echo '<div class="commerce-recipe-field"><label for="catalog-parser-profile">Parser profile</label>';
echo '<select class="form-control" id="catalog-parser-profile" name="parser_profile" aria-label="The parser profile that reads the file">';
foreach ($catalogAvailableParsers as $profileKey => $profileLabel) {
    $isSelected = $profileKey === $catalogSelectedParser ? ' selected' : '';
    echo '<option value="' . admincfg_escape($profileKey) . '"' . $isSelected . '>' . admincfg_escape($profileLabel . ' (' . $profileKey . ')') . '</option>';
}
echo '</select>';
echo '<small>Choose the parser profile corresponding to your server\'s Item.txt or Item.xml file layout.</small></div>';
echo '<div class="commerce-recipe-field"><label for="catalog-version-tag">Version tag</label><input type="text" class="form-control" id="catalog-version-tag" name="version_tag" aria-label="The tag the imported version carries"></div>';
echo '</div>';
echo '<div class="mt-3"><button type="submit" class="btn btn-primary">Import new catalog version</button></div>';
echo '</form>';

// -- Media and artwork -------------------------------------------------------
echo '<div class="commerce-recipe-section-head"><h4>Media &amp; Artwork</h4></div>';
echo '<p class="commerce-recipe-help">The gallery holds ' . $catalogGalleryCount . ' artwork collection(s). Every image is normalised to the media budget before it is published.</p>';
$commerceStart('save_media_budget', 'catalog');
echo '<div class="commerce-recipe-fields">';
echo '<div class="commerce-recipe-field"><label for="catalog-media-edge">Maximum image edge</label><input type="number" class="form-control" id="catalog-media-edge" name="max_image_edge" min="64" max="4096" value="' . (int)($commerceValues['media']['max_image_edge'] ?? 256) . '" aria-label="The longest edge an image may have"></div>';
echo '<div class="commerce-recipe-field"><label for="catalog-media-bytes">Maximum image size</label><input type="number" class="form-control" id="catalog-media-bytes" name="max_image_bytes" min="16384" max="8388608" value="' . (int)($commerceValues['media']['max_image_bytes'] ?? 262144) . '" aria-label="The largest size an image may have"></div>';
echo '</div>';
echo '<div class="mt-3"><button type="submit" class="btn btn-primary">Save media budget</button></div>';
echo '</form>';
$commerceStart('normalize_item_images', 'catalog');
echo '<div class="mt-2"><button type="submit" class="btn btn-sm btn-outline-secondary">Normalize existing artwork</button></div>';
echo '</form>';
if ($catalogGalleryCollections !== []) {
    echo '<ul class="mt-3">';
    foreach ($catalogGalleryCollections as $catalogCollection) {
        if (!is_array($catalogCollection)) continue;
        echo '<li>' . admincfg_escape((string)($catalogCollection['title'] ?? $catalogCollection['name'] ?? '')) . '</li>';
    }
    echo '</ul>';
}

echo '</div>';
echo '</section>';
