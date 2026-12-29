<?php
declare(strict_types=1);
namespace WebEngine\Backend\Config;

use DomainException;
use WebEngine\Backend\Support\Logger;

/**
 * Schema-Driven Configuration Serialization, Validation & Audit Handler.
 *
 * Validates submitted inputs against schema metadata, enforces min/max/regex
 * boundaries, evaluates `depends_on` conditional rules, aggregates bitwise
 * permission checkboxes into integer bitmasks, enforces impact confirmations,
 * persists atomically to target storage, and records audit logs.
 */
final class SchemaHandler
{
    private LookupRegistry $lookups;
    private ?Repository $repository;
    private ?Logger $logger;

    public function __construct(
        ?LookupRegistry $lookups = null,
        ?Repository $repository = null,
        ?Logger $logger = null
    ) {
        $this->lookups = $lookups ?? new LookupRegistry();
        $this->repository = $repository;
        $this->logger = $logger;
    }

    /**
     * Validate and normalize submitted form input against a schema definition.
     *
     * @param SchemaRegistry|array $schema SchemaRegistry instance or array of field definitions
     * @param array<string,mixed> $input Raw submitted form data (e.g. $_POST)
     * @param array<string,mixed> $current Current stored configuration values
     * @return array<string,mixed> Validated, type-safe configuration map ready for storage
     */
    public function validate($schema, array $input, array $current = []): array
    {
        $definitions = $schema instanceof SchemaRegistry
            ? $schema->all()
            : SchemaRegistry::normalizeAll(is_array($schema) ? $schema : []);

        $resolved = $current;
        $output = [];

        // Pass 1: Validate independent fields first so parent switches/selectors are resolved.
        foreach ($definitions as $id => $definition) {
            if ($definition['depends_on'] !== null) {
                continue;
            }
            $val = $this->validateField($definition, $input, $current);
            $resolved[$id] = $val;
            $output[$id] = $val;
        }

        // Pass 2: Evaluate `depends_on` conditions against resolved parent values.
        foreach ($definitions as $id => $definition) {
            if ($definition['depends_on'] === null) {
                continue;
            }
            if (!SchemaRegistry::isDependencyMet($definition, $resolved)) {
                // Dependent control is inactive; preserve existing stored value or safe default.
                $fallback = array_key_exists($id, $current) ? $current[$id] : $definition['default'];
                $resolved[$id] = $fallback;
                $output[$id] = $fallback;
                continue;
            }
            $val = $this->validateField($definition, $input, $current);
            $resolved[$id] = $val;
            $output[$id] = $val;
        }

        return $output;
    }

