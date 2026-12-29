<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Validated runtime mapping helpers shared by public game-data readers. */
final class Schema
{
    public static function mapped(string $constant, string $fallback, array $mapping = []): string
    {
        // An activated draft publishes its reviewed mapping and is the
        // compatibility authority, so its value answers before the discovery
        // inference that used to shadow it. A constant the draft does not map
        // stays with the discovery, exactly as it did before.
        $published=PublishedAuthority::mapping($constant);
        $value=$published??($mapping[$constant]??(defined($constant)?constant($constant):$fallback));
        if(!is_string($value)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value))throw new \DomainException('Invalid game database mapping.');
        return $value;
    }
    /**
     * The reviewed identifier of one mapping constant.
     *
     * An activated draft is the sole compatibility authority, so an identifier
     * it does not review has no answer and the operation stops with a clear
     * refusal instead of addressing a guessed column. A legacy installation
     * keeps its historical fallback, because the profile still decides its
     * identifiers there.
     *
     * @return string
     */
    public static function reviewed(string $constant, string $fallback, array $mapping = []): string
    {
        if (PublishedAuthority::isDraft()) {
            $published = PublishedAuthority::mapping($constant);
            if ($published === null) throw new \DomainException('The activated draft does not review the mapping: ' . $constant);
            return $published;
        }
        return self::mapped($constant, $fallback, $mapping);
    }
    /**
     * The reviewed identifier of one optional mapping constant.
     *
     * An optional column is one the deployment may not have, so the absence
     * of an answer is a legitimate answer and not a refusal. The authority
     * in force decides whether it exists: an activated draft that does not
     * review it does not have it, and a legacy installation keeps its
     * historical answer.
     *
     * The historical fallback belongs to a legacy installation only. An
     * activated draft that does not review a column does not have it, so it
     * never receives a guessed column.
     *
     * @return string|null The identifier, or null when the authority in
     *                     force does not have this column.
     */
    public static function reviewedOptional(string $constant, string $fallback = ''): ?string
    {
        if (PublishedAuthority::isDraft()) return PublishedAuthority::mapping($constant);
        if (!defined($constant)) return $fallback === '' ? null : $fallback;
        $value = constant($constant);
        return is_string($value) && $value !== '' ? $value : null;
    }
    /**
     * The bracketed reviewed identifier of one mapping constant.
     *
     * The identifier is bracketed, so it can never reach the SQL as a
     * guessed column, and the refusal of an unreviewed mapping is kept.
     */
    public static function reviewedId(string $constant, string $fallback, array $mapping = []): string
    {
        return '['.self::reviewed($constant, $fallback, $mapping).']';
    }
    public static function id(string $constant,string $fallback,array $mapping=[]): string
    { return '['.self::mapped($constant,$fallback,$mapping).']'; }
    public static function has(string $constant,array $mapping=[]): bool
    { return array_key_exists($constant,$mapping)||defined($constant); }

    public static function fingerprint(array $web=[]): string
    {
        $identity=[];
        foreach(['server_files','SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_USE_2_DB'] as $key){
            $value=$web[$key]??null;
            if($value===null&&function_exists('config'))$value=\config($key,true);
            $identity[$key]=is_scalar($value)||$value===null?$value:null;
        }
        // The activated draft is the sole compatibility authority, so the
        // schema identity binds to the draft's own decisions and not to the
        // legacy profile selection. The published capabilities and the
        // published item format decide how the data is interpreted, so they
        // take the place of the profile id. A legacy installation keeps the
        // profile id, because the profile is still its authority there.
        if (PublishedAuthority::isDraft()) {
            unset($identity['server_files']);
            $capabilities=PublishedAuthority::capabilities();
            ksort($capabilities); $identity['capabilities']=$capabilities;
            $format=PublishedAuthority::itemFormat();
            if (is_array($format)) ksort($format);
            $identity['item_format']=$format;
        }
        $mapping=[];foreach((get_defined_constants(true)['user']??[]) as $key=>$value)if(preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D',$key))$mapping[$key]=$value;
        ksort($mapping);$identity['mapping']=$mapping;
        $identity['gens_rank_mode']=defined('_GENS_RANK_MODE_')?constant('_GENS_RANK_MODE_'):'ordinal';
        return hash('sha256',json_encode($identity,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
    }

    /** Vendor Gens rank semantics: stored IGCN, thresholded dense SPK, ordinal MUDevs. */
    public static function rankedGens(array $mapping=[]): string
    {
        $table=self::id('_TBL_GENS_','Gens_Rank',$mapping);
        if(self::has('_CLMN_GENS_RANK_',$mapping))return $table;
        $name=self::id('_CLMN_GENS_NAME_','Name',$mapping);$family=self::id('_CLMN_GENS_TYPE_','Family',$mapping);$points=self::id('_CLMN_GENS_POINT_','Contribution',$mapping);
        if(self::mapped('_GENS_RANK_MODE_','ordinal',$mapping)==='spk')return '(SELECT *,CASE WHEN '.$points.'>9999 THEN DENSE_RANK() OVER (PARTITION BY '.$family.' ORDER BY '.$points.' DESC) ELSE 0 END AS [WebEngineGensRank] FROM '.$table.')';
        $index=self::has('_CLMN_GENS_CHARIDX_',$mapping)?','.self::id('_CLMN_GENS_CHARIDX_','CharacterIndex',$mapping).' ASC':'';
        return '(SELECT *,ROW_NUMBER() OVER (PARTITION BY '.$family.' ORDER BY '.$points.' DESC,'.$name.' ASC'.$index.') AS [WebEngineGensRank] FROM '.$table.')';
    }

    /**
     * Pure opt-in Gens read contract v1. No connection resolution or ambient defaults.
     * This is not the core draft projection, activation evidence or authorization.
     *
     * @return array{connection:string,sql:string}
     */
    public static function gensReadPlan(array $contract): array
    {
        $shape = static function(array $value, array $keys): void {
            $actual = array_keys($value); sort($actual); sort($keys);
            if ($actual !== $keys) throw new \DomainException('Incomplete or unsupported Gens read contract fields.');
        };
        $id = static function($value): string {
            if (!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) {
                throw new \DomainException('Invalid Gens read identifier.');
            }
            return '['.$value.']';
        };
        $shape($contract, ['version','scope','connection','layout','source','character','rank']);
        if ($contract['version'] !== 1 || $contract['scope'] !== 'gens_read_only'
            || !in_array($contract['connection'], ['MuOnline','Me_MuOnline'], true)
            || !in_array($contract['layout'], ['joined','inline'], true)
            || !is_array($contract['source']) || !is_array($contract['rank'])) {
            throw new \DomainException('Unsupported Gens read contract.');
        }
        $source = $contract['source'];
        $shape($source, ['schema','table','lookup_key','family','contribution']);
        $table = $id($source['schema']).'.'.$id($source['table']);
        $key = $id($source['lookup_key']);
        $family = $id($source['family']); $points = $id($source['contribution']);
        $rank = $contract['rank']; $mode = $rank['mode'] ?? null;
        if ($mode === 'stored') {
            $shape($rank, ['mode','column']);
            $rankSql = 'S.'.$id($rank['column']);
        } elseif ($mode === 'ordinal') {
            $shape($rank, ['mode','tie_breakers']);
            if (!is_array($rank['tie_breakers']) || !$rank['tie_breakers']
                || array_keys($rank['tie_breakers']) !== range(0, count($rank['tie_breakers']) - 1)) {
                throw new \DomainException('Gens ordinal rank requires ordered tie-breakers.');
            }
            $order = []; foreach ($rank['tie_breakers'] as $column) $order[] = 'S.'.$id($column).' ASC';
            if (count(array_unique($order)) !== count($order)) throw new \DomainException('Duplicate Gens rank tie-breaker.');
            $rankSql = 'ROW_NUMBER() OVER (PARTITION BY S.'.$family.' ORDER BY S.'.$points.' DESC,'.implode(',', $order).')';
        } elseif ($mode === 'dense_threshold') {
            $shape($rank, ['mode','threshold']);
            if (!is_int($rank['threshold']) || $rank['threshold'] < 0 || $rank['threshold'] > 2147483647) {
                throw new \DomainException('Invalid Gens dense-rank threshold.');
            }
            $rankSql = 'CASE WHEN S.'.$points.'>'.$rank['threshold'].' THEN DENSE_RANK() OVER (PARTITION BY S.'.$family.' ORDER BY S.'.$points.' DESC) ELSE 0 END';
        } else {
            throw new \DomainException('Unsupported Gens rank semantics.');
        }
        // Explicit projection avoids collisions with source names and ranks before lookup filtering.
        $ranked = '(SELECT S.'.$key.' AS [member_key],S.'.$family.' AS [family_value],S.'.$points
            .' AS [contribution_value],'.$rankSql.' AS [rank_value] FROM '.$table.' S) G';
        if ($contract['layout'] === 'joined') {
            if (!is_array($contract['character'])) throw new \DomainException('Missing Gens character relationship.');
            $character = $contract['character'];
            $shape($character, ['schema','table','lookup_key','name']);
            $from = $ranked.' INNER JOIN '.$id($character['schema']).'.'.$id($character['table'])
                .' C ON G.[member_key]=C.'.$id($character['lookup_key']);
            $where = 'C.'.$id($character['name']);
        } else {
            if ($contract['character'] !== null) throw new \DomainException('Inline Gens must not declare a joined relationship.');
            $from = $ranked; $where = 'G.[member_key]';
        }
        return ['connection'=>$contract['connection'], 'sql'=>'SELECT G.[family_value] AS Family,G.[rank_value] AS Rank,G.[contribution_value] AS Contribution FROM '.$from.' WHERE '.$where.'=?'];
    }

    /** Read public Gens fields for a character, with an index join where the vendor supports it. */
    public static function gensQuery(array $mapping=[]): string
    {
        $name=self::id('_CLMN_GENS_NAME_','Name',$mapping);$family=self::id('_CLMN_GENS_TYPE_','Family',$mapping);$points=self::id('_CLMN_GENS_POINT_','Contribution',$mapping);
        $rank=self::has('_CLMN_GENS_RANK_',$mapping)?self::id('_CLMN_GENS_RANK_','Rank',$mapping):'[WebEngineGensRank]';
        $characterName=self::id('_CLMN_CHR_NAME_','Name',$mapping);$character=self::id('_TBL_CHR_','Character',$mapping);
        $join=self::has('_CLMN_GENS_CHARIDX_',$mapping)&&self::has('_CLMN_CHR_CHARIDX_',$mapping)
            ?'G.'.self::id('_CLMN_GENS_CHARIDX_','CharacterIndex',$mapping).'=C.'.self::id('_CLMN_CHR_CHARIDX_','CharacterIndex',$mapping)
            :'G.'.$name.'=C.'.$characterName;
        return 'SELECT G.'.$family.' AS Family,G.'.$rank.' AS Rank,G.'.$points.' AS Contribution FROM '.self::rankedGens($mapping).' G INNER JOIN '.$character.' C ON '.$join.' WHERE C.'.$characterName.'=?';
    }
}
