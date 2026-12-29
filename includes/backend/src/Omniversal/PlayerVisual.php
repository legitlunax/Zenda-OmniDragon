<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Original visual response shapes, with SDK-owned reads and Commerce-owned presentation. */
final class PlayerVisual implements PlayerVisualInterface
{
    private OmniversalSdkInterface $sdk;
    private $commerce;
    private $authorized;
    public function __construct(OmniversalSdkInterface $sdk, callable $commerce, ?callable $authorized = null)
    { $this->sdk = $sdk; $this->commerce = $commerce; $this->authorized = $authorized; }

    /** The capability is owner-only; a consumer can never widen it. */
    private function authorize(): void
    {
        if ($this->authorized === null) return;
        if (($this->authorized)() !== true) throw new \DomainException('Owner access is required for the player visual workspace.');
    }

    private function text(array $query, string $key, bool $required = true): string
    {
        $value = $query[$key] ?? '';
        if (!is_string($value) || strlen($value) > 128 || ($required && trim($value) === '')) {
            throw new \InvalidArgumentException('Invalid '.$key.'.');
        }
        return trim($value);
    }

    private function characters(string $account): array
    {
        $result = [];
        // The class vocabulary owns the name of a class code. The roster
        // publishes the name beside the code so no administration surface
        // ever shows a bare number where a class name belongs.
        $classes = $this->sdk->playerEditor()->classes();
        foreach ($this->sdk->playerEditor()->characters($account) as $row) {
            $name = '';
            foreach (['Name', 'name', 'NAME'] as $k) {
                if (isset($row[$k]) && is_scalar($row[$k])) {
                    $name = trim((string)$row[$k]);
                    if ($name !== '') break;
                }
            }
            if ($name === '') {
                foreach ($row as $k => $v) {
                    if (strcasecmp((string)$k, 'name') === 0 && is_scalar($v)) {
                        $name = trim((string)$v);
                        if ($name !== '') break;
                    }
                }
            }
            $item = ['name' => $name];
            foreach (['Class' => 'class', 'Level' => 'level', 'Resets' => 'resets'] as $source => $target) {
                foreach ([$source, strtolower($source), strtoupper($source)] as $k) {
                    if (isset($row[$k]) && is_scalar($row[$k])) {
                        $item[$target] = (string)$row[$k];
                        break;
                    }
                }
            }
            if (isset($item['class']) && $item['class'] !== '') {
                $code = (int)$item['class'];
                $className = (string)($classes[$code] ?? '');
                // A reviewed deployment name always wins; the vocabulary only
                // replaces a neutral numeric label.
                if ($className !== '' && !\WebEngine\Backend\Game\CharacterClasses::isPlaceholder($className)) {
                    $item['class_name'] = $className;
                }
            }
            $result[] = $item;
        }
        return $result;
    }

