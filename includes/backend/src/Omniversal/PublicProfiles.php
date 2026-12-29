<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the public profile mechanism's operations.
 *
 * The profile class owns the requested name, the reviewed identifiers, the
 * cache fingerprint, the cache lifetime and the cache write; the page owns
 * the presentation of the published fields. The gateway repeats none of them
 * and never answers for a missing profile mechanism.
 */
final class PublicProfiles implements PublicProfilesInterface
{
    private ?\weProfiles $profiles;

    public function __construct(?\weProfiles $profiles = null)
    {
        $this->profiles = $profiles;
    }

    private function profiles(): \weProfiles
    {
        if ($this->profiles === null) throw new \LogicException('Public profile mechanism is unavailable.');
        return $this->profiles;
    }

    /**
     * A fresh copy of the mechanism for one read.
     *
     * The profile class keeps the requested type and name it is about to
     * read, so one read never inherits the subject of another.
     */
    private function pending(): \weProfiles
    {
        return clone $this->profiles();
    }

    public function player(string $name): array
    {
        $profiles = $this->pending();
        // The type first: it states the length the requested name may have.
        $profiles->setType('player');
        $profiles->setRequest($name);
        return (array)$profiles->data();
    }

    public function guild(string $name): array
    {
        $profiles = $this->pending();
        $profiles->setType('guild');
        $profiles->setRequest($name);
        return (array)$profiles->data();
    }
}
