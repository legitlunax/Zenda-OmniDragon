<?php
declare(strict_types=1);

namespace WebEngine\Backend\ControlCenter;

/**
 * Isolated presentation selector for the OmniDragon Control Center shell pilot.
 * Enforces one-route eligibility, fail-closed query validation, and explicit legacy fallback.
 */
final class ShellPilot
{
    /**
     * Source-audited route identifiers eligible for the shell pilot.
     * Must not be expanded without verified route contracts and action audits.
     */
    public const PILOT_ROUTES = [
        'managenews',
    ];

    /**
     * Check whether a module is an audited pilot candidate.
     */
    public static function isPilotRoute(string $module): bool
    {
        return in_array($module, self::PILOT_ROUTES, true);
    }

    /**
     * Determine whether the native sidebar shell is active for a given route and request context.
     *
     * Invariants:
     * 1. 'control_center' always uses the native shell.
     * 2. Unaudited routes NEVER use the pilot shell regardless of input (no global switch).
     * 3. 'shell=legacy' always falls back to the legacy horizontal shell.
     * 4. Candidate routes require explicit opt-in via query ('control_center', 'od', 'pilot') or session.
     * 5. Unknown, malformed or non-string selectors fail closed to the legacy shell.
     */
    public static function active(string $module, array $query = [], array $session = []): bool
    {
        if ($module === 'control_center') {
            return true;
        }

        if (!self::isPilotRoute($module)) {
            return false;
        }

        $shellParam = $query['shell'] ?? null;
        if (is_string($shellParam)) {
            if ($shellParam === 'legacy') {
                return false;
            }
            if (in_array($shellParam, ['control_center', 'od', 'pilot'], true)) {
                return true;
            }
            // Unknown or invalid query selector fails closed to legacy shell.
            return false;
        }

        if (!empty($session['od_shell_pilot'])) {
            return true;
        }

        // Default behavior for candidate route: preserve legacy horizontal shell.
        return false;
    }

    /**
     * Return the CSS class list for the administrative body element.
     */
    public static function bodyClass(string $module, array $query = [], array $session = []): string
    {
        return 'admincp-compact' . (self::active($module, $query, $session) ? ' od-control-center' : '');
    }
}

