<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

use WebEngine\Backend\Localization\Catalog;

/**
 * Canonical deployment dataset for the public site.
 *
 * `includes/config/public-content.json` is the single source of truth for the
 * public information tables and for the field defaults the administrator may
 * override. No accessor in this class invents a value: each one returns exactly
 * what the data file declares, so the file can be edited without touching code.
 */
final class Dataset
{
    private const RELATIVE = '/includes/config/public-content.json';

    private static ?self $instance = null;
    private array $data;
    private array $memo = [];

    public function __construct(array $data) { $this->data = $data; }

    public static function instance(?string $root = null): self
    {
        if (self::$instance !== null) return self::$instance;
        $root = $root ?? dirname(__DIR__, 4);
        $path = $root . self::RELATIVE;
        if (!is_file($path)) throw new \RuntimeException('Public content dataset is missing: ' . self::RELATIVE);
        $raw = @file_get_contents($path);
        if ($raw === false) throw new \RuntimeException('Public content dataset cannot be read: ' . self::RELATIVE);
        try { $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new \RuntimeException('Public content dataset contains invalid JSON: ' . self::RELATIVE, 0, $e); }
        if (!is_array($data)) throw new \RuntimeException('Public content dataset must be a JSON object.');
        return self::$instance = new self($data);
    }

    public static function forget(): void { self::$instance = null; }

    private function section(string $name): array
    {
        $value = $this->data[$name] ?? null;
        if (!is_array($value)) throw new \RuntimeException('Public content dataset is missing the "' . $name . '" section.');
        return $value;
    }

    private function dataset(string $name): array
    {
        $value = $this->section('datasets')[$name] ?? null;
        if (!is_array($value)) throw new \RuntimeException('Public content dataset is missing the dataset "' . $name . '".');
        return $value;
    }

    /** Field definitions: key => [label, type, default]. */
    public function fields(): array
    {
        if (isset($this->memo['fields'])) return $this->memo['fields'];
        $result = [];
        foreach ($this->section('fields') as $key => $field) {
            if (!is_array($field) || !isset($field['label'], $field['type']) || !array_key_exists('default', $field)) {
                throw new \RuntimeException('Invalid public content field definition: ' . $key);
            }
            $result[(string)$key] = [(string)$field['label'], (string)$field['type'], $field['default']];
        }
        return $this->memo['fields'] = $result;
    }

    /** Editable table schemas: name => [label, columns[key => [label, type]]]. */
    public function tables(): array
    {
        if (isset($this->memo['tables'])) return $this->memo['tables'];
        $result = [];
        foreach ($this->section('tables') as $name => $definition) {
            if (!is_array($definition) || !isset($definition['label'], $definition['columns'])) {
                throw new \RuntimeException('Invalid public content table definition: ' . $name);
            }
            $columns = [];
            foreach ($definition['columns'] as $key => $column) {
                if (!is_array($column) || !isset($column['label'], $column['type'])) {
                    throw new \RuntimeException('Invalid public content column definition: ' . $name . '.' . $key);
                }
                $columns[(string)$key] = [(string)$column['label'], (string)$column['type']];
            }
            // One column per installed locale is derived at runtime, never stored.
            if (!empty($definition['locale_columns'])) {
                foreach (array_slice(Catalog::locales(), 0, 8, true) as $locale => $details) {
                    $columns[(string)$locale] = [$details[0] . ' description', 'text'];
                }
            }
            $result[(string)$name] = [(string)$definition['label'], $columns];
        }
        return $this->memo['tables'] = $result;
    }

    /** Navigation targets: key => [route, label]. */
    public function links(): array
    {
        if (isset($this->memo['links'])) return $this->memo['links'];
        $result = [];
        foreach ($this->section('links') as $key => $link) {
            if (!is_array($link) || !isset($link['route'], $link['label'])) {
                throw new \RuntimeException('Invalid public content link definition: ' . $key);
            }
            $result[(string)$key] = [(string)$link['route'], (string)$link['label']];
        }
        return $this->memo['links'] = $result;
    }

    /** Homepage systems: key => [icon, route, label]. */
    public function cards(): array
    {
        if (isset($this->memo['cards'])) return $this->memo['cards'];
        $result = [];
        foreach ($this->section('cards') as $key => $card) {
            if (!is_array($card) || !isset($card['icon'], $card['route'], $card['label'])) {
                throw new \RuntimeException('Invalid public content card definition: ' . $key);
            }
            $result[(string)$key] = [(string)$card['icon'], (string)$card['route'], (string)$card['label']];
        }
        return $this->memo['cards'] = $result;
    }

    /** Promotional text areas: key => [group, key, label]. */
    public function promotionAreas(): array
    {
        if (isset($this->memo['promotion_areas'])) return $this->memo['promotion_areas'];
        $result = [];
        foreach ($this->section('promotion_areas') as $key => $area) {
            if (!is_array($area) || !isset($area['group'], $area['key'], $area['label'])) {
                throw new \RuntimeException('Invalid public content promotion area: ' . $key);
            }
            $result[(string)$key] = [(string)$area['group'], (string)$area['key'], (string)$area['label']];
        }
        return $this->memo['promotion_areas'] = $result;
    }