    /**
     * Validate, serialize, persist, and audit a configuration submission.
     *
     * @param SchemaRegistry|array $schema
     * @param array<string,mixed> $input Submitted form payload
     * @param string $target Target configuration name (e.g. `'webengine'`, `'server_settings'`)
     * @param array<string,mixed> $options Optional `actor`, `revision`, `patch_legacy`, `writer`
     * @return array{values:array<string,mixed>,changes:array<string,array{from:mixed,to:mixed}>,revision:string}
     */
    public function handleSubmit($schema, array $input, string $target = 'webengine', array $options = []): array
    {
        $definitions = $schema instanceof SchemaRegistry
            ? $schema->all()
            : SchemaRegistry::normalizeAll(is_array($schema) ? $schema : []);

        $current = [];
        if (isset($options['current']) && is_array($options['current'])) {
            $current = $options['current'];
        } elseif ($this->repository !== null) {
            $current = !empty($options['patch_legacy'])
                ? $this->repository->legacy()
                : $this->repository->json($target, []);
        }

        $validated = $this->validate($definitions, $input, $current);
        $changes = self::computeChanges($definitions, $current, $validated);

        $expectedRevision = isset($options['revision']) && is_string($options['revision']) && $options['revision'] !== ''
            ? $options['revision']
            : (isset($input['settings_revision']) && is_string($input['settings_revision']) && $input['settings_revision'] !== ''
                ? $input['settings_revision']
                : null);

        $newRevision = '';
        if (isset($options['writer']) && is_callable($options['writer'])) {
            $stored = ($options['writer'])($validated, $current, $changes, $expectedRevision);
            if (is_array($stored)) {
                $newRevision = Repository::revisionOf($stored);
            }
        } elseif ($this->repository !== null) {
            if (!empty($options['patch_legacy']) && $target === 'webengine') {
                $this->repository->patchLegacy($validated, $expectedRevision);
                $newRevision = $this->repository->revision();
            } else {
                $stored = $this->repository->update(
                    $target,
                    static function (array $old) use ($validated, $expectedRevision): array {
                        if ($expectedRevision !== null) {
                            Repository::assertRevision($old, $expectedRevision);
                        }
                        return array_replace($old, $validated);
                    },
                    []
                );
                $newRevision = Repository::revisionOf($stored);
            }
        }

        $actor = (string)($options['actor'] ?? ($_SESSION['username'] ?? 'system'));
        if ($this->logger !== null && $changes !== []) {
            $changedKeys = implode(',', array_keys($changes));
            $this->logger->audit('config.schema_save', $actor, $target . ':' . $changedKeys);
        }

        return [
            'values' => $validated,
            'changes' => $changes,
            'revision' => $newRevision,
        ];
    }

