<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Catalog;

use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Omniversal\Items\ItemFields;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;

/**
 * What an unsaved product or package would look like.
 *
 * The preview reads a draft with the same rules the save uses and renders it
 * with the same tooltip service the player sees, so what an operator sees
 * before saving is what a buyer would be shown afterwards.
 *
 * It is a reader and nothing else. It writes no record, allocates no serial,
 * touches no inventory, charges no currency and delivers nothing. It answers
 * one question: what does this draft look like, and is it valid.
 */
final class CatalogDraftPreview
{
    /** The member limit the catalogue itself enforces. */
    public const MEMBER_LIMIT = 100;

    private GlobalItemCatalog $catalog;
    private ItemTooltipService $tooltips;
    private ItemCatalogService $items;
    /** @var array<string,mixed>|\Closure():array<string,mixed> */
    private $capabilities;
    private ItemImageResolver $images;

    /**
     * @param array<string,mixed> $capabilities the deployment's item format
     *   capabilities. The preview refuses an option the emulator does not
     *   have, exactly as the validator does when an item is written. A
     *   closure is resolved on first use, so a deployment is not asked for
     *   its capabilities until somebody actually previews a draft.
     */
    public function __construct(
        GlobalItemCatalog $catalog,
        ItemTooltipService $tooltips,
        ItemCatalogService $items,
        $capabilities = [],
        ?ItemImageResolver $images = null
    ) {
        $this->catalog = $catalog;
        $this->tooltips = $tooltips;
        $this->items = $items;
        $this->capabilities = $capabilities;
        $this->images = $images ?? ItemImageResolver::deploymentDefault();
    }

    /**
     * The capabilities this deployment reports.
     *
     * @return array<string,mixed>
     */
    private function capabilitySet(): array
    {
        if ($this->capabilities instanceof \Closure) {
            $resolved = ($this->capabilities)();
            $this->capabilities = is_array($resolved) ? $resolved : [];
        }
        return is_array($this->capabilities) ? $this->capabilities : [];
    }

