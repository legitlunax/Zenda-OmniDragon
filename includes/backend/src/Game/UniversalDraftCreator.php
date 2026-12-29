<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

use WebEngine\Backend\Database\Universal\DiscoveryEngine;
use WebEngine\Backend\Database\Universal\SemanticMapper;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;

/** Creates data contracts directly from schema evidence and reviewed behavior, without profiles. */
final class UniversalDraftCreator
{
    /**
     * Profile-free easy setup. Only schema-backed features are enabled; item writes stay gated.
     *
     * The commerce mode is a policy of the draft: safe mode keeps every
     * approval required, and unsafe mode is the owner accepting the two
     * approvals the platform refuses to infer. The step prepares the commerce
     * contract the draft needs, so the operator does not have to import it in
     * a second manual step - and in unsafe mode that preparation succeeds
     * without a reviewed serial evidence, because the owner accepted the risk.
     *
     * @param array<string,mixed> $commerce The commerce input: 'mode' (safe or
     *   unsafe), 'settings' (the saved commerce settings) and 'evidence' (the
     *   owner's own statement).
     */
    public function autoConfigure(array $metadata, array $settings, array $content = [], ?array $existing = null, array $overrides = [], array $commerce = []): array
    {
        foreach ($overrides as $key=>$value) if (!is_string($key) || !preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D',$key) || !is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value)) throw new \DomainException('Invalid universal draft mapping override.');
        foreach ($metadata as $logical=>$rows) if (!in_array($logical, ['MuOnline','Me_MuOnline'], true) || !is_array($rows) || count($rows)>100000) throw new \DomainException('Invalid database catalog metadata.');
        $catalog = (new DiscoveryEngine())->fromMetadata($metadata);
        $mapping = (new SemanticMapper())->map($catalog, $overrides);
        $detected = (new \WebEngine\Backend\Database\Universal\CapabilityDetector())->detect($mapping, $catalog);
        // The measurement this step just took is the authority for the layout
        // and the item format of the candidate it prepares. A profile is a
        // description of a family of deployments, not of this one, so the
        // candidate carries what was measured here.
        $measurement = new \WebEngine\Backend\Database\Universal\CapabilityRegistry($detected);
        $flags = $detected['flags'];
        // Schema discovery does not prove application-level mutation/encoding semantics.
        foreach (['legacy_character_mutations','legacy_character_market','legacy_class_change','legacy_inventory_decoder','character_class_change','website_account_identity'] as $key) $flags[$key] = false;
        if ($existing !== null) {
            try {
                $existing = AutoDraftRuntime::validate($existing);
                foreach ($existing['capabilities'] as $key=>$enabled) if (!$enabled || !array_key_exists($key,$detected['flags'])) $flags[$key] = $enabled;
            } catch (\Throwable $e) {
                $existing = null;
            }
        }
        $slots = 0;
        foreach ($mapping['domains']['account_character']['columns'] ?? [] as $role=>$column) if (preg_match('/^(?:idx_)?slot_([0-9]+)$/D',$role,$match) && ($column['status'] ?? '')==='matched') $slots = max($slots,(int)$match[1]);
        $behavior = ['adapter'=>['name'=>'Universal schema configuration', 'commerce_family'=>'unconfigured', 'class_change_inventory'=>'full'],
            'content'=>$content ?: self::neutralContent(), 'capabilities'=>$flags, 'limits'=>['character_slots'=>max(1,$slots)], 'gens_rank_mode'=>'ordinal'];
        if ($existing !== null) {
            $behavior['adapter'] = $existing['adapter'];
            $behavior['content'] = $existing['content'];
            $behavior['limits'] = array_replace($existing['limits'], $behavior['limits']);
            $behavior['gens_rank_mode'] = $existing['gens_rank_mode'];
        }
        $result = $this->create($metadata,$settings,$behavior,$overrides);
        if ($result['complete']) {
            // The mode is a policy of the draft, so it is stated on the draft
            // itself and travels with it into the active contract.
            $mode=\WebEngine\Backend\Omniversal\Commerce\CommerceMode::normalize((string)($commerce['mode']??\WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE));
            $result['contract'][\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY]=[
                'mode'=>$mode,'evidence'=>trim((string)($commerce['evidence']??''))];
            // The reviewed commerce contract is carried only when the replacement
            // draft still accepts it. A replacement that cannot keep it is not
            // offered for staging: nothing is staged and the reason is reported.
            [$carried,$carryError]=CommerceGatewayFactory::tryCarryExtension($result['contract'],[$existing],$settings);
            if ($carryError!==null) {
                $result['complete']=false;
                $result['contract']=null;
                $result['errors'][]=$carryError;
            } else {
                $result['contract']=$carried;
                // The step that discovers the mappings also prepares the
                // commerce contract, so the operator does not have to import it
                // in a second manual step. In unsafe mode the preparation
                // succeeds without a reviewed serial evidence, because the owner
                // accepted that risk.
                //
                // A contract carried from the replaced draft is the reviewed one,
                // and it is re-bound to what this deployment measures: the
                // review and the approvals travel with it, the geometry does not
                // stay behind in the layout the previous contract described.
                $carriedCommerce=is_array($result['contract']['commerce']??null)?$result['contract']['commerce']:null;
                if ($carriedCommerce!==null) {
                    try {
                        $result['contract']['commerce']=\WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft(
                            $result['contract'],$carriedCommerce,$settings,false,$measurement);
                    } catch (\DomainException $error) {
                        $result['warnings'][]='The carried commerce contract was kept exactly as reviewed: '.$error->getMessage();
                    }
                } else {
                    $candidate=$commerce['settings']??null;
                    if (is_array($candidate)&&$candidate!==[]) {
                        try {
                            $result['contract']['commerce']=\WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft(
                                $result['contract'],$candidate,$settings,false,$measurement);
                        } catch (\DomainException $error) {
                            $result['warnings'][]='The commerce contract of this draft could not be prepared: '.$error->getMessage();
                        }
                    } else {
                        try {
                            $template = \WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::template($result['contract'], [], $measurement);
                            $result['contract']['commerce'] = \WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft(
                                $result['contract'], $template, $settings, false, $measurement);
                        } catch (\Throwable $e) {}
                    }
                }
                // The owner's business switches are stated on the draft the
                // same way the mode is, so a draft created here arrives ready
                // to serve commerce instead of arriving closed. They are applied
                // last, because the prepared contract is the candidate's.
                if ((array_key_exists('enabled',$commerce) || array_key_exists('subsystems',$commerce)) && is_array($result['contract']['commerce']??null)) {
                    $result['contract']['commerce']['enabled']=(bool)($commerce['enabled']??false);
                    $result['contract']['commerce']['subsystems']=array_replace(
                        ['storage'=>false,'economy'=>false,'recipes'=>false],
                        array_filter((array)($commerce['subsystems']??[]),static function($value):bool{return $value===true;})
                    );
                }
            }
        }
        $result['warnings'][] = 'Password encoding is retained from Connection Settings. SQL metadata cannot identify the game password algorithm.';
        if (($result['contract'][\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY]['mode']??null)===\WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE) {
            $result['warnings'][]='Unsafe mode: the item format and the item serial allocator are accepted on your statement instead of being proven. Every other check still applies, and the draft is activated explicitly.';
        } else {
            $result['warnings'][] = 'Item codecs, serial allocation and mutation behavior are not auto-approved. Review Commerce Core before enabling item operations.';
        }
        if (!$content && $existing === null) $result['warnings'][] = 'No existing display content was available. The class vocabulary publishes the standard English class names and their avatars; map labels stay neutral until they are customized. No class base stats or game rules were inferred.';
        $result['capabilities'] = $flags;
        $result['character_slots'] = $behavior['limits']['character_slots'];
        $result['active_changed'] = false;
        return $result;
    }
    /** Display-only fallback for fresh installations; never assigns guessed class base stats. */
    private static function neutralContent(): array
    {
        $classes = []; $maps = [];
        // The class vocabulary owns the published name of a class code, so a
        // fresh installation never publishes a numeric placeholder where the
        // game has a class name. A code outside the vocabulary keeps its own
        // neutral label, and no entry ever receives base statistics.
        foreach(CharacterClasses::catalog() as $code=>$entry) {
            $classes[(int)$code] = [$entry[0],$entry[1],$entry[2],'class_group'=>$entry[3]];
        }
        for ($id=0;$id<256;++$id) if(!isset($classes[$id])) $classes[$id] = ['Class '.$id,'C'.$id,'dw.jpg','class_group'=>$id];
        for ($id=0;$id<1024;++$id) $maps[$id] = 'Map '.$id;
        return ['character_class'=>$classes, 'rankings_classgroup_filter'=>[], 'character_cmd'=>[],
            'gens_ranks'=>[], 'gens_ranks_leadership'=>[], 'map_list'=>$maps,
            'pk_level'=>[0=>'Status 0',1=>'Status 1',2=>'Status 2',3=>'Status 3',4=>'Status 4',5=>'Status 5',6=>'Status 6']];
    }
    public function create(array $metadata, array $settings, array $behavior, array $overrides = []): array
    {
        foreach ($overrides as $key=>$value) {
            if (!is_string($key) || !preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D', $key) || !is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) throw new \DomainException('Invalid universal draft mapping override.');
        }
        // These sections describe game behavior, not SQL structure. Never inherit a vendor guess.
        foreach (['adapter','content','capabilities','limits'] as $key) if (!is_array($behavior[$key] ?? null)) throw new \DomainException('Review and supply universal draft '.$key.'.');
        if (!in_array($behavior['gens_rank_mode'] ?? null, ['ordinal','spk'], true)) throw new \DomainException('Choose explicit Gens ranking semantics.');
        foreach ($metadata as $logical=>$rows) {
            if (!in_array($logical, ['MuOnline','Me_MuOnline'], true)) throw new \DomainException('Unsupported discovery connection.');
            if (!is_array($rows) || count($rows) > 100000) throw new \DomainException('Invalid database catalog metadata.');
        }
        $catalog = (new DiscoveryEngine())->fromMetadata($metadata);
        $mapping = (new SemanticMapper())->map($catalog, $overrides);
        $groups = []; $mappings = []; $errors = [];
        $specifications = SemanticMapper::domainSpecifications();
        foreach ($specifications as $domain=>$spec) {
            $resolved = $mapping['domains'][$domain] ?? [];
            if (($resolved['status'] ?? '') !== 'matched' || empty($spec['constant'])) {
                if (!empty($spec['required'])) $errors[] = 'Required domain needs review: '.$domain;
                continue;
            }
            $tableKey = $spec['constant'];
            $connection = $resolved['connection'];
            if (!in_array($connection, ['MuOnline','Me_MuOnline'], true)) { $errors[] = 'Unsupported connection: '.$domain; continue; }
            $columns = [];
            foreach ($resolved['columns'] as $role=>$column) {
                $key = $column['constant'] ?? null;
                if (empty($key)) continue;
                if (($column['status'] ?? '') !== 'matched') {
                    if (!empty($spec['columns'][$role]['required'])) $errors[] = 'Required column needs review: '.$domain.'.'.$role;
                    continue;
                }
                $columns[$key] = ['label'=>$column['label'] ?? $role];
                $mappings[$key] = $column['column'];
            }
            $mappings[$tableKey] = $resolved['table'];
            $groups[$tableKey] = ['label'=>$spec['label'], 'connection'=>$connection, 'table'=>['key'=>$tableKey], 'columns'=>$columns];
        }
        // The warehouse containers have no runtime constant, so the shared
        // vocabulary cannot name them. The draft names them explicitly, and
        // the discovery measured them, so the creator can state the
        // identifiers the operator reviews before activation. A container the
        // discovery did not match completely is not named at all and keeps the
        // discovery, and a named container never mixes a reviewed column with
        // an inferred one. The translation is shared with the profile
        // migration, so both creation paths state the same containers.
        $translation = StorageContractTranslation::fromDomains($mapping['domains'], $overrides);
        $warnings = $translation['warnings'];
        $errors = array_merge($errors, $translation['errors']);
        $mappings = array_merge($mappings, $translation['mappings']);
        $groups = array_merge($groups, $translation['groups']);
        // A requested correction must resolve exactly; unmatched overrides must not disappear silently.
        foreach ($overrides as $key=>$value) if (($mappings[$key] ?? null) !== $value) $errors[] = 'Unresolved explicit mapping: '.$key;
        $adapter = $behavior['adapter'];
        $adapter['capabilities'] = $behavior['capabilities'];
        $adapter['validate_password_storage'] = true;
        $contract = ['version'=>1, 'target'=>AutoDraftRuntime::target($settings), 'mappings'=>$mappings,
            'catalog'=>$groups, 'adapter'=>$adapter, 'content'=>$behavior['content'],
            'capabilities'=>$behavior['capabilities'], 'limits'=>$behavior['limits'],
            'gens_rank_mode'=>$behavior['gens_rank_mode'], 'provenance'=>['source'=>'universal-discovery']];
        if ($translation['declaration'] !== null) $contract['storage'] = $translation['declaration'];
        try { AutoDraftRuntime::validate($contract); }
        catch (\DomainException $error) { $errors[] = $error->getMessage(); }
        return ['complete'=>!$errors, 'contract'=>!$errors ? $contract : null, 'errors'=>array_values(array_unique($errors)),
            'domains'=>$mapping['domains'], 'warnings'=>array_merge($mapping['warnings'] ?? [], $warnings,
                ['Game behavior, content, capabilities, limits and item codecs require explicit review. Detection never activates a contract.',
                'Detected storage containers are named by catalog key in the draft. Review the reviewed identifiers before activation.'])];
    }
}