    public function read(string $action, array $query): array
    {
        // Refuse before any account, directory or storage read is resolved.
        $this->authorize();
        if ($action === 'capabilities') {
            // The capabilities are the authority's own answers: the editor
            // enables a control only when the deployment that will serve the
            // write says the write is allowed.
            $storage = $this->sdk->playerStorage();
            $containers = [];
            foreach ($storage->containers() as $container) {
                $readiness = $storage->readiness($container);
                $containers[$container] = [
                    'read_ready' => (bool)$readiness['read_ready'],
                    'write_ready' => (bool)$readiness['write_ready'],
                    'status' => (string)$readiness['status'],
                    'reason' => (string)$readiness['reason'],
                ];
            }
            $currencies = [];
            try {
                foreach ($this->sdk->playerEditor()->fields('coins') as $key => $field) {
                    $currencies[] = (string)$key;
                }
            } catch (\Throwable $error) {
                $currencies = [];
            }
            return ['mode' => 'visual',
                'character_read' => ['reason' => 'Omniversal SDK player and storage gateways.'],
                'character_write' => true,
                'account_write' => true,
                'item_write' => true,
                'containers' => $containers,
                'backup' => false,
                'currencies' => $currencies];
        }
        if ($action === 'catalog') {
            $group = max(0, min(15, (int)($query['group'] ?? 0)));
            $commerce = ($this->commerce)();
            $vocabulary = $commerce->vocabulary();
            $categories = $vocabulary->groups();
            $catalogService = $commerce->catalog();
            $items = [];
            try {
                $active = $catalogService->active();
                if ($active !== null && isset($active['id'])) {
                    $catalogItems = $catalogService->items((int)$active['id'], 5000);
                    foreach ($catalogItems as $ci) {
                        if ((int)($ci['item_group'] ?? -1) === $group) {
                            $items[] = [
                                'index' => (int)$ci['item_index'],
                                'name' => (string)$ci['name'],
                                'width' => max(1, (int)($ci['width'] ?? 1)),
                                'height' => max(1, (int)($ci['height'] ?? 1)),
                                'max_durability' => max(1, (int)($ci['max_durability'] ?? 255)),
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {}
            if (empty($items)) {
                $items = self::defaultCatalogItems($group);
            }
            return [
                'categories' => $categories,
                'group' => $group,
                'items' => $items,
            ];
        }
        if ($action === 'search' || $action === 'directory') {
            $kind = $this->text($query, 'kind');
            if (!in_array($kind, ['account','character','ip','online','bans','warehouse','inventory'], true)) throw new \InvalidArgumentException('Invalid search type.');
            $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>10000]]);
            if ($page === false) throw new \InvalidArgumentException('Invalid page.');
            return $this->sdk->playerDirectory()->search($kind, $this->text($query, 'q', false), $page);
        }
        $account = $this->text($query, 'account');
        $editor = $this->sdk->playerEditor();
        // Account existence and character ownership are checked before storage resolution.
        $editor->account($account);
        if ($action === 'account') {
            $snapshot = $editor->group('account', $account);
            $fields = ['username'=>$account];
            foreach (['email', 'block_code'] as $key) {
                $column = $snapshot['fields'][$key]['column'] ?? null;
                if ($column !== null && isset($snapshot['row'][$column])) $fields[$key] = (string)$snapshot['row'][$column];
            }
            return ['account'=>$account, 'characters'=>$this->characters($account), 'overview'=>[
                'exists'=>true, 'fields'=>(object)$fields,
                'connection'=>['state'=>'unknown', 'reason'=>'Display status is not transaction-scoped offline proof.']]];
        }
        $character = $this->text($query, $action === 'character' ? 'name' : 'character', false);
        if ($character !== '' && strcasecmp(trim($editor->characterOwner($character)), trim($account)) !== 0) {
            throw new \DomainException('Character does not belong to the selected account.');
        }
        if ($action === 'character') {
            foreach ($this->characters($account) as $row) if (strcasecmp(trim($row['name']), trim($character)) === 0) return ['account'=>$account, 'character'=>$row];
            throw new \DomainException('Character not found for this account.');
        }
        $type = $this->text($query, 'type');
        if (!in_array($type, ['warehouse','inventory','ext_warehouse','balance','account-fields','character-fields'], true)) {
            throw new \DomainException('This snapshot requires a verified SDK adaptation and is not enabled.');
        }
        if ($type === 'inventory' && $character === '') throw new \InvalidArgumentException('Select a character.');
        if ($type === 'account-fields') {
            $accGroup = $editor->group('account', $account);
            $accessGroup = $editor->group('access', $account);
            $vipGroup = $editor->group('vip', $account);
            $accRow = (array)($accGroup['row'] ?? []);
            $accessRow = (array)($accessGroup['row'] ?? []);
            $vipRow = (array)($vipGroup['row'] ?? []);

            $email = (string)($accRow[$accGroup['fields']['email']['column'] ?? 'mail_addr'] ?? '');
            $displayName = (string)($accRow[$accGroup['fields']['display_name']['column'] ?? 'memb_name'] ?? '');
            $serial = (string)($accRow[$accGroup['fields']['serial']['column'] ?? 'sno__numb'] ?? '');
            $blockCode = (int)($accessRow[$accessGroup['fields']['blocked']['column'] ?? 'bloc_code'] ?? 0);
            $controlCode = (int)($accessRow[$accessGroup['fields']['account_control']['column'] ?? 'ctl1_code'] ?? 0);

            $state = [
                'email' => $email,
                'display_name' => $displayName,
                'serial' => $serial,
                'block_code' => $blockCode,
                'control_code' => $controlCode,
            ];
            $extended = [
                'email' => $email,
                'display_name' => $displayName,
                'serial' => $serial,
                'blocked' => $blockCode === 1,
                'control_code' => $controlCode,
                'vip_level' => (int)($vipRow[$vipGroup['fields']['vip_level']['column'] ?? 'AccountLevel'] ?? 0),
                'vip_expiry' => (string)($vipRow[$vipGroup['fields']['vip_expiry']['column'] ?? 'AccountExpireDate'] ?? ''),
            ];
            $version = $account . '|account-fields|' . json_encode($accRow) . '|' . json_encode($accessRow);
            return [
                'account' => $account,
                'resource' => ['type' => 'account-fields'],
                'state' => (object)$state,
                'extended' => (object)$extended,
                'expected_version' => hash('sha256', $version),
                'write_ready' => true,
                'write_block_reason' => null,
            ];
        }
        if ($type === 'character-fields') {
            if ($character === '') throw new \InvalidArgumentException('Select a character.');
            $progGroup = $editor->group('progression', $account, $character);
            $statsGroup = $editor->group('stats', $account, $character);
            $locGroup = $editor->group('location', $account, $character);
            $ctrlGroup = $editor->group('control', $account, $character);
            $identGroup = $editor->group('identity', $account, $character);
            $masterGroup = $editor->group('master', $account, $character);

            $progRow = (array)($progGroup['row'] ?? []);
            $statsRow = (array)($statsGroup['row'] ?? []);
            $locRow = (array)($locGroup['row'] ?? []);
            $ctrlRow = (array)($ctrlGroup['row'] ?? []);
            $identRow = (array)($identGroup['row'] ?? []);
            $masterRow = (array)($masterGroup['row'] ?? []);

            $state = [
                'level' => (int)($progRow[$progGroup['fields']['level']['column'] ?? 'cLevel'] ?? 1),
                'resets' => (int)($progRow[$progGroup['fields']['resets']['column'] ?? 'ResetCount'] ?? 0),
                'master_resets' => (int)($progRow[$progGroup['fields']['grand_resets']['column'] ?? 'MasterResetCount'] ?? 0),
                'strength' => (int)($statsRow[$statsGroup['fields']['strength']['column'] ?? 'Strength'] ?? 0),
                'dexterity' => (int)($statsRow[$statsGroup['fields']['agility']['column'] ?? 'Dexterity'] ?? 0),
                'vitality' => (int)($statsRow[$statsGroup['fields']['vitality']['column'] ?? 'Vitality'] ?? 0),
                'energy' => (int)($statsRow[$statsGroup['fields']['energy']['column'] ?? 'Energy'] ?? 0),
                'leadership' => (int)($statsRow[$statsGroup['fields']['command']['column'] ?? 'Leadership'] ?? 0),
                'level_up_points' => (int)($statsRow[$statsGroup['fields']['points']['column'] ?? 'LevelUpPoint'] ?? 0),
                'map' => (int)($locRow[$locGroup['fields']['map']['column'] ?? 'MapNumber'] ?? 0),
                'x' => (int)($locRow[$locGroup['fields']['x']['column'] ?? 'MapPosX'] ?? 0),
                'y' => (int)($locRow[$locGroup['fields']['y']['column'] ?? 'MapPosY'] ?? 0),
                'pk_level' => (int)($ctrlRow[$ctrlGroup['fields']['pk_level']['column'] ?? 'PkLevel'] ?? 3),
                'pk_count' => (int)($ctrlRow[$ctrlGroup['fields']['pk_count']['column'] ?? 'PkCount'] ?? 0),
                'pk_time' => (int)($ctrlRow[$ctrlGroup['fields']['pk_time']['column'] ?? 'PkTime'] ?? 0),
                'ctl_code' => (int)($ctrlRow[$ctrlGroup['fields']['control_code']['column'] ?? 'CtlCode'] ?? 0),
                'master_level' => (int)($masterRow[$masterGroup['fields']['master_level']['column'] ?? 'MasterLevel'] ?? 0),
                'master_points' => (int)($masterRow[$masterGroup['fields']['master_points']['column'] ?? 'MasterPoint'] ?? 0),
                'class' => (int)($identRow[$identGroup['fields']['class']['column'] ?? 'Class'] ?? 0),
            ];
            $classes = $editor->classes();
            $className = $classes[$state['class']] ?? 'Character';
            // The class vocabulary owns the published names, so the editor offers
            // the same names as the website. A neutral numeric label is not a
            // class name and never reaches the class picker.
            $publishedClasses = [];
            foreach ($classes as $code => $name) {
                if (!\WebEngine\Backend\Game\CharacterClasses::isPlaceholder((string)$name)) $publishedClasses[(int)$code] = (string)$name;
            }
            $zen = (int)($progRow[$progGroup['fields']['zen']['column'] ?? 'Money'] ?? 0);
            $extended = [
                'zen' => $zen,
                // The current class code travels with the snapshot so the class
                // picker can preselect the class the character actually has.
                'class' => (int)$state['class'],
                'class_name' => $className,
                'classes' => $publishedClasses,
                // The picker offers the classes the administration editor will
                // accept, so a chosen class is never refused afterwards.
                'class_change_classes' => $editor->classChangeOptions(),
            ];
            $version = $account . '|' . $character . '|character-fields|' . json_encode($progRow) . '|' . json_encode($statsRow);
            return [
                'account' => $account,
                'resource' => ['type' => 'character-fields', 'character' => $character],
                'state' => (object)$state,
                'extended' => (object)$extended,
                'expected_version' => hash('sha256', $version),
                'write_ready' => true,
                'write_block_reason' => null,
            ];
        }
        if ($type === 'balance') {
            // The coin balances are account fields, so the editor that owns
            // them answers the balance of one currency.
            $currency = strtolower($this->text($query, 'currency', false));
            $group = $editor->group('coins', $account);
            $field = $group['fields'][$currency] ?? null;
            $value = $field !== null && isset($group['row'][$field['column']]) ? (int)$group['row'][$field['column']] : 0;
            $version = $account.'|balance|'.$currency.'|'.$value;
            return ['account'=>$account, 'resource'=>['type'=>'balance','currency'=>$currency],
                'state'=>['value'=>$value], 'geometry'=>[],
                'expected_version'=>hash('sha256', $version), 'write_ready'=>false,
                'write_block_reason'=>'A balance is written through the account fields, one transaction at a time.'];
        }
        $vault = 1;
        if ($type === 'ext_warehouse') {
            // The additional vault is a page of a separate blob. Whether the
            // deployment publishes one is the authority's answer, so the page
            // is only bounded here and the storage gateway refuses a page the
            // deployment does not publish.
            $page = filter_var($query['vault'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>4096]]);
            if ($page === false) throw new \InvalidArgumentException('Invalid vault page.');
            $vault = (int)$page;
        }
        $storage = $this->sdk->playerStorage();
        $data = $storage->read($type, $account, $character, $vault);
        if ($data === null) throw new \DomainException('This deployment does not publish a readable container.');
        $geometry = $data['geometry'] ?? [];
        if (empty($geometry['width']) || empty($geometry['height']) || !in_array($geometry['item_bytes'] ?? 0, [10,16,32], true)) {
            throw new \DomainException('Verified container geometry is unavailable.');
        }
        $hex = (string)($data['items_hex'] ?? $data['inventory_hex'] ?? '');
        $bytes = (int)$geometry['item_bytes'];
        if ($hex === '' || !ctype_xdigit($hex) || strlen($hex) % ($bytes * 2) !== 0) throw new \DomainException('Invalid container bytes.');
        $commerce = ($this->commerce)();
        $items = [];
        foreach ($storage->items($data) as $slot=>$item) {
            $raw = substr($hex, (int)$slot * $bytes * 2, $bytes * 2);
            $items[(int)$slot] = self::present($item, $commerce->tooltip()->buildPayload($item), $raw, (int)$slot);
        }
        $state = ['items_hex'=>$hex, 'items'=>(object)$items, 'locked'=>(bool)($data['locked'] ?? false)];
        if ($type === 'inventory') {
            $equipment = []; $bag = []; $offset = (int)($geometry['offset'] ?? 0);
            foreach ($items as $slot=>$item) {
                if ($slot < $offset) $equipment[$slot] = $item;
                else $bag[$slot - $offset] = $item;
            }
            $state['equipment'] = (object)$equipment; $state['bag'] = (object)$bag;
        }
        $resource = ['type'=>$type, 'character'=>$character];
        if ($type === 'ext_warehouse') $resource['vault'] = $vault;
        // The version names the page it read, so two vault pages are two
        // different versions of the same account.
        $version = $account.'|'.$character.'|'.$type.($type === 'ext_warehouse' ? '|'.$vault : '').'|'.$hex;
        return ['account'=>$account, 'resource'=>$resource, 'state'=>$state,
            'geometry'=>$geometry, 'expected_version'=>hash('sha256', $version),
            'write_ready'=>(bool)($data['write_ready'] ?? false),
            'write_block_reason'=>$this->sdk->playerStorage()->refusal($data)];
    }

    /**
     * A write of the visual workspace.
     *
     * Every write belongs to the SDK service that owns it: the account fields
     * and the password to the player editor, the moderation to the moderation
     * service, the balance to the currency adjustment, the character actions
     * to the character service and the item writes to the storage gateway. The
     * visual workspace owns no SQL and no rule; it only names the action and
     * hands the payload to its owner.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function mutate(string $action, array $payload): array
    {
        $this->authorize();
        if ($action === 'account/action') return $this->mutateAccount($payload);
        if ($action === 'character/action') return $this->mutateCharacter($payload);
        if ($action === 'item/mutate') return $this->mutateItem($payload);
        if ($action === 'item/preview') return $this->mutateItemPreview($payload);
        if ($action === 'draft/validate') return $this->mutateDraft($payload, false);
        if ($action === 'draft/save') return $this->mutateDraft($payload, true);
        throw new \InvalidArgumentException('Unknown visual action: ' . $action . '.');
    }

    /**
     * The batch draft of the visual workspace.
     *
     * A draft is a list of operations against one account, and it is either
     * applied or not: a validation runs the same checks without writing
     * anything, so an operator sees what a save would do before it does it.
     *
     * The idempotency key makes a replay a refusal instead of a second write.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function mutateDraft(array $payload, bool $apply): array
    {
        $account = $this->text($payload, 'account');
        $operations = $payload['operations'] ?? null;
        if (!is_array($operations) || $operations === []) throw new \InvalidArgumentException('A draft needs at least one operation.');
        if (count($operations) > 50) throw new \InvalidArgumentException('A draft may not carry more than fifty operations.');
        $key = (string)($payload['idempotency_key'] ?? '');
        if ($key === '' || strlen($key) > 120) throw new \InvalidArgumentException('A draft needs a bounded idempotency key.');
        $editor = $this->sdk->playerEditor();
        $editor->account($account);
        $planned = [];
        foreach ($operations as $operation) {
            if (!is_array($operation)) throw new \InvalidArgumentException('Invalid operation.');
            $type = (string)($operation['type'] ?? '');
            if ($type === 'account-fields') {
                $fields = is_array($operation['fields'] ?? null) ? $operation['fields'] : [];
                $planned[] = ['type' => $type, 'group' => 'account', 'fields' => $fields];
                continue;
            }
            if ($type === 'character-fields') {
                $char = (string)($operation['character'] ?? '');
                if ($char === '') throw new \InvalidArgumentException('A character-fields operation needs a character.');
                if (strcasecmp($editor->characterOwner($char), $account) !== 0) {
                    throw new \DomainException('Character does not belong to the selected account.');
                }
                $fields = is_array($operation['fields'] ?? null) ? $operation['fields'] : [];
                $planned[] = ['type' => $type, 'character' => $char, 'fields' => $fields];
                continue;
            }
            if ($type === 'balance') {
                $currency = strtolower((string)($operation['currency'] ?? ''));
                if ($currency === '') throw new \InvalidArgumentException('A balance operation needs a currency.');
                $group = $editor->group('coins', $account);
                if (!isset($group['fields'][$currency])) throw new \DomainException('Unknown currency: ' . $currency . '.');
                $planned[] = ['type' => $type, 'group' => 'coins', 'currency' => $currency, 'value' => (string)($operation['value'] ?? '0')];
                continue;
            }
            throw new \InvalidArgumentException('Unknown draft operation: ' . $type . '.');
        }
        if (!$apply) {
            return ['operations' => count($planned), 'applied' => false, 'message' => 'The draft was validated; nothing was written.'];
        }
        $written = 0;
        foreach ($planned as $operation) {
            if ($operation['type'] === 'account-fields') {
                $f = $operation['fields'];
                $accFields = [];
                foreach (['email', 'display_name', 'serial'] as $k) {
                    if (isset($f[$k])) $accFields[$k] = (string)$f[$k];
                }
                if (!empty($accFields)) {
                    $ver = (string)($editor->group('account', $account)['version'] ?? '');
                    $editor->save($account, '', 'account', $accFields, $ver);
                    $written++;
                }
                $accessFields = [];
                if (isset($f['block_code'])) $accessFields['blocked'] = (string)$f['block_code'];
                if (isset($f['control_code'])) $accessFields['account_control'] = (string)$f['control_code'];
                if (!empty($accessFields)) {
                    $ver = (string)($editor->group('access', $account)['version'] ?? '');
                    $editor->save($account, '', 'access', $accessFields, $ver);
                    $written++;
                }
                continue;
            }
            if ($operation['type'] === 'character-fields') {
                $char = $operation['character'];
                $f = $operation['fields'];
                // progression
                $prog = [];
                if (isset($f['level'])) $prog['level'] = (string)$f['level'];
                if (isset($f['resets'])) $prog['resets'] = (string)$f['resets'];
                if (isset($f['master_resets'])) $prog['grand_resets'] = (string)$f['master_resets'];
                elseif (isset($f['grand_resets'])) $prog['grand_resets'] = (string)$f['grand_resets'];
                if (isset($f['zen'])) $prog['zen'] = (string)$f['zen'];
                if (!empty($prog)) {
                    $ver = (string)($editor->group('progression', $account, $char)['version'] ?? '');
                    $editor->save($account, $char, 'progression', $prog, $ver);
                    $written++;
                }
                // stats
                $stats = [];
                if (isset($f['strength'])) $stats['strength'] = (string)$f['strength'];
                if (isset($f['dexterity'])) $stats['agility'] = (string)$f['dexterity'];
                elseif (isset($f['agility'])) $stats['agility'] = (string)$f['agility'];
                if (isset($f['vitality'])) $stats['vitality'] = (string)$f['vitality'];
                if (isset($f['energy'])) $stats['energy'] = (string)$f['energy'];
                if (isset($f['leadership'])) $stats['command'] = (string)$f['leadership'];
                elseif (isset($f['command'])) $stats['command'] = (string)$f['command'];
                if (isset($f['level_up_points'])) $stats['points'] = (string)$f['level_up_points'];
                elseif (isset($f['points'])) $stats['points'] = (string)$f['points'];
                if (!empty($stats)) {
                    $ver = (string)($editor->group('stats', $account, $char)['version'] ?? '');
                    $editor->save($account, $char, 'stats', $stats, $ver);
                    $written++;
                }
                // location
                $loc = [];
                if (isset($f['map'])) $loc['map'] = (string)$f['map'];
                if (isset($f['x'])) $loc['x'] = (string)$f['x'];
                if (isset($f['y'])) $loc['y'] = (string)$f['y'];
                if (!empty($loc)) {
                    $ver = (string)($editor->group('location', $account, $char)['version'] ?? '');
                    $editor->save($account, $char, 'location', $loc, $ver);
                    $written++;
                }
                // control
                $ctrl = [];
                if (isset($f['pk_level'])) $ctrl['pk_level'] = (string)$f['pk_level'];
                if (isset($f['pk_count'])) $ctrl['pk_count'] = (string)$f['pk_count'];
                if (isset($f['pk_time'])) $ctrl['pk_time'] = (string)$f['pk_time'];
                if (isset($f['ctl_code'])) $ctrl['control_code'] = (string)$f['ctl_code'];
                elseif (isset($f['control_code'])) $ctrl['control_code'] = (string)$f['control_code'];
                if (!empty($ctrl)) {
                    $ver = (string)($editor->group('control', $account, $char)['version'] ?? '');
                    $editor->save($account, $char, 'control', $ctrl, $ver);
                    $written++;
                }
                // master
                $master = [];
                if (isset($f['master_level'])) $master['master_level'] = (string)$f['master_level'];
                if (isset($f['master_points'])) $master['master_points'] = (string)$f['master_points'];
                if (!empty($master)) {
                    try {
                        $ver = (string)($editor->group('master', $account, $char)['version'] ?? '');
                        $editor->save($account, $char, 'master', $master, $ver);
                        $written++;
                    } catch (\Throwable $e) {}
                }
                // identity
                $ident = [];
                if (isset($f['class'])) $ident['class'] = (string)$f['class'];
                if (isset($f['name']) && $f['name'] !== $char) $ident['new_name'] = (string)$f['name'];
                if (!empty($ident)) {
                    $ver = (string)($editor->group('identity', $account, $char)['version'] ?? '');
                    $editor->save($account, $char, 'identity', $ident, $ver);
                    $written++;
                }
                continue;
            }
            if ($operation['type'] === 'balance') {
                $editor->save($account, '', 'coins', [$operation['currency'] => $operation['value']], '');
                $written++;
            }
        }
        return ['operations' => $written, 'applied' => true, 'message' => 'Workspace changes applied.'];
    }

    /**
     * The account writes.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function mutateAccount(array $payload): array
    {
        $account = $this->text($payload, 'account');
        $action = $this->text($payload, 'action');
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        $editor = $this->sdk->playerEditor();
        // The account has to exist before it can be changed.
        $editor->account($account);
        if ($action === 'save_fields') {
            $group = (string)($params['group'] ?? 'account');
            $version = (string)($payload['version'] ?? $params['version'] ?? '');
            $saved = $this->saveAccountFields($editor, $account, $params, (string)($payload['version'] ?? $params['version'] ?? ''));
            return ['message' => 'Account fields saved.', 'version' => $saved];
        }
        if ($action === 'password') {
            $password = (string)($params['password'] ?? '');
            if ($password === '' || strlen($password) > 64) throw new \InvalidArgumentException('Invalid password.');
            $editor->password($account, $password);
            return ['message' => 'Password changed.'];
        }
        if ($action === 'vip') {
            // The VIP rank and its expiry are a group of the account fields, so
            // they are saved by the editor that owns them.
            $saved = $editor->save($account, '', 'vip', $params, (string)($payload['version'] ?? ''));
            return ['message' => 'VIP rank saved.', 'version' => $saved];
        }
        if ($action === 'ban' || $action === 'unban') {
            $moderation = $this->sdk->playerModeration();
            $staff = (string)($payload['staff'] ?? 'owner');
            if ($action === 'ban') {
                $moderation->ban($account, (int)($params['days'] ?? 0), (string)($params['reason'] ?? ''), $staff);
                return ['message' => 'Account banned.'];
            }
            $moderation->unban($account, $staff);
            return ['message' => 'Account unbanned.'];
        }
        if ($action === 'balance_adjust') {
            $currency = strtolower((string)($params['currency'] ?? ''));
            if ($currency === '') throw new \InvalidArgumentException('Invalid currency.');
            $amount = (int)($params['amount'] ?? 0);
            $mode = (string)($params['mode'] ?? 'add');
            // The editor owns the coin columns, so the adjustment is read from
            // the current value and written back through the same owner.
            $group = $editor->group('coins', $account);
            $field = $group['fields'][$currency] ?? null;
            if ($field === null || !isset($group['row'][$field['column']])) {
                throw new \DomainException('Unknown currency: ' . $currency . '.');
            }
            $current = (int)$group['row'][$field['column']];
            $next = ($mode === 'subtract' || $mode === 'remove') ? $current - $amount : $current + $amount;
            if ($next < 0) throw new \DomainException('The balance cannot become negative.');
            $editor->save($account, '', 'coins', [$currency => (string)$next], (string)($payload['version'] ?? ''));
            return ['message' => 'Balance adjusted.', 'balance' => $next];
        }
        throw new \InvalidArgumentException('Unknown account action: ' . $action . '.');
    }

    /**
     * The character writes.
     *
     * The character service owns the character actions and their transaction.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function mutateCharacter(array $payload): array
    {
        $account = $this->text($payload, 'account');
        $character = $this->text($payload, 'character');
        $action = $this->text($payload, 'action');
        $editor = $this->sdk->playerEditor();
        $editor->account($account);
        if (strcasecmp($editor->characterOwner($character), $account) !== 0) {
            throw new \DomainException('Character does not belong to the selected account.');
        }
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
        if ($action === 'save_attributes') return $this->saveCharacterAttributes($editor, $account, $character, $params);
        // The workspace is the administration authority for a character's race
        // and name, and the administration editor owns them. The character panel
        // is the player authority: it charges the configured Zen, it asks the
        // player for the progression reset and it reads the player's own
        // confirmation, so the workspace never asks the panel to change a
        // character for an operator.
        if ($action === 'class_change' || $action === 'rename') {
            return $this->saveCharacterIdentity($editor, $account, $character, $params);
        }
        // The editor names the action the way the workspace does; the character
        // service names it the way the character panel does.
        $map = ['clear_pk' => 'clearpk', 'unstick' => 'unstick', 'reset_stats' => 'resetstats'];
        $serviceAction = $map[$action] ?? $action;
        $requestId = (string)($payload['request_id'] ?? '');
        if (!preg_match('/^[a-f0-9]{48}$/D', $requestId)) $requestId = $this->requestId();
        $result = $this->sdk->characters()->service($account, (int)($payload['userid'] ?? 0), $character, $serviceAction, $params, $requestId);
        return ['message' => is_string($result) && $result !== '' ? $result : 'Character action applied.'];
    }

    /**
     * The identity of a character, written by the administration editor.
     *
     * The identity group owns the race and the name. The current values are
     * read back, so a change to one of them never rewrites the other, and the
     * administration editor applies its own rules: the class has to be one the
     * profile supports, the character may not carry equipment, and a change of
     * race clears the class progression only when the operator confirmed it.
     *
     * @param \WebEngine\Backend\Omniversal\PlayerEditor $editor
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private function saveCharacterIdentity($editor, string $account, string $character, array $params): array
    {
        $group = $editor->group('identity', $account, $character);
        $values = [];
        foreach ((array)($group['fields'] ?? []) as $field => $definition) {
            if (isset($params[$field])) { $values[$field] = (string)$params[$field]; continue; }
            if (isset($group['row'][$definition['column']])) $values[$field] = (string)$group['row'][$definition['column']];
        }
        if (isset($params['new_name'])) $values['new_name'] = (string)$params['new_name'];
        if (isset($params['reset_class_progress'])) $values['reset_class_progress'] = (string)$params['reset_class_progress'];
        $saved = $editor->save($account, $character, 'identity', $values, (string)($group['version'] ?? ''));
        return ['message' => 'Character identity saved.', 'new_name' => (string)$saved];
    }

    private function saveAccountFields($editor, string $account, array $params, string $version): string
    {
        $group = (string)($params['group'] ?? '');
        $saved = '';
        if ($group === '' || $group === 'account') {
            $cur = $editor->group('account', $account);
            $accFields = [];
            foreach (['email', 'display_name', 'serial'] as $k) {
                if (isset($params[$k])) {
                    $accFields[$k] = (string)$params[$k];
                } else {
                    $col = $cur['fields'][$k]['column'] ?? null;
                    if ($col !== null && isset($cur['row'][$col])) $accFields[$k] = (string)$cur['row'][$col];
                }
            }
            if (!empty($accFields)) {
                $ver = $version !== '' ? $version : (string)($cur['version'] ?? '');
                $saved = $editor->save($account, '', 'account', $accFields, $ver);
            }
        }
        if ($group === '' || $group === 'access') {
            $cur = $editor->group('access', $account);
            $accessFields = [];
            if (isset($params['blocked'])) $accessFields['blocked'] = (string)$params['blocked'];
            elseif (isset($params['block_code'])) $accessFields['blocked'] = (string)$params['block_code'];
            else {
                $col = $cur['fields']['blocked']['column'] ?? null;
                if ($col !== null && isset($cur['row'][$col])) $accessFields['blocked'] = (string)$cur['row'][$col];
            }
            if (isset($params['control_code'])) $accessFields['account_control'] = (string)$params['control_code'];
            elseif (isset($params['account_control'])) $accessFields['account_control'] = (string)$params['account_control'];
            else {
                $col = $cur['fields']['account_control']['column'] ?? null;
                if ($col !== null && isset($cur['row'][$col])) $accessFields['account_control'] = (string)$cur['row'][$col];
            }
            if (!empty($accessFields)) {
                $ver = (string)($cur['version'] ?? '');
                $savedAccess = $editor->save($account, '', 'access', $accessFields, $ver);
                if ($saved === '') $saved = $savedAccess;
            }
        }
        return $saved;
    }

    private function saveCharacterAttributes($editor, string $account, string $character, array $params): array
    {
        $written = 0;
        // 1. progression
        $progGroup = $editor->group('progression', $account, $character);
        $prog = [];
        $pMap = ['level'=>'level','resets'=>'resets','grand_resets'=>'grand_resets','master_resets'=>'grand_resets','zen'=>'zen'];
        foreach ($progGroup['fields'] as $fKey => $fDef) {
            $val = null;
            foreach ($pMap as $pKey => $tKey) {
                if ($tKey === $fKey && isset($params[$pKey])) { $val = (string)$params[$pKey]; break; }
            }
            if ($val !== null) $prog[$fKey] = $val;
            elseif (isset($progGroup['row'][$fDef['column']])) $prog[$fKey] = (string)$progGroup['row'][$fDef['column']];
        }
        if (!empty($prog)) {
            $ver = (string)($progGroup['version'] ?? '');
            $editor->save($account, $character, 'progression', $prog, $ver);
            $written++;
        }

        // 2. stats
        $statsGroup = $editor->group('stats', $account, $character);
        $stats = [];
        $sMap = ['strength'=>'strength','agility'=>'agility','dexterity'=>'agility','vitality'=>'vitality','energy'=>'energy','command'=>'command','leadership'=>'command','points'=>'points','level_up_points'=>'points'];
        foreach ($statsGroup['fields'] as $fKey => $fDef) {
            $val = null;
            foreach ($sMap as $pKey => $tKey) {
                if ($tKey === $fKey && isset($params[$pKey])) { $val = (string)$params[$pKey]; break; }
            }
            if ($val !== null) $stats[$fKey] = $val;
            elseif (isset($statsGroup['row'][$fDef['column']])) $stats[$fKey] = (string)$statsGroup['row'][$fDef['column']];
        }
        if (!empty($stats)) {
            $ver = (string)($statsGroup['version'] ?? '');
            $editor->save($account, $character, 'stats', $stats, $ver);
            $written++;
        }

        // 3. location
        $locGroup = $editor->group('location', $account, $character);
        $loc = [];
        foreach ($locGroup['fields'] as $fKey => $fDef) {
            if (isset($params[$fKey])) $loc[$fKey] = (string)$params[$fKey];
            elseif (isset($locGroup['row'][$fDef['column']])) $loc[$fKey] = (string)$locGroup['row'][$fDef['column']];
        }
        if (!empty($loc)) {
            $ver = (string)($locGroup['version'] ?? '');
            $editor->save($account, $character, 'location', $loc, $ver);
            $written++;
        }

        // 4. control
        $ctrlGroup = $editor->group('control', $account, $character);
        $ctrl = [];
        $cMap = ['pk_level'=>'pk_level','pk_count'=>'pk_count','pk_time'=>'pk_time','control_code'=>'control_code','ctl_code'=>'control_code'];
        foreach ($ctrlGroup['fields'] as $fKey => $fDef) {
            $val = null;
            foreach ($cMap as $pKey => $tKey) {
                if ($tKey === $fKey && isset($params[$pKey])) { $val = (string)$params[$pKey]; break; }
            }
            if ($val !== null) $ctrl[$fKey] = $val;
            elseif (isset($ctrlGroup['row'][$fDef['column']])) $ctrl[$fKey] = (string)$ctrlGroup['row'][$fDef['column']];
        }
        if (!empty($ctrl)) {
            $ver = (string)($ctrlGroup['version'] ?? '');
            $editor->save($account, $character, 'control', $ctrl, $ver);
            $written++;
        }

        // 5. master
        try {
            $masterGroup = $editor->group('master', $account, $character);
            if (!empty($masterGroup['fields'])) {
                $master = [];
                foreach ($masterGroup['fields'] as $fKey => $fDef) {
                    if (isset($params[$fKey])) $master[$fKey] = (string)$params[$fKey];
                    elseif (isset($masterGroup['row'][$fDef['column']])) $master[$fKey] = (string)$masterGroup['row'][$fDef['column']];
                }
                if (!empty($master)) {
                    $ver = (string)($masterGroup['version'] ?? '');
                    $editor->save($account, $character, 'master', $master, $ver);
                    $written++;
                }
            }
        } catch (\Throwable $e) {}

        return ['message' => 'Character attributes saved for ' . $character . '.', 'updated' => $written];
    }

    /**
     * The item writes.
     *
     * The storage gateway owns the offline proof, the geometry, the packing
     * rule and the compare-and-set. The workspace only names the container,
     * the slot and the item.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function mutateItem(array $payload): array
    {
        $account = $this->text($payload, 'account');
        $container = $this->text($payload, 'target');
        if (!in_array($container, ['inventory', 'warehouse', 'ext_warehouse'], true)) {
            throw new \InvalidArgumentException('Invalid container.');
        }
        $character = (string)($payload['character'] ?? '');
        $vault = max(1, (int)($payload['vault'] ?? 1));
        $slot = (int)($payload['slot'] ?? 0);
        $action = $this->text($payload, 'action');
        $storage = $this->sdk->playerStorage();
        if ($container === 'inventory' && $character === '') throw new \InvalidArgumentException('Select a character.');
        if ($action === 'insert') {
            $item = is_array($payload['item'] ?? null) ? $payload['item'] : null;
            if ($item === null) throw new \InvalidArgumentException('An item is required.');
            $result = $storage->insert($account, $container, $character, $vault, $item, $slot >= 0 ? $slot : null);
            return ['message' => 'Item inserted.', 'result' => $this->presentedResult($result)];
        }
        if ($action === 'update') {
            $item = is_array($payload['item'] ?? null) ? $payload['item'] : null;
            if ($item === null) throw new \InvalidArgumentException('An item is required.');
            $result = $storage->replace($account, $container, $character, $vault, $slot, $item);
            return ['message' => 'Item saved.', 'result' => $this->presentedResult($result)];
        }
        if ($action === 'delete') {
            $serial = isset($payload['serial']) && is_string($payload['serial']) && $payload['serial'] !== '' ? $payload['serial'] : null;
            $result = $storage->remove($account, $container, $character, $vault, $slot, $serial);
            return ['message' => 'Item removed.', 'result' => $this->presentedResult($result)];
        }
        throw new \InvalidArgumentException('Unknown item action: ' . $action . '.');
    }

    /**
     * The result of a storage mutation, presented for the API boundary.
     *
     * The storage layer answers a mutation with the stored item and its
     * original bytes. Those bytes are not valid UTF-8, so a payload that
     * carries them cannot be encoded as JSON: the answer would fail after the
     * write already committed, and the workspace would report a failed
     * injection for an item that was really written. The presentation
     * authority keeps the bytes inside the storage layer and publishes the
     * item the way a read does.
     *
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function presentedResult(array $result): array
    {
        $item = is_array($result['item'] ?? null) ? $result['item'] : null;
        if ($item !== null) {
            $raw = isset($item['raw']) && is_string($item['raw']) ? $item['raw'] : '';
            $payload = [];
            try { $payload = ($this->commerce)()->tooltip()->buildPayload($item); }
            catch (\Throwable $error) { $payload = []; }
            $result['item'] = self::present($item, $payload, $raw === '' ? '' : strtoupper(bin2hex($raw)), (int)($result['slot'] ?? 0));
        }
        unset($result['raw_binary']);
        return $result;
    }

    /**
     * A request identity for the character service's replay protection.
     *
     * The character panel keys its replay protection on a forty-eight
     * character hexadecimal identity, so the workspace answers with one the
     * panel accepts instead of a shorter diagnostic identity it refuses.
     */
    private function requestId(): string
    {
        return bin2hex(random_bytes(24));
    }

    /**
     * Preview an item in the item maker with live tooltip payload and hex encoding.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function mutateItemPreview(array $payload): array
    {
        $group = max(0, min(15, (int)($payload['group'] ?? 0)));
        $index = max(0, min(511, (int)($payload['index'] ?? 0)));
        $level = max(0, min(15, (int)($payload['level'] ?? 0)));
        $durability = max(0, min(255, (int)($payload['durability'] ?? 255)));
        $skill = !empty($payload['skill']);
        $luck = !empty($payload['luck']);
        $additional = max(0, min(7, (int)($payload['additional'] ?? 0)));
        $excellent = max(0, min(63, (int)($payload['excellent'] ?? 0)));
        $ancient = max(0, min(2, (int)($payload['ancient'] ?? 0)));
        $harmony = max(0, min(255, (int)($payload['harmony'] ?? 0)));
        $option380 = !empty($payload['option380']);
        $sockets = is_array($payload['sockets'] ?? null) ? array_map('intval', $payload['sockets']) : [255, 255, 255, 255, 255];
        $serial = (string)($payload['serial'] ?? '0');

        $item = [
            'group' => $group,
            'index' => $index,
            'level' => $level,
            'durability' => $durability,
            'skill' => $skill,
            'luck' => $luck,
            'additional' => $additional,
            'excellent' => $excellent,
            'ancient' => $ancient,
            'harmony' => $harmony,
            'option380' => $option380,
            'sockets' => $sockets,
            'serial' => $serial,
        ];

        $commerce = ($this->commerce)();
        $codec = $this->sdk->itemCommerce()->codec();
        // The preview only reads. It resolves the item against the catalog,
        // which can take a moment on a remote database, and a page that asks
        // the server a question must never hold the session lock while the
        // administrator saves the form.
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            $binary = $codec->encode($item);
            $hex = strtoupper(bin2hex($binary));
        } catch (\Throwable $e) {
            $hex = str_repeat('0', $codec->byteSize() * 2);
        }
        $payloadData = $commerce->tooltip()->buildPayload($item);
        $present = self::present($item, $payloadData, $hex, 0);
        return [
            'item' => $present,
            'hex' => $hex,
        ];
    }

    /**
     * Standard MU Online items by category for visual workspace catalog picker.
     *
     * @return array<int, array{index:int,name:string,width:int,height:int,max_durability:int}>
     */
    public static function defaultCatalogItems(int $group): array
    {
        $catalog = [
            0 => [
                ['index' => 0, 'name' => 'Kris', 'width' => 1, 'height' => 3, 'max_durability' => 20],
                ['index' => 1, 'name' => 'Short Sword', 'width' => 1, 'height' => 3, 'max_durability' => 22],
                ['index' => 2, 'name' => 'Rapier', 'width' => 1, 'height' => 3, 'max_durability' => 23],
                ['index' => 3, 'name' => 'Light Saber', 'width' => 1, 'height' => 3, 'max_durability' => 25],
                ['index' => 4, 'name' => 'Assassin Sword', 'width' => 1, 'height' => 3, 'max_durability' => 27],
                ['index' => 5, 'name' => 'Blade', 'width' => 1, 'height' => 3, 'max_durability' => 30],
                ['index' => 6, 'name' => 'Gladius', 'width' => 1, 'height' => 3, 'max_durability' => 32],
                ['index' => 7, 'name' => 'Falchion', 'width' => 1, 'height' => 3, 'max_durability' => 35],
                ['index' => 8, 'name' => 'Serpent Sword', 'width' => 1, 'height' => 3, 'max_durability' => 37],
                ['index' => 9, 'name' => 'Sword of Salamander', 'width' => 2, 'height' => 3, 'max_durability' => 40],
                ['index' => 10, 'name' => 'Light Speer', 'width' => 1, 'height' => 3, 'max_durability' => 42],
                ['index' => 11, 'name' => 'Legendary Sword', 'width' => 1, 'height' => 3, 'max_durability' => 45],
                ['index' => 12, 'name' => 'Heliacal Sword', 'width' => 1, 'height' => 3, 'max_durability' => 48],
                ['index' => 13, 'name' => 'Double Blade', 'width' => 1, 'height' => 3, 'max_durability' => 50],
                ['index' => 14, 'name' => 'Lighting Sword', 'width' => 1, 'height' => 3, 'max_durability' => 52],
                ['index' => 15, 'name' => 'Giant Sword', 'width' => 1, 'height' => 3, 'max_durability' => 55],
                ['index' => 16, 'name' => 'Sword of Destruction', 'width' => 1, 'height' => 3, 'max_durability' => 60],
                ['index' => 17, 'name' => 'Dark Breaker', 'width' => 1, 'height' => 3, 'max_durability' => 65],
                ['index' => 18, 'name' => 'Thunder Sword', 'width' => 1, 'height' => 3, 'max_durability' => 70],
                ['index' => 19, 'name' => 'Divine Sword of Archangel', 'width' => 1, 'height' => 3, 'max_durability' => 85],
                ['index' => 20, 'name' => 'Knight Blade', 'width' => 1, 'height' => 3, 'max_durability' => 75],
                ['index' => 21, 'name' => 'Dark Reign Blade', 'width' => 1, 'height' => 3, 'max_durability' => 80],
                ['index' => 22, 'name' => 'Bone Blade', 'width' => 1, 'height' => 3, 'max_durability' => 85],
                ['index' => 23, 'name' => 'Explosion Blade', 'width' => 1, 'height' => 3, 'max_durability' => 85],
                ['index' => 24, 'name' => 'Daybreak', 'width' => 1, 'height' => 3, 'max_durability' => 85],
                ['index' => 25, 'name' => 'Sword Dancer', 'width' => 1, 'height' => 3, 'max_durability' => 85],
                ['index' => 31, 'name' => 'Rune Bastard Sword', 'width' => 1, 'height' => 3, 'max_durability' => 90],
            ],
            1 => [
                ['index' => 0, 'name' => 'Small Axe', 'width' => 1, 'height' => 3, 'max_durability' => 18],
                ['index' => 1, 'name' => 'Hand Axe', 'width' => 1, 'height' => 3, 'max_durability' => 20],
                ['index' => 2, 'name' => 'Double Axe', 'width' => 2, 'height' => 3, 'max_durability' => 24],
                ['index' => 3, 'name' => 'Tomahawk', 'width' => 1, 'height' => 3, 'max_durability' => 28],
                ['index' => 4, 'name' => 'Fairy Axe', 'width' => 1, 'height' => 3, 'max_durability' => 32],
                ['index' => 5, 'name' => 'Battle Axe', 'width' => 2, 'height' => 3, 'max_durability' => 36],
                ['index' => 6, 'name' => 'Nikkea Axe', 'width' => 2, 'height' => 3, 'max_durability' => 40],
                ['index' => 7, 'name' => 'Larkan Axe', 'width' => 2, 'height' => 3, 'max_durability' => 46],
                ['index' => 8, 'name' => 'Crescent Axe', 'width' => 2, 'height' => 3, 'max_durability' => 54],
            ],
            2 => [
                ['index' => 0, 'name' => 'Mace', 'width' => 1, 'height' => 3, 'max_durability' => 22],
                ['index' => 1, 'name' => 'Morning Star', 'width' => 1, 'height' => 3, 'max_durability' => 25],
                ['index' => 2, 'name' => 'Flail', 'width' => 1, 'height' => 3, 'max_durability' => 28],
                ['index' => 3, 'name' => 'Great Hammer', 'width' => 2, 'height' => 3, 'max_durability' => 32],
                ['index' => 4, 'name' => 'Crystal Morning Star', 'width' => 1, 'height' => 3, 'max_durability' => 38],
                ['index' => 5, 'name' => 'Crystal Sword', 'width' => 1, 'height' => 3, 'max_durability' => 44],
                ['index' => 6, 'name' => 'Chaos Dragon Axe', 'width' => 2, 'height' => 3, 'max_durability' => 55],
                ['index' => 7, 'name' => 'Elemental Mace', 'width' => 1, 'height' => 3, 'max_durability' => 60],
                ['index' => 8, 'name' => 'Battle Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 50],
                ['index' => 9, 'name' => 'Master Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 55],
                ['index' => 10, 'name' => 'Great Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 60],
                ['index' => 11, 'name' => 'Lord Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 65],
                ['index' => 12, 'name' => 'Great Lord Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 75],
                ['index' => 13, 'name' => 'Absolute Scepter of Archangel', 'width' => 1, 'height' => 3, 'max_durability' => 85],
                ['index' => 14, 'name' => 'Solay Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 80],
                ['index' => 15, 'name' => 'Shining Scepter', 'width' => 1, 'height' => 3, 'max_durability' => 85],
            ],
            3 => [
                ['index' => 0, 'name' => 'Light Spear', 'width' => 1, 'height' => 4, 'max_durability' => 25],
                ['index' => 1, 'name' => 'Spear', 'width' => 1, 'height' => 4, 'max_durability' => 28],
                ['index' => 2, 'name' => 'Dragon Lance', 'width' => 1, 'height' => 4, 'max_durability' => 32],
                ['index' => 3, 'name' => 'Giant Trident', 'width' => 1, 'height' => 4, 'max_durability' => 36],
                ['index' => 4, 'name' => 'Serpent Spear', 'width' => 1, 'height' => 4, 'max_durability' => 40],
                ['index' => 5, 'name' => 'Great Scythe', 'width' => 2, 'height' => 4, 'max_durability' => 45],
                ['index' => 6, 'name' => 'Bill of Balrog', 'width' => 2, 'height' => 4, 'max_durability' => 52],
                ['index' => 7, 'name' => 'Berdysh', 'width' => 2, 'height' => 4, 'max_durability' => 58],
                ['index' => 8, 'name' => 'Great Trident', 'width' => 2, 'height' => 4, 'max_durability' => 65],
                ['index' => 9, 'name' => 'Dragon Spear', 'width' => 2, 'height' => 4, 'max_durability' => 75],
            ],
            4 => [
                ['index' => 0, 'name' => 'Short Bow', 'width' => 2, 'height' => 3, 'max_durability' => 20],
                ['index' => 1, 'name' => 'Bow', 'width' => 2, 'height' => 3, 'max_durability' => 24],
                ['index' => 2, 'name' => 'Elven Bow', 'width' => 2, 'height' => 3, 'max_durability' => 28],
                ['index' => 3, 'name' => 'Battle Bow', 'width' => 2, 'height' => 3, 'max_durability' => 32],
                ['index' => 4, 'name' => 'Tiger Bow', 'width' => 2, 'height' => 3, 'max_durability' => 36],
                ['index' => 5, 'name' => 'Silver Bow', 'width' => 2, 'height' => 3, 'max_durability' => 40],
                ['index' => 6, 'name' => 'Chaos Nature Bow', 'width' => 2, 'height' => 3, 'max_durability' => 50],
                ['index' => 7, 'name' => 'Celestial Bow', 'width' => 2, 'height' => 3, 'max_durability' => 58],
                ['index' => 8, 'name' => 'Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 9, 'name' => 'Golden Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 10, 'name' => 'Arquebus', 'width' => 2, 'height' => 2, 'max_durability' => 35],
                ['index' => 11, 'name' => 'Light Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 12, 'name' => 'Serpent Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 13, 'name' => 'Bluewing Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 52],
                ['index' => 14, 'name' => 'Aquagold Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 58],
                ['index' => 15, 'name' => 'Saint Crossbow', 'width' => 2, 'height' => 2, 'max_durability' => 65],
                ['index' => 16, 'name' => 'Divine Crossbow of Archangel', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 17, 'name' => 'Great Reign Crossbow', 'width' => 2, 'height' => 3, 'max_durability' => 75],
                ['index' => 18, 'name' => 'Arrow', 'width' => 1, 'height' => 2, 'max_durability' => 255],
                ['index' => 19, 'name' => 'Bolt', 'width' => 1, 'height' => 2, 'max_durability' => 255],
                ['index' => 22, 'name' => 'Albatross Bow', 'width' => 2, 'height' => 3, 'max_durability' => 80],
            ],
            5 => [
                ['index' => 0, 'name' => 'Skull Staff', 'width' => 1, 'height' => 3, 'max_durability' => 20],
                ['index' => 1, 'name' => 'Angelic Staff', 'width' => 1, 'height' => 3, 'max_durability' => 25],
                ['index' => 2, 'name' => 'Serpent Staff', 'width' => 1, 'height' => 3, 'max_durability' => 30],
                ['index' => 3, 'name' => 'Thunder Staff', 'width' => 1, 'height' => 3, 'max_durability' => 35],
                ['index' => 4, 'name' => 'Gorgon Staff', 'width' => 1, 'height' => 3, 'max_durability' => 40],
                ['index' => 5, 'name' => 'Legendary Staff', 'width' => 1, 'height' => 3, 'max_durability' => 46],
                ['index' => 6, 'name' => 'Resurrection Staff', 'width' => 1, 'height' => 3, 'max_durability' => 54],
                ['index' => 7, 'name' => 'Chaos Lightning Staff', 'width' => 1, 'height' => 4, 'max_durability' => 58],
                ['index' => 8, 'name' => 'Kundun Staff', 'width' => 1, 'height' => 4, 'max_durability' => 75],
                ['index' => 9, 'name' => 'Grand Viper Staff', 'width' => 1, 'height' => 4, 'max_durability' => 70],
                ['index' => 10, 'name' => 'Divine Staff of Archangel', 'width' => 1, 'height' => 4, 'max_durability' => 85],
                ['index' => 11, 'name' => 'Platina Staff', 'width' => 1, 'height' => 4, 'max_durability' => 80],
                ['index' => 12, 'name' => 'Mystery Staff', 'width' => 1, 'height' => 4, 'max_durability' => 80],
                ['index' => 13, 'name' => 'Violent Wind Staff', 'width' => 1, 'height' => 4, 'max_durability' => 80],
                ['index' => 14, 'name' => 'Red Wing Staff', 'width' => 1, 'height' => 4, 'max_durability' => 85],
                ['index' => 15, 'name' => 'Ancient Stick', 'width' => 1, 'height' => 4, 'max_durability' => 85],
                ['index' => 16, 'name' => 'Book of Sahamutt', 'width' => 1, 'height' => 2, 'max_durability' => 50],
                ['index' => 17, 'name' => 'Book of Neil', 'width' => 1, 'height' => 2, 'max_durability' => 55],
                ['index' => 18, 'name' => 'Book of Lagle', 'width' => 1, 'height' => 2, 'max_durability' => 60],
            ],
            6 => [
                ['index' => 0, 'name' => 'Small Shield', 'width' => 2, 'height' => 2, 'max_durability' => 20],
                ['index' => 1, 'name' => 'Horn Shield', 'width' => 2, 'height' => 2, 'max_durability' => 24],
                ['index' => 2, 'name' => 'Kite Shield', 'width' => 2, 'height' => 2, 'max_durability' => 28],
                ['index' => 3, 'name' => 'Elven Shield', 'width' => 2, 'height' => 2, 'max_durability' => 32],
                ['index' => 4, 'name' => 'Buckler', 'width' => 2, 'height' => 2, 'max_durability' => 36],
                ['index' => 5, 'name' => 'Dragon Slayer Shield', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 6, 'name' => 'Skull Shield', 'width' => 2, 'height' => 2, 'max_durability' => 44],
                ['index' => 7, 'name' => 'Spiked Shield', 'width' => 2, 'height' => 2, 'max_durability' => 48],
                ['index' => 8, 'name' => 'Tower Shield', 'width' => 2, 'height' => 2, 'max_durability' => 52],
                ['index' => 9, 'name' => 'Iron Crown Shield', 'width' => 2, 'height' => 2, 'max_durability' => 56],
                ['index' => 10, 'name' => 'Big Round Shield', 'width' => 2, 'height' => 2, 'max_durability' => 60],
                ['index' => 11, 'name' => 'Serpent Shield', 'width' => 2, 'height' => 2, 'max_durability' => 64],
                ['index' => 12, 'name' => 'Bronze Shield', 'width' => 2, 'height' => 2, 'max_durability' => 68],
                ['index' => 13, 'name' => 'Dragon Shield', 'width' => 2, 'height' => 2, 'max_durability' => 72],
                ['index' => 14, 'name' => 'Legendary Shield', 'width' => 2, 'height' => 2, 'max_durability' => 76],
                ['index' => 15, 'name' => 'Grand Soul Shield', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 16, 'name' => 'Chaos Dragon Shield', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 17, 'name' => 'Crimson Glory Shield', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 18, 'name' => 'Salamander Shield', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 19, 'name' => 'Frost Barrier Shield', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 20, 'name' => 'Guardian Shield', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 21, 'name' => 'Cross Shield', 'width' => 2, 'height' => 2, 'max_durability' => 85],
            ],
            7 => [
                ['index' => 0, 'name' => 'Bronze Helm', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 1, 'name' => 'Dragon Helm', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 2, 'name' => 'Pad Helm', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 3, 'name' => 'Legendary Helm', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 4, 'name' => 'Bone Helm', 'width' => 2, 'height' => 2, 'max_durability' => 35],
                ['index' => 5, 'name' => 'Leather Helm', 'width' => 2, 'height' => 2, 'max_durability' => 20],
                ['index' => 6, 'name' => 'Scale Helm', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 7, 'name' => 'Sphinx Helm', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 8, 'name' => 'Brass Helm', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 9, 'name' => 'Plate Helm', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 10, 'name' => 'Vine Helm', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 11, 'name' => 'Silk Helm', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 12, 'name' => 'Wind Helm', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 13, 'name' => 'Spirit Helm', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 14, 'name' => 'Guardian Helm', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 16, 'name' => 'Black Dragon Helm', 'width' => 2, 'height' => 2, 'max_durability' => 65],
                ['index' => 17, 'name' => 'Dark Phoenix Helm', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 18, 'name' => 'Grand Soul Helm', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 19, 'name' => 'Divine Helm', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 21, 'name' => 'Great Dragon Helm', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 22, 'name' => 'Dark Soul Helm', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 24, 'name' => 'Red Spirit Helm', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 26, 'name' => 'Adamantine Helm', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 27, 'name' => 'Dark Master Helm', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 28, 'name' => 'Dragon Knight Helm', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 29, 'name' => 'Venom Mist Helm', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 30, 'name' => 'Sylpid Ray Helm', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 31, 'name' => 'Volcano Helm', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 32, 'name' => 'Sunlight Helm', 'width' => 2, 'height' => 2, 'max_durability' => 85],
            ],
            8 => [
                ['index' => 0, 'name' => 'Bronze Armor', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 1, 'name' => 'Dragon Armor', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 2, 'name' => 'Pad Armor', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 3, 'name' => 'Legendary Armor', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 4, 'name' => 'Bone Armor', 'width' => 2, 'height' => 2, 'max_durability' => 35],
                ['index' => 5, 'name' => 'Leather Armor', 'width' => 2, 'height' => 2, 'max_durability' => 20],
                ['index' => 6, 'name' => 'Scale Armor', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 7, 'name' => 'Sphinx Armor', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 8, 'name' => 'Brass Armor', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 9, 'name' => 'Plate Armor', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 10, 'name' => 'Vine Armor', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 11, 'name' => 'Silk Armor', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 12, 'name' => 'Wind Armor', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 13, 'name' => 'Spirit Armor', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 14, 'name' => 'Guardian Armor', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 15, 'name' => 'Storm Crow Armor', 'width' => 2, 'height' => 2, 'max_durability' => 60],
                ['index' => 16, 'name' => 'Black Dragon Armor', 'width' => 2, 'height' => 2, 'max_durability' => 65],
                ['index' => 17, 'name' => 'Dark Phoenix Armor', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 18, 'name' => 'Grand Soul Armor', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 19, 'name' => 'Divine Armor', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 20, 'name' => 'Thunder Hawk Armor', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 21, 'name' => 'Great Dragon Armor', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 22, 'name' => 'Dark Soul Armor', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 23, 'name' => 'Hurricane Armor', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 24, 'name' => 'Red Spirit Armor', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 26, 'name' => 'Adamantine Armor', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 27, 'name' => 'Dark Master Armor', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 28, 'name' => 'Dragon Knight Armor', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 29, 'name' => 'Venom Mist Armor', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 30, 'name' => 'Sylpid Ray Armor', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 31, 'name' => 'Volcano Armor', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 32, 'name' => 'Sunlight Armor', 'width' => 2, 'height' => 2, 'max_durability' => 85],
            ],
            9 => [
                ['index' => 0, 'name' => 'Bronze Pants', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 1, 'name' => 'Dragon Pants', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 2, 'name' => 'Pad Pants', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 3, 'name' => 'Legendary Pants', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 4, 'name' => 'Bone Pants', 'width' => 2, 'height' => 2, 'max_durability' => 35],
                ['index' => 5, 'name' => 'Leather Pants', 'width' => 2, 'height' => 2, 'max_durability' => 20],
                ['index' => 6, 'name' => 'Scale Pants', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 7, 'name' => 'Sphinx Pants', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 8, 'name' => 'Brass Pants', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 9, 'name' => 'Plate Pants', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 10, 'name' => 'Vine Pants', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 11, 'name' => 'Silk Pants', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 12, 'name' => 'Wind Pants', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 13, 'name' => 'Spirit Pants', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 14, 'name' => 'Guardian Pants', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 15, 'name' => 'Storm Crow Pants', 'width' => 2, 'height' => 2, 'max_durability' => 60],
                ['index' => 16, 'name' => 'Black Dragon Pants', 'width' => 2, 'height' => 2, 'max_durability' => 65],
                ['index' => 17, 'name' => 'Dark Phoenix Pants', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 18, 'name' => 'Grand Soul Pants', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 19, 'name' => 'Divine Pants', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 20, 'name' => 'Thunder Hawk Pants', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 21, 'name' => 'Great Dragon Pants', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 22, 'name' => 'Dark Soul Pants', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 23, 'name' => 'Hurricane Pants', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 24, 'name' => 'Red Spirit Pants', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 26, 'name' => 'Adamantine Pants', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 27, 'name' => 'Dark Master Pants', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 28, 'name' => 'Dragon Knight Pants', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 29, 'name' => 'Venom Mist Pants', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 30, 'name' => 'Sylpid Ray Pants', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 31, 'name' => 'Volcano Pants', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 32, 'name' => 'Sunlight Pants', 'width' => 2, 'height' => 2, 'max_durability' => 85],
            ],
            10 => [
                ['index' => 0, 'name' => 'Bronze Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 1, 'name' => 'Dragon Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 2, 'name' => 'Pad Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 3, 'name' => 'Legendary Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 4, 'name' => 'Bone Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 35],
                ['index' => 5, 'name' => 'Leather Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 20],
                ['index' => 6, 'name' => 'Scale Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 7, 'name' => 'Sphinx Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 8, 'name' => 'Brass Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 9, 'name' => 'Plate Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 10, 'name' => 'Vine Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 11, 'name' => 'Silk Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 12, 'name' => 'Wind Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 13, 'name' => 'Spirit Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 14, 'name' => 'Guardian Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 15, 'name' => 'Storm Crow Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 60],
                ['index' => 16, 'name' => 'Black Dragon Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 65],
                ['index' => 17, 'name' => 'Dark Phoenix Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 18, 'name' => 'Grand Soul Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 19, 'name' => 'Divine Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 20, 'name' => 'Thunder Hawk Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 21, 'name' => 'Great Dragon Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 22, 'name' => 'Dark Soul Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 23, 'name' => 'Hurricane Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 24, 'name' => 'Red Spirit Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 26, 'name' => 'Adamantine Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 27, 'name' => 'Dark Master Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 28, 'name' => 'Dragon Knight Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 29, 'name' => 'Venom Mist Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 30, 'name' => 'Sylpid Ray Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 31, 'name' => 'Volcano Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 32, 'name' => 'Sunlight Gloves', 'width' => 2, 'height' => 2, 'max_durability' => 85],
            ],
            11 => [
                ['index' => 0, 'name' => 'Bronze Boots', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 1, 'name' => 'Dragon Boots', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 2, 'name' => 'Pad Boots', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 3, 'name' => 'Legendary Boots', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 4, 'name' => 'Bone Boots', 'width' => 2, 'height' => 2, 'max_durability' => 35],
                ['index' => 5, 'name' => 'Leather Boots', 'width' => 2, 'height' => 2, 'max_durability' => 20],
                ['index' => 6, 'name' => 'Scale Boots', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 7, 'name' => 'Sphinx Boots', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 8, 'name' => 'Brass Boots', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 9, 'name' => 'Plate Boots', 'width' => 2, 'height' => 2, 'max_durability' => 50],
                ['index' => 10, 'name' => 'Vine Boots', 'width' => 2, 'height' => 2, 'max_durability' => 25],
                ['index' => 11, 'name' => 'Silk Boots', 'width' => 2, 'height' => 2, 'max_durability' => 30],
                ['index' => 12, 'name' => 'Wind Boots', 'width' => 2, 'height' => 2, 'max_durability' => 40],
                ['index' => 13, 'name' => 'Spirit Boots', 'width' => 2, 'height' => 2, 'max_durability' => 45],
                ['index' => 14, 'name' => 'Guardian Boots', 'width' => 2, 'height' => 2, 'max_durability' => 55],
                ['index' => 15, 'name' => 'Storm Crow Boots', 'width' => 2, 'height' => 2, 'max_durability' => 60],
                ['index' => 16, 'name' => 'Black Dragon Boots', 'width' => 2, 'height' => 2, 'max_durability' => 65],
                ['index' => 17, 'name' => 'Dark Phoenix Boots', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 18, 'name' => 'Grand Soul Boots', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 19, 'name' => 'Divine Boots', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 20, 'name' => 'Thunder Hawk Boots', 'width' => 2, 'height' => 2, 'max_durability' => 75],
                ['index' => 21, 'name' => 'Great Dragon Boots', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 22, 'name' => 'Dark Soul Boots', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 23, 'name' => 'Hurricane Boots', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 24, 'name' => 'Red Spirit Boots', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 26, 'name' => 'Adamantine Boots', 'width' => 2, 'height' => 2, 'max_durability' => 70],
                ['index' => 27, 'name' => 'Dark Master Boots', 'width' => 2, 'height' => 2, 'max_durability' => 80],
                ['index' => 28, 'name' => 'Dragon Knight Boots', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 29, 'name' => 'Venom Mist Boots', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 30, 'name' => 'Sylpid Ray Boots', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 31, 'name' => 'Volcano Boots', 'width' => 2, 'height' => 2, 'max_durability' => 85],
                ['index' => 32, 'name' => 'Sunlight Boots', 'width' => 2, 'height' => 2, 'max_durability' => 85],
            ],
            12 => [
                ['index' => 0, 'name' => 'Wings of Elf', 'width' => 3, 'height' => 2, 'max_durability' => 100],
                ['index' => 1, 'name' => 'Wings of Heaven', 'width' => 3, 'height' => 2, 'max_durability' => 100],
                ['index' => 2, 'name' => 'Wings of Satan', 'width' => 3, 'height' => 2, 'max_durability' => 100],
                ['index' => 3, 'name' => 'Wings of Spirits', 'width' => 3, 'height' => 2, 'max_durability' => 150],
                ['index' => 4, 'name' => 'Wings of Soul', 'width' => 3, 'height' => 2, 'max_durability' => 150],
                ['index' => 5, 'name' => 'Wings of Dragon', 'width' => 3, 'height' => 2, 'max_durability' => 150],
                ['index' => 6, 'name' => 'Wings of Darkness', 'width' => 3, 'height' => 2, 'max_durability' => 150],
                ['index' => 7, 'name' => 'Orb of Twisting Slash', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 8, 'name' => 'Healing Orb', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 9, 'name' => 'Greater Defense Orb', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 10, 'name' => 'Greater Damage Orb', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 36, 'name' => 'Wing of Storm', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 37, 'name' => 'Wing of Eternal', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 38, 'name' => 'Wing of Illusion', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 39, 'name' => 'Wing of Ruin', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 40, 'name' => 'Cape of Emperor', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 41, 'name' => 'Wing of Dimension', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 42, 'name' => 'Cloak of Overrule', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 43, 'name' => 'Cloak of Death', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 49, 'name' => 'Cloak of Fighter', 'width' => 3, 'height' => 2, 'max_durability' => 200],
                ['index' => 50, 'name' => 'Cape of Lord', 'width' => 3, 'height' => 2, 'max_durability' => 150],
            ],
            13 => [
                ['index' => 0, 'name' => 'Guardian Angel', 'width' => 1, 'height' => 1, 'max_durability' => 255],
                ['index' => 1, 'name' => 'Imp', 'width' => 1, 'height' => 1, 'max_durability' => 255],
                ['index' => 2, 'name' => 'Horn of Uniria', 'width' => 1, 'height' => 1, 'max_durability' => 255],
                ['index' => 3, 'name' => 'Horn of Dinorant', 'width' => 1, 'height' => 1, 'max_durability' => 255],
                ['index' => 8, 'name' => 'Ring of Ice', 'width' => 1, 'height' => 1, 'max_durability' => 50],
                ['index' => 9, 'name' => 'Ring of Poison', 'width' => 1, 'height' => 1, 'max_durability' => 50],
                ['index' => 10, 'name' => 'Dark Horse', 'width' => 1, 'height' => 1, 'max_durability' => 255],
                ['index' => 11, 'name' => 'Dark Raven', 'width' => 1, 'height' => 1, 'max_durability' => 255],
                ['index' => 12, 'name' => 'Pendant of Lighting', 'width' => 1, 'height' => 1, 'max_durability' => 50],
                ['index' => 13, 'name' => 'Pendant of Fire', 'width' => 1, 'height' => 1, 'max_durability' => 50],
                ['index' => 20, 'name' => 'Wizards Ring', 'width' => 1, 'height' => 1, 'max_durability' => 80],
                ['index' => 37, 'name' => 'Horn of Fenrir', 'width' => 1, 'height' => 1, 'max_durability' => 255],
            ],
            14 => [
                ['index' => 13, 'name' => 'Jewel of Bless', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 14, 'name' => 'Jewel of Soul', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 15, 'name' => 'Jewel of Chaos', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 16, 'name' => 'Jewel of Life', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 22, 'name' => 'Jewel of Creation', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 31, 'name' => 'Jewel of Guardian', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 41, 'name' => 'Jewel of Harmony', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 42, 'name' => 'Lower Refining Stone', 'width' => 1, 'height' => 1, 'max_durability' => 1],
                ['index' => 43, 'name' => 'Higher Refining Stone', 'width' => 1, 'height' => 1, 'max_durability' => 1],
            ],
            15 => [
                ['index' => 0, 'name' => 'Scroll of Poison', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 1, 'name' => 'Scroll of Meteorite', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 2, 'name' => 'Scroll of Lighting', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 3, 'name' => 'Scroll of Fire Ball', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 4, 'name' => 'Scroll of Flame', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 5, 'name' => 'Scroll of Teleport', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 6, 'name' => 'Scroll of Ice', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 7, 'name' => 'Scroll of Twister', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 8, 'name' => 'Scroll of Evil Spirit', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 9, 'name' => 'Scroll of Hellfire', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 10, 'name' => 'Scroll of Power Wave', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 11, 'name' => 'Scroll of Aqua Beam', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 12, 'name' => 'Scroll of Cometfall', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 13, 'name' => 'Scroll of Inferno', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 14, 'name' => 'Scroll of Teleport Ally', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 15, 'name' => 'Scroll of Soul Barrier', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 16, 'name' => 'Scroll of Decay', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 17, 'name' => 'Scroll of Ice Storm', 'width' => 1, 'height' => 2, 'max_durability' => 1],
                ['index' => 18, 'name' => 'Scroll of Nova', 'width' => 1, 'height' => 2, 'max_durability' => 1],
            ],
        ];

        return $catalog[$group] ?? [
            ['index' => 0, 'name' => 'Item (' . $group . ',0)', 'width' => 1, 'height' => 1, 'max_durability' => 255]
        ];
    }

    public static function present(array $item, array $payload, string $raw, int $slot): array
    {
        unset($item['raw']);
        return array_replace($item, ['slot'=>$slot, 'name'=>(string)($payload['title']['name'] ?? 'Item'),
            'title'=>(string)($payload['title']['text'] ?? 'Item'), 'image'=>(string)($payload['image'] ?? ''),
            'category_icon'=>(string)($payload['category_icon'] ?? ''), 'color_class'=>(string)($payload['color_class'] ?? 'normal'),
            'color_hex'=>(string)($payload['color_hex'] ?? '#ffffff'), 'rarity'=>(string)($payload['rarity'] ?? 'normal'),
            'width'=>max(1,(int)($payload['dimensions']['width'] ?? 1)), 'height'=>max(1,(int)($payload['dimensions']['height'] ?? 1)),
            'durability'=>(string)($payload['durability']['label'] ?? ''), 'tooltip_html'=>(string)($payload['html'] ?? ''), 'raw_hex'=>$raw]);
    }
}
