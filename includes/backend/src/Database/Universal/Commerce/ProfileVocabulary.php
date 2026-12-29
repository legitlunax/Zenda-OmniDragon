<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

/**
 * Authoritative Commerce Core profile vocabulary.
 *
 * "Profile" is overloaded across Commerce Core: the emulator adapter, the item
 * text parser and the AdminCP selector each carried their own hardcoded list, and
 * the lists disagreed. They are declared once here, keeping the distinctions
 * explicit rather than silently merging sets that are not interchangeable.
 */
final class ProfileVocabulary
{
    /** Emulator adapters selectable for Commerce Core settings. */
    public const EMULATORS = ['kayito97k', 'muemu', 'mudevs', 'spkmobile', 'custom'];

    /** Item.txt / Item.xml column layouts accepted by the catalog parsers. */
    public const PARSER_PROFILES = ['kayito97k', 'classic97d', 'muemu', 'mudevs', 'spkmobile', 'spk', 'custom'];

    /** Emulator profile id => adapter implementation. */
    public const ADAPTER_CLASSES = [
        'kayito97k' => \WebEngine\Backend\Database\Universal\Commerce\Profiles\Kayito97k\Kayito97kAdapter::class,
        'muemu' => \WebEngine\Backend\Database\Universal\Commerce\Profiles\MuEmu\MuEmuAdapter::class,
        'mudevs' => \WebEngine\Backend\Database\Universal\Commerce\Profiles\MuDevs\MuDevsAdapter::class,
        'spkmobile' => \WebEngine\Backend\Database\Universal\Commerce\Profiles\SpkMobile\SpkMobileAdapter::class,
        'custom' => \WebEngine\Backend\Database\Universal\Commerce\Profiles\Custom\CustomMssqlAdapter::class,
    ];

    /**
     * Server Mode adapter family => the Commerce Core emulator that encodes for it.
     *
     * Server Mode and Commerce Core were configured independently, so the same
     * physical server could be declared as one thing in one screen and another
     * in the other. Families with no Commerce Core equivalent map to null and
     * must stay explicitly unresolved rather than borrow another emulator's
     * item encoding.
     */
    public const SERVER_FAMILY_COMMERCE = [
        'xteam' => 'muemu',
        'spk' => 'spkmobile',
        'mudevs-s21' => 'mudevs',
        'kayito97k' => 'kayito97k',
        'custom' => 'custom',
        'igcn' => null,
        'igcn-s21' => null,
    ];

    /** @return array<string, string> */
    public static function emulatorLabels(): array
    {
        return [
            'kayito97k' => 'Kayito 0.97k',
            'muemu' => 'MuEMU',
            'mudevs' => 'MUDevs',
            'spkmobile' => 'SPK Mobile (MSSQL)',
            'custom' => 'Custom MSSQL',
        ];
    }

    /**
     * Parser selector options for AdminCP. Labels are presentation only; the keys
     * are exactly PARSER_PROFILES, so the UI cannot drift from the parser again.
     *
     * @return array<string, string>
     */
    public static function parserLabels(): array
    {
        return [
            'kayito97k' => 'Kayito / Classic 0.97k',
            'classic97d' => 'Compact 0.97d',
            'muemu' => 'MuEMU',
            'mudevs' => 'MUDevs XML / Season 6+',
            'spkmobile' => 'SPK Mobile',
            'spk' => 'SPK',
            'custom' => 'Custom Mapping',
        ];
    }

    public static function isEmulator(string $id): bool
    {
        return in_array($id, self::EMULATORS, true);
    }

    public static function isParserProfile(string $id): bool
    {
        return in_array($id, self::PARSER_PROFILES, true);
    }

    /** Commerce Core emulator that encodes items for a Server Mode family. */
    public static function commerceForServerFamily(string $family): ?string
    {
        $family = strtolower(trim($family));
        return array_key_exists($family, self::SERVER_FAMILY_COMMERCE)
            ? self::SERVER_FAMILY_COMMERCE[$family]
            : null;
    }

    /** Server Mode family a Commerce Core emulator belongs to, when unambiguous. */
    public static function serverFamilyForCommerce(string $profile): ?string
    {
        $family = array_search($profile, self::SERVER_FAMILY_COMMERCE, true);
        return is_string($family) ? $family : null;
    }

    /**
     * Compare the active Server Mode family with the configured Commerce Core profile.
     *
     * A disagreement is the dangerous case: Commerce Core would encode items with
     * another emulator's layout. Reported rather than corrected, so an existing
     * installation is never silently re-pointed at a different codec.
     *
     * @return array{compatible: bool, family: string, expected: string|null, actual: string, status: string, detail: string}
     */
    public static function compatibility(string $family, string $commerceProfile): array
    {
        $family = strtolower(trim($family));
        $actual = strtolower(trim($commerceProfile));
        $expected = self::commerceForServerFamily($family);

        if ($expected === null) {
            return [
                'compatible' => false,
                'family' => $family,
                'expected' => null,
                'actual' => $actual,
                'status' => 'unsupported',
                'detail' => 'Server Mode "' . ($family === '' ? '(unset)' : $family) . '" has no Commerce Core equivalent. '
                    . 'Keep Commerce item encoding disabled until a reviewed adapter exists.',
            ];
        }
        if (!self::isEmulator($actual)) {
            return [
                'compatible' => false, 'family' => $family, 'expected' => $expected, 'actual' => $actual,
                'status' => 'invalid',
                'detail' => 'Commerce Core profile "' . $actual . '" is not a supported emulator preset.',
            ];
        }
        if ($expected === $actual) {
            // Kayito additionally requires a GUID-backed account identity, not only matching mappings.
            $detail = $actual === 'kayito97k'
                ? 'Server Mode and Commerce Core both target Kayito 0.97k. Its GUID account identity and 10-byte items must stay verified.'
                : 'Server Mode and Commerce Core declare the same emulator.';
            return [
                'compatible' => true, 'family' => $family, 'expected' => $expected, 'actual' => $actual,
                'status' => 'matched', 'detail' => $detail,
            ];
        }
        return [
            'compatible' => false, 'family' => $family, 'expected' => $expected, 'actual' => $actual,
            'status' => 'mismatch',
            'detail' => 'Server Mode "' . $family . '" expects the "' . $expected . '" Commerce Core preset, but "'
                . $actual . '" is configured. Items would be encoded with the wrong layout. '
                . 'Set the Commerce Core profile to "' . $expected . '" before writing items.',
        ];
    }
}