    /**
     * The preview of one unsaved product draft.
     *
     * @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    public function previewProduct(array $draft): array
    {
        $errors = [];
        $warnings = [];
        $product = null;
        try {
            // The catalogue's own rules, so a preview can never show a
            // definition the save would refuse.
            $product = $this->catalog->normaliseProduct($draft);
        } catch (\DomainException $error) {
            $errors[] = $error->getMessage();
        }
        $source = $product ?? $draft;
        $item = $this->itemFields($source);
        $described = $this->describe($item, $this->durabilityIsSet($source), false);
        $errors = array_merge($errors, $described['errors']);
        $warnings = array_merge($warnings, $described['warnings']);

        return [
            'kind' => 'product',
            'valid' => $errors === [],
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'sku' => $this->text($draft['sku'] ?? ''),
            'title' => $this->text($source['title'] ?? ''),
            'name' => $described['name'],
            'options' => $described['options'],
            'image' => $described['image'],
            'image_asset' => $described['image_asset'],
            'image_missing' => $described['image_missing'],
            'dimensions' => $described['dimensions'],
            'group_index' => '(' . $item['group'] . ', ' . $item['index'] . ')',
            'tooltip_html' => $described['tooltip_html'],
            'summary' => $described['summary'],
        ];
    }

    /**
     * The preview of one unsaved package draft.
     *
     * A member either points at a product, in which case it follows that
     * product wherever it changes, or it carries an item of its own. The
     * preview keeps that distinction: a reference is never silently turned
     * into a copy of the product it points at.
     *
     * @param array<string,mixed> $draft
     * @param array<int,array<string,mixed>> $members
     * @return array<string,mixed>
     */
    public function previewPackage(array $draft, array $members): array
    {
        $errors = [];
        $warnings = [];
        $rows = [];
        $memberCount = 0;
        $totalQuantity = 0;

        foreach (array_values($members) as $index => $member) {
            if (!is_array($member)) continue;
            if ((string)($member['skip'] ?? '0') === '1') continue;
            $memberCount++;
            $quantity = (int)($member['quantity'] ?? 1);
            if ($quantity < 1) {
                $errors[] = 'Member ' . ($index + 1) . ' needs a quantity of at least one.';
            }
            $totalQuantity += max(0, $quantity);
            $productId = (int)($member['product_id'] ?? 0);
            $row = [
                'index' => $index,
                'source' => $productId > 0 ? 'product' : 'inline',
                'product_id' => $productId > 0 ? $productId : null,
                'quantity' => $quantity,
                'label' => '',
                'name' => '',
                'options' => [],
                'image' => '',
                'image_asset' => $this->images->asset(-1, -1),
                'image_missing' => true,
                'tooltip_html' => '',
                'errors' => [],
                'warnings' => [],
            ];
            if ($productId > 0) {
                $product = $this->catalog->product($productId);
                if (!is_array($product)) {
                    $row['errors'][] = 'The referenced product no longer exists.';
                    $row['label'] = 'Product #' . $productId;
                } else {
                    $row['label'] = trim((string)($product['sku'] ?? '') . ' - ' . (string)($product['title'] ?? ''), ' -');
                    if (empty($product['is_enabled'])) {
                        $row['warnings'][] = 'The referenced product is disabled.';
                    }
                    $described = $this->describe($this->itemFields($product), $this->durabilityIsSet($product));
                    $row['name'] = $described['name'];
                    $row['options'] = $described['options'];
                    $row['image'] = $described['image'];
                    $row['image_asset'] = $described['image_asset'];
                    $row['image_missing'] = $described['image_missing'];
                    $row['tooltip_html'] = $described['tooltip_html'];
                    foreach ($described['errors'] as $message) $row['errors'][] = $message;
                }
            } else {
                $item = $this->itemFields($member);
                $described = $this->describe($item, $this->durabilityIsSet($member));
                $row['label'] = 'Item (' . $item['group'] . ', ' . $item['index'] . ')';
                $row['name'] = $described['name'];
                $row['options'] = $described['options'];
                $row['image'] = $described['image'];
                $row['image_asset'] = $described['image_asset'];
                $row['image_missing'] = $described['image_missing'];
                $row['tooltip_html'] = $described['tooltip_html'];
                foreach ($described['errors'] as $message) $row['errors'][] = $message;
            }
            $rows[] = $row;
        }

        if ($memberCount === 0) {
            $errors[] = 'A package needs at least one item.';
        }
        if ($memberCount > self::MEMBER_LIMIT) {
            $errors[] = 'A package cannot hold more than ' . self::MEMBER_LIMIT . ' items.';
        }
        foreach ($rows as $row) {
            foreach ($row['errors'] as $message) $errors[] = $message;
            foreach ($row['warnings'] as $message) $warnings[] = $message;
        }

        return [
            'kind' => 'package',
            'valid' => $errors === [],
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'code' => $this->text($draft['code'] ?? ''),
            'name' => $this->text($draft['name'] ?? ''),
            'members' => $rows,
            // A package with three members of two, three and one holds three
            // members and delivers six items. Both numbers are reported.
            'member_count' => $memberCount,
            'total_quantity' => $totalQuantity,
            'summary' => $memberCount . ' member' . ($memberCount === 1 ? '' : 's') . ', ' . $totalQuantity . ' item' . ($totalQuantity === 1 ? '' : 's'),
            'fit_note' => 'The arrangement is not a warehouse fit guarantee. What fits depends on the account and the vault that receives it.',
        ];
    }

