<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

use WebEngine\Backend\Database\Universal\CapabilityRegistry;

// The published constants have one reader. This file is also required directly
// by legacy classes that never register the backend autoloader, so the reader
// is loaded explicitly instead of through the autoloader.
require_once __DIR__.'/PublishedAuthority.php';

/** Native and dynamically discovered capabilities of the active game database schema. */
final class Features
{
    /**
     * Whether the published capability and limit constants are the sole authority.
     *
     * The activated draft publishes them together with this marker. A legacy
     * server profile publishes the same constants without it, and keeps the
     * discovery registry and legacy defaults.
     */
    private static function authoritative(): bool
    {
        return PublishedAuthority::isDraft();
    }
    /**
     * Whether the published capability and limit constants come from an
     * activated draft.
     *
     * An activated draft is the sole compatibility authority. A legacy server
     * profile publishes the same constants without the marker and keeps the
     * discovery registry and the legacy defaults. A consumer that owns a
     * decision the draft also owns uses this to tell the two authorities
     * apart instead of resolving them with an unconditional fallback.
     */
    public static function draftAuthority(): bool
    {
        return self::authoritative();
    }
    public static function supports(string $feature,bool $default=true): bool
    {
        $capabilities=PublishedAuthority::capabilities();
        if(self::authoritative()){
            // The activated draft is the sole authority: a capability it does not
            // declare is not supported, and no discovery registry may override a
            // declared value in either direction.
            if(!array_key_exists($feature,$capabilities))return false;
            return $capabilities[$feature]===true;
        }
        if(array_key_exists($feature,$capabilities)&&$capabilities[$feature]===false){
            return false;
        }
        if(class_exists(CapabilityRegistry::class,false)){
            $registry=CapabilityRegistry::active();
            if($registry!==null&&$registry->hasFlag($feature)){
                return $registry->supports($feature,$default);
            }
        }
        return ($capabilities[$feature]??$default)===true;
    }
    public static function limit(string $feature):?int
    {
        $limits=PublishedAuthority::limits();
        $value=$limits[$feature]??null;
        if(is_int($value)&&$value>0)return $value;
        // The draft owns the published limits; no global count may replace one.
        if(self::authoritative())return null;
        if($feature==='character_slots'&&class_exists(CapabilityRegistry::class,false)&&CapabilityRegistry::active()!==null){
            return CapabilityRegistry::active()->characterSlotsCount();
        }
        return null;
    }
}