    /**
     * Compute a redacted diff between previous and newly validated configuration maps.
     *
     * @param array<string,array> $definitions
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     * @return array<string,array{from:mixed,to:mixed}>
     */
    public static function computeChanges(array $definitions, array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $id => $newValue) {
            $oldValue = $before[$id] ?? ($definitions[$id]['default'] ?? null);
            if ($oldValue === $newValue) {
                continue;
            }
            $isSecret = (($definitions[$id]['type'] ?? '') === 'secret');
            $changes[$id] = [
                'from' => $isSecret ? '[redacted]' : $oldValue,
                'to' => $isSecret ? '[redacted]' : $newValue,
            ];
        }
        return $changes;
    }

    /**
     * Validate a single field definition against the submitted input.
     *
     * @param array $definition Normalized field definition
     * @param array<string,mixed> $input Submitted input array
     * @param array<string,mixed> $current Current stored configuration
     * @return mixed
     */
    private function validateField(array $definition, array $input, array $current)
    {
        $id = (string)$definition['id'];
        $label = (string)$definition['label'];
        $type = (string)$definition['type'];
        $validation = is_array($definition['validation'] ?? null) ? $definition['validation'] : [];
        $raw = $input[$id] ?? null;

        switch ($type) {
            case 'switch':
                $val = $this->validateBoolean($raw, $label);
                break;

            case 'slider':
            case 'range_number':
                $valType = (string)($validation['type'] ?? 'int');
                $required = ($validation['required'] ?? true) !== false;
                if (!$required && ($raw === '' || $raw === null)) {
                    $val = '';
                } elseif ($valType === 'float' || $valType === 'number') {
                    $val = $this->validateFloat($raw, $label, (float)($validation['min'] ?? 0), (float)($validation['max'] ?? 2100000000));
                } else {
                    $val = $this->validateInteger($raw, $label, (int)($validation['min'] ?? 0), (int)($validation['max'] ?? 2100000000));
                }
                break;

            case 'select':
            case 'search_select':
                $choices = $this->lookups->resolveOptions($definition['options_source'] ?? []);
                $allowedKeys = array_map('strval', array_keys($choices));
                if (!empty($definition['allow_saved']) && isset($current[$id]) && is_scalar($current[$id])) {
                    $allowedKeys[] = (string)$current[$id];
                }
                $val = $this->validateChoice($raw, $label, $allowedKeys);
                break;

            case 'bitmask':
                $flags = $this->lookups->resolveOptions($definition['options_source'] ?? 'lookup:operator_permissions');
                if ($raw === null && !empty($input[$id . '_present'])) {
                    $raw = [];
                }
                if (is_array($raw)) {
                    $val = LookupRegistry::encodeBitmask($raw, $flags);
                } elseif (is_int($raw) || (is_string($raw) && preg_match('/^\d+$/D', $raw))) {
                    $maxMask = 0;
                    foreach (array_keys($flags) as $bit) {
                        $maxMask |= (int)$bit;
                    }
                    $maskInt = (int)$raw;
                    if ($maskInt < 0 || ($maskInt & ~$maxMask) !== 0) {
                        throw new DomainException($label . ' contains unknown bitmask flags.');
                    }
                    $val = $maskInt;
                } else {
                    throw new DomainException($label . ' must be a valid permission selection.');
                }
                break;

            case 'multi_select':
                $choices = $this->lookups->resolveOptions($definition['options_source'] ?? []);
                $allowedKeys = array_map('strval', array_keys($choices));
                if ($raw === null && !empty($input[$id . '_present'])) {
                    $raw = [];
                }
                $items = is_array($raw)
                    ? $raw
                    : (is_string($raw) && trim($raw) !== '' ? array_map('trim', explode(',', $raw)) : []);
                if (!is_array($items)) {
                    throw new DomainException($label . ' must be a list of options.');
                }
                $minItems = (int)($validation['min_items'] ?? (!empty($validation['required']) ? 1 : 0));
                $maxItems = (int)($validation['max_items'] ?? 64);
                $clean = [];
                foreach ($items as $item) {
                    if (!is_scalar($item)) {
                        throw new DomainException($label . ' contains an invalid selection.');
                    }
                    $itemStr = trim((string)$item);
                    if ($itemStr === '') {
                        continue;
                    }
                    if ($allowedKeys !== [] && !in_array($itemStr, $allowedKeys, true)) {
                        throw new DomainException($label . ' contains an unrecognized option: ' . $itemStr . '.');
                    }
                    $clean[$itemStr] = $itemStr;
                }
                $cleanList = array_values($clean);
                if (count($cleanList) < $minItems) {
                    throw new DomainException($label . ' requires at least ' . $minItems . ' selected ' . ($minItems === 1 ? 'option' : 'options') . '.');
                }
                if (count($cleanList) > $maxItems) {
                    throw new DomainException($label . ' allows at most ' . $maxItems . ' selected options.');
                }
                $val = $cleanList;
                break;

            case 'tag_input':
                $items = is_array($raw)
                    ? $raw
                    : (is_string($raw) ? (preg_split('/[\s,]+/u', trim($raw)) ?: []) : null);
                if ($items === null) {
                    throw new DomainException($label . ' must be text or a list of tags.');
                }
                $regex = isset($validation['regex']) && is_string($validation['regex']) ? $validation['regex'] : null;
                $maxItems = (int)($validation['max_items'] ?? 100);
                $minItems = (int)($validation['min_items'] ?? 0);
                $clean = [];
                foreach ($items as $item) {
                    if (!is_scalar($item)) {
                        throw new DomainException($label . ' contains an invalid entry.');
                    }
                    $tag = trim((string)$item);
                    if ($tag === '') {
                        continue;
                    }
                    if ($regex !== null && !preg_match($regex, $tag)) {
                        throw new DomainException($label . ' entry "' . $tag . '" does not match the required format.');
                    }
                    $clean[$tag] = $tag;
                }
                $cleanList = array_values($clean);
                if (count($cleanList) < $minItems) {
                    throw new DomainException($label . ' requires at least ' . $minItems . ' entries.');
                }
                if (count($cleanList) > $maxItems) {
                    throw new DomainException($label . ' cannot exceed ' . $maxItems . ' entries.');
                }
                $val = $cleanList;
                break;

            case 'url':
                $val = $this->validateUrl($raw, $label, !empty($validation['required']));
                break;

            case 'secret':
                $clear = $input[$id . '_clear'] ?? '0';
                if (!in_array($clear, ['0', '1'], true)) {
                    throw new DomainException($label . ' clear option is invalid.');
                }
                $existing = (string)($current[$id] ?? '');
                $max = (int)($validation['max'] ?? 1024);
                if (!is_string($raw ?? '')) {
                    throw new DomainException($label . ' must be text.');
                }
                $submitted = (string)($raw ?? '');
                if ($clear === '1') {
                    $val = '';
                } elseif ($submitted === '') {
                    $val = $existing;
                } else {
                    if (strlen($submitted) > $max || strpos($submitted, "\0") !== false) {
                        throw new DomainException($label . ' is too long or invalid.');
                    }
                    $val = $submitted;
                }
                break;

            default:
                $max = (int)($validation['max'] ?? 255);
                $required = ($validation['required'] ?? true) !== false;
                $val = $this->validateText($raw, $label, $max, $required);
                $regex = isset($validation['regex']) && is_string($validation['regex']) ? $validation['regex'] : null;
                if ($val !== '' && $regex !== null && !preg_match($regex, $val)) {
                    throw new DomainException($label . ' format is invalid.');
                }
                break;
        }

        // Impact warning confirmation check when a high-impact setting changes to a risky state
        $impact = $definition['impact'] ?? null;
        if (is_array($impact) && !empty($impact['require_confirm'])) {
            $previousVal = $current[$id] ?? $definition['default'];
            $isChangingToActive = ($val !== $previousVal) && !empty($val);
            if ($isChangingToActive) {
                $confirmed = ($input[$id . '_impact_confirm'] ?? '0') === '1'
                    || ($input['impact_confirm'] ?? '0') === '1';
                if (!$confirmed) {
                    throw new DomainException('Confirmation required for high-impact setting "' . $label . '" (' . $impact['badge'] . ').');
                }
            }
        }

        return $val;
    }

    private function validateText($value, string $label, int $max = 255, bool $required = true): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new DomainException($label . ' must be text.');
        }
        $text = trim((string)$value);
        if (($required && $text === '') || strlen($text) > $max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $text)) {
            throw new DomainException($label . ' is empty, too long or contains invalid characters.');
        }
        return $text;
    }

    private function validateInteger($value, string $label, int $min, int $max): int
    {
        $text = $this->validateText($value, $label, 20, true);
        if (!preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $text) || strlen(ltrim($text, '-')) > 10 || (int)$text < $min || (int)$text > $max) {
            throw new DomainException($label . ' must be a whole number between ' . $min . ' and ' . $max . '.');
        }
        return (int)$text;
    }

    private function validateFloat($value, string $label, float $min, float $max): float
    {
        $text = $this->validateText($value, $label, 40, true);
        if (!preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $text) || !is_finite((float)$text) || (float)$text < $min || (float)$text > $max) {
            throw new DomainException($label . ' must be a number between ' . $min . ' and ' . $max . '.');
        }
        return (float)$text;
    }

    private function validateChoice($value, string $label, array $allowedValues): string
    {
        $text = $this->validateText($value, $label, 2048, false);
        if (!in_array($text, array_map('strval', $allowedValues), true)) {
            throw new DomainException('Choose an available ' . $label . '.');
        }
        return $text;
    }

    private function validateBoolean($value, string $label): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return $this->validateChoice($value, $label, ['0', '1', 'true', 'false']) === '1'
            || $value === 'true';
    }

    private function validateUrl($value, string $label, bool $required = false): string
    {
        $text = $this->validateText($value, $label, 2048, $required);
        if ($text === '') {
            return '';
        }
        $parts = parse_url($text);
        if (
            filter_var($text, FILTER_VALIDATE_URL) === false
            || !is_array($parts)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || preg_match('/[\x00-\x20\x7f]/', $text)
        ) {
            throw new DomainException($label . ' must be a complete HTTP or HTTPS URL without login details.');
        }
        return $text;
    }
}
