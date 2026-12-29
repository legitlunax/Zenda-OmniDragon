<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** The public player and guild profile caches; the profile mechanism keeps every rule. */
interface PublicProfilesInterface
{
    /** The public profile of one character; the profile mechanism owns the fingerprint, the shape and the cache write. */
    public function player(string $name): array;
    /** The public profile of one guild; the profile mechanism owns the fingerprint, the shape and the cache write. */
    public function guild(string $name): array;
}
