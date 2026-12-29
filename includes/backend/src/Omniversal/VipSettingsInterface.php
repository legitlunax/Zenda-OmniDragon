<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Mapping configuration only; never grants permission or moves existing memberships. */
interface VipSettingsInterface
{
    public function snapshot(): array;
    public function replace(array $mapping, string $revision): array;
}