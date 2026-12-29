<?php
declare(strict_types=1);

namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Http\Exception;

/**
 * Channel-aware capability guard for OmniDragon Family members.
 * A registered member is always active, so there is no state to evaluate: the guard
 * keeps the channel vocabulary authoritative and rejects unknown members or channels.
 */
final class FamilyChannelGuard
{
    public const CHANNELS = [
        'public_web',
        'public_api',
        'admin_html',
        'admin_api',
        'callbacks',
        'jobs',
    ];

    /**
     * Evaluate execution authority for a given channel.
     *
     * Invariants:
     * 1. A registered member is active on every channel; administrative, callback and job channels are never withheld.
     * 2. An unknown channel is rejected instead of silently allowed.
     */
    public static function evaluate(string $channel): array
    {
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new \InvalidArgumentException('Unknown channel: ' . $channel);
        }

        return [
            'allowed' => true,
            'code' => 200,
            'reason' => 'Registered family members are always active on the ' . $channel . ' channel.',
        ];
    }

    /**
     * Enforce channel policy, throwing an HttpException for unknown members or channels.
     */
    public static function guard(Registry $registry, string $moduleId, string $channel): void
    {
        if (!$registry->enabled($moduleId)) {
            throw new Exception(404, 'Backend module not found.');
        }
        $result = self::evaluate($channel);
        if (!$result['allowed']) {
            throw new Exception($result['code'], $result['reason']);
        }
    }
}