    /** Availability lookups that decide whether a public destination is shown. */
    public function availability(): array
    {
        if (isset($this->memo['availability'])) return $this->memo['availability'];
        $availability = $this->section('availability');
        foreach (['modules', 'json', 'xml', 'routes'] as $key) {
            if (!isset($availability[$key]) || !is_array($availability[$key])) {
                throw new \RuntimeException('Invalid public content availability map: ' . $key);
            }
        }
        return $this->memo['availability'] = $availability;
    }

    /** @return string[] */
    public function commands(): array
    {
        if (isset($this->memo['commands'])) return $this->memo['commands'];
        $result = [];
        foreach ($this->dataset('commands') as $row) {
            if (!is_array($row) || !isset($row['command'])) throw new \RuntimeException('Invalid public content command row.');
            $result[] = (string)$row['command'];
        }
        return $this->memo['commands'] = $result;
    }

    /** @return array<int, array{0:string,1:int,2:int}> */
    public function maps(): array
    {
        if (isset($this->memo['maps'])) return $this->memo['maps'];
        $result = [];
        foreach ($this->dataset('maps') as $row) {
            if (!is_array($row) || !isset($row['name'], $row['level'], $row['zen'])) throw new \RuntimeException('Invalid public content map row.');
            $result[] = [(string)$row['name'], (int)$row['level'], (int)$row['zen']];
        }
        return $this->memo['maps'] = $result;
    }

    /** @return array<int, array{group:string,name:string,rate:int,icon:string}> */
    public function mixes(): array
    {
        if (isset($this->memo['mixes'])) return $this->memo['mixes'];
        $result = [];
        foreach ($this->dataset('mixes') as $row) {
            if (!is_array($row) || !isset($row['group'], $row['name'], $row['rate'], $row['icon'])) throw new \RuntimeException('Invalid public content mix row.');
            $result[] = ['group' => (string)$row['group'], 'name' => (string)$row['name'], 'rate' => (int)$row['rate'], 'icon' => (string)$row['icon']];
        }
        return $this->memo['mixes'] = $result;
    }

    /** Chaos Machine groups: key => [icon, tone]. */
    public function mixGroups(): array
    {
        if (isset($this->memo['mix_groups'])) return $this->memo['mix_groups'];
        $result = [];
        foreach ($this->dataset('mix_groups') as $key => $group) {
            if (!is_array($group) || !isset($group['icon'], $group['tone'])) throw new \RuntimeException('Invalid public content mix group: ' . $key);
            $result[(string)$key] = [(string)$group['icon'], (string)$group['tone']];
        }
        return $this->memo['mix_groups'] = $result;
    }

    /** @return array<int, array{name:string,exp:string,drop:string,zen:string}> */
    public function vip(): array
    {
        if (isset($this->memo['vip'])) return $this->memo['vip'];
        $result = [];
        foreach ($this->dataset('vip') as $row) {
            if (!is_array($row) || !isset($row['name'], $row['exp'], $row['drop'], $row['zen'])) throw new \RuntimeException('Invalid public content VIP tier.');
            $result[] = ['name' => (string)$row['name'], 'exp' => (string)$row['exp'], 'drop' => (string)$row['drop'], 'zen' => (string)$row['zen']];
        }
        return $this->memo['vip'] = $result;
    }

    /** @return array<int, array{name:string,enabled:bool,icon:string}> */
    public function systems(): array
    {
        if (isset($this->memo['systems'])) return $this->memo['systems'];
        $result = [];
        foreach ($this->dataset('systems') as $row) {
            if (!is_array($row) || !isset($row['name'], $row['enabled'], $row['icon'])) throw new \RuntimeException('Invalid public content system row.');
            $result[] = ['name' => (string)$row['name'], 'enabled' => (bool)$row['enabled'], 'icon' => (string)$row['icon']];
        }
        return $this->memo['systems'] = $result;
    }

    /** @return array<string, string[]> */
    public function footerGroups(): array
    {
        if (isset($this->memo['footer_groups'])) return $this->memo['footer_groups'];
        $result = [];
        foreach ($this->dataset('footer_groups') as $section => $links) {
            if (!is_array($links)) throw new \RuntimeException('Invalid public content footer group: ' . $section);
            $result[(string)$section] = array_values(array_map('strval', $links));
        }
        return $this->memo['footer_groups'] = $result;
    }

    public function newsLimit(): int
    {
        $value = $this->section('datasets')['news_limit'] ?? null;
        if (!is_int($value)) throw new \RuntimeException('Invalid public content dataset: news_limit.');
        return $value;
    }

    /** @return string[] */
    public function defaultCards(): array
    {
        if (isset($this->memo['default_cards'])) return $this->memo['default_cards'];
        $cards = $this->dataset('default_cards');
        return $this->memo['default_cards'] = array_values(array_map('strval', $cards));
    }
}