    /**
     * What one item configuration looks like, and whether it is valid.
     *
     * @param array<string,mixed> $item
     * @param bool $hasDurability whether the draft names a durability of its
     *   own. A draft that does not uses the durability the item already has.
     * @return array<string,mixed>
     */
    private function describe(array $item, bool $hasDurability = true, bool $includeTooltipImage = true): array
    {
        $errors = [];
        $warnings = [];
        try {
            // The same validator the delivery path uses, over the same item
            // catalogue, so a preview refuses an option the emulator does not
            // have and a draft the platform would refuse to deliver. A
            // preview that called such a draft valid would be promising a
            // delivery that is refused.
            ItemValidator::validateProductItem($item, $this->capabilitySet(), $this->definition($item));
        } catch (\DomainException $error) {
            $errors[] = $error->getMessage();
        }

        $props = $item;
        if (!$hasDurability) unset($props['durability']);
        $payload = null;
        try {
            $payload = $this->tooltips->buildPayload($props);
            // The product panel has a dedicated image; package member
            // tooltips still need their own. Do not change player tooltips.
            if (!$includeTooltipImage) {
                $payload['html'] = $this->tooltips->renderHtml(array_replace($payload, ['image' => '', 'image_asset' => [], 'category_icon' => '']));
            }
        } catch (\Throwable $error) {
            $warnings[] = 'The item tooltip could not be rendered for this draft.';
        }

        $name = is_array($payload) ? (string)($payload['title_text'] ?? '') : '';
        if ($name === '') $name = 'Item (' . $item['group'] . ', ' . $item['index'] . ')';
        $asset = $this->images->asset((int)$item['group'], (int)$item['index']);
        $image = $asset['url'];
        $dimensions = is_array($payload) ? (string)($payload['dimensions']['label'] ?? '') : '';
        $options = $this->optionSummary($item);

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'name' => $name,
            'options' => $options,
            'image' => $image,
            'image_asset' => $asset,
            'image_missing' => !$asset['exact'],
            'dimensions' => $dimensions,
            'tooltip_html' => is_array($payload) ? (string)($payload['html'] ?? '') : '',
            'summary' => trim($name . ($options === [] ? '' : ' - ' . implode(', ', $options))),
        ];
    }

    /**
     * The compact list of options an item carries.
     *
     * @param array<string,mixed> $item
     * @return array<int,string>
     */
    private function optionSummary(array $item): array
    {
        $options = [];
        if ((int)$item['level'] > 0) $options[] = 'Level +' . (int)$item['level'];
        if ((int)$item['additional'] > 0) $options[] = 'Additional ' . (int)$item['additional'];
        if (!empty($item['skill'])) $options[] = 'Skill';
        if (!empty($item['luck'])) $options[] = 'Luck';
        if ((int)$item['excellent'] > 0) $options[] = 'Excellent ' . (int)$item['excellent'];
        if ((int)$item['ancient'] > 0) $options[] = AncientType::summary((int)$item['ancient']);
        if ((int)$item['harmony'] > 0) $options[] = 'Harmony ' . (int)$item['harmony'];
        if (!empty($item['option380'])) $options[] = '380 option';
        $mounted = 0;
        foreach ((array)$item['sockets'] as $socket) {
            if ((int)$socket !== 255) $mounted++;
        }
        if ($mounted > 0) $options[] = $mounted . ' socket' . ($mounted === 1 ? '' : 's');
        return $options;
    }

    /**
     * The catalogue entry of the item a draft points at.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private function definition(array $item): array
    {
        $definition = $this->items->definition((int)$item['group'], (int)$item['index']);
        return is_array($definition) ? $definition : [];
    }

    /**
     * The item fields of a draft, in the vocabulary the codec speaks.
     *
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    private function itemFields(array $source): array
    {
        return [
            'group' => (int)($source['item_group'] ?? $source['group'] ?? 0),
            'index' => (int)($source['item_index'] ?? $source['index'] ?? 0),
            'level' => (int)($source['item_level'] ?? $source['level'] ?? 0),
            'durability' => $this->durabilityIsSet($source) ? (int)($source['item_durability'] ?? $source['durability']) : 0,
            'serial' => '0',
            'skill' => (bool)($source['item_skill'] ?? $source['skill'] ?? false),
            'luck' => (bool)($source['item_luck'] ?? $source['luck'] ?? false),
            'additional' => (int)($source['item_additional'] ?? $source['additional'] ?? 0),
            'excellent' => (int)($source['item_excellent'] ?? $source['excellent'] ?? 0),
            'ancient' => (int)($source['item_ancient'] ?? $source['ancient'] ?? 0),
            'harmony' => (int)($source['item_harmony'] ?? $source['harmony'] ?? 0),
            'option380' => (bool)($source['item_option380'] ?? $source['option380'] ?? false),
            'sockets' => $this->socketBytes($source['item_sockets'] ?? $source['sockets'] ?? ''),
        ];
    }

    /**
     * Whether a draft names a durability of its own.
     *
     * @param array<string,mixed> $source
     */
    private function durabilityIsSet(array $source): bool
    {
        $durability = $source['item_durability'] ?? $source['durability'] ?? null;
        return $durability !== null && $durability !== '';
    }

    /**
     * The socket bytes of a draft.
     *
     * An empty socket list means "no sockets". A list is padded to the five
     * bytes the item format carries, so an item that has one socket still
     * has five bytes.
     *
     * @param mixed $value
     * @return array<int,int>
     */
    private function socketBytes($value): array
    {
        // The socket list is read the same way everywhere: the catalogue
        // stores a list of socket options and the codec speaks five bytes.
        return ItemFields::socketBytes($value);
    }

    private function text($value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}

