<?php
declare(strict_types=1);

namespace WebEngine\Backend\Database\Universal\Commerce\Diagnostics;

use WebEngine\Backend\Commerce\Config\Settings;

/**
 * What the persisted approvals of a deployment actually authorise.
 *
 * A deployment keeps several things that read like approvals: a format flag,
 * a note that describes it, a procedure name, a registry of reviewed
 * allocator contracts, a record of detected profiles, and a historical
 * generated registry. Some of them grant something. Most grant nothing, and
 * none of them grants a write on its own.
 *
 * This review names every persisted surface, what it grants, and what it is
 * matched against, so an operator does not have to infer it from prose. It
 * reads no database and writes nothing: the conditions that need a live
 * schema are reported as unknown, because they are unknown until they are
 * measured against the database that is actually there.
 */
final class ApprovalReview
{
    private array $settings;
    private array $serialContracts;
    private array $codecLayouts;
    private array $inertRecords;

    /**
     * @param array<string,mixed> $settings the validated adapter settings
     * @param array<string,array> $serialContracts the reviewed allocator registry
     * @param array<string,array> $codecLayouts the reviewed codec layouts
     * @param array<int,array<string,mixed>> $inertRecords records that read like
   *   approvals and are known to grant nothing
     */
    public function __construct(
        array $settings,
        array $serialContracts = [],
        array $codecLayouts = [],
        array $inertRecords = []
    ) {
        $this->settings = $settings;
        $this->serialContracts = $serialContracts;
        $this->codecLayouts = $codecLayouts;
        $this->inertRecords = $inertRecords;
    }

    /**
     * The review of every persisted approval surface.
     *
     * @return array<string,mixed>
     */
    public function review(): array
    {
        $formatVerified = ($this->settings['format_verified'] ?? false) === true;
        $evidence = trim((string)($this->settings['format_evidence'] ?? ''));
        $writer = !empty($this->settings['capabilities']['write_supported']);
        $layoutId = (string)($this->settings['codec_layout']['id'] ?? '');
        $layout = is_array($this->codecLayouts[$layoutId] ?? null) ? $this->codecLayouts[$layoutId] : null;
        $layoutReviewed = $layout !== null && !empty($layout['verified_by_deployment']);
        $unsafeOverride = !empty($this->settings['allow_unreviewed_serial_allocator']);
        $serial = is_array($this->settings['serial'] ?? null) ? $this->settings['serial'] : [];

        $conditions = [
            [
                'id' => 'settings.enabled',
                'source' => 'operator setting',
                'state' => (bool)($this->settings['enabled'] ?? false),
                'detail' => 'Commerce Core has to be switched on.',
            ],
            [
                'id' => 'schema.diagnostic',
                'source' => 'live fact',
                'state' => null,
                'detail' => 'A fresh schema diagnostic on this session. A saved diagnostic is not authorization, and this review does not measure it.',
            ],
            [
                'id' => 'format.verified',
                'source' => 'operator attestation',
                'state' => $formatVerified,
                'detail' => 'The configured binary codec requires explicit deployment verification.',
            ],
            [
                'id' => 'format.writer',
                'source' => 'reviewed contract',
                'state' => $writer,
                'detail' => $this->writerBasis($layoutId, $layoutReviewed, $writer),
            ],
        ];

        $approvals = [
            [
                'surface' => 'settings.format_verified',
                'kind' => 'operator attestation',
                'grants' => 'the format.verified condition of the write gate',
                'matched_against' => 'nothing the platform can measure',
                'state' => $formatVerified,
                'detail' => 'The flag is one condition of several. It cannot stand alone: the gate also needs a fresh schema diagnostic and a supported writer.',
            ],
            [
                'surface' => 'settings.format_evidence',
                'kind' => 'operator note',
                'grants' => 'nothing',
                'matched_against' => 'the length of the note, and nothing else',
                'state' => $evidence !== '',
                'detail' => 'The note records what the operator approved. It is checked for length when the approval is saved, and it authorises nothing on its own.',
            ],
            [
                'surface' => 'settings.allow_unreviewed_serial_allocator',
                'kind' => 'operator attestation',
                'grants' => 'serial allocation without a reviewed allocator contract',
                'matched_against' => 'nothing the platform can measure',
                'state' => $unsafeOverride,
                'detail' => 'This is the explicit unsafe override. It exists so an operator can proceed with an allocator nobody has reviewed.',
            ],
            [
                'surface' => 'settings.serial',
                'kind' => 'operator setting',
                'grants' => 'nothing',
                'matched_against' => 'the reviewed allocator registry, by procedure definition hash',
                'state' => true,
                'detail' => 'The configured procedure, width and result column select what to call. The contract is what authorises it.',
            ],
            [
                'surface' => 'Resources/serial-allocators.php',
                'kind' => 'reviewed source contract',
                'grants' => 'serial allocation, when the live procedure definition hash matches',
                'matched_against' => 'the exact definition of the live procedure',
                'state' => count($this->serialContracts) > 0,
                'detail' => 'Every entry is keyed by the SHA-256 of one exact procedure definition. A procedure that changed no longer matches, and allocation stops.',
            ],
            [
                'surface' => 'Resources/codec-layouts.php',
                'kind' => 'reviewed source contract',
                'grants' => $layoutReviewed ? 'the extended writer for the selected layout' : 'nothing for this deployment',
                'matched_against' => 'nothing the platform can measure',
                'state' => $layoutReviewed,
                'detail' => $layoutId === ''
                    ? 'No layout is selected, so this deployment does not rest on one.'
                    : 'The selected layout is ' . ($layoutReviewed ? 'reviewed by the deployment.' : 'not reviewed by the deployment, so the writer stays unsupported.'),
            ],
        ];

        return [
            'profile' => (string)($this->settings['profile'] ?? ''),
            'item_bytes' => (int)($this->settings['item_bytes'] ?? 0),
            'codec' => (string)($this->settings['codec'] ?? ''),
            'conditions' => $conditions,
            'approvals' => $approvals,
            'inert_records' => array_values($this->inertRecords),
            'verdict' => [
                'write_requires' => array_column($conditions, 'id'),
                'no_persisted_approval_authorises_a_write_alone' => true,
                'serial_requires' => $unsafeOverride
                    ? 'The live procedure definition hash to match a reviewed contract, or the explicit unsafe override, which is currently on.'
                    : 'The live procedure definition hash to match a reviewed contract.',
                'reviewed_contracts' => count($this->serialContracts),
                'evidence_minimum_length' => Settings::MINIMUM_FORMAT_EVIDENCE,
                'evidence_length' => mb_strlen($evidence),
            ],
        ];
    }

    /**
     * What the writer of this deployment rests on.
     */
    private function writerBasis(string $layoutId, bool $layoutReviewed, bool $writer): string
    {
        if (!$writer) {
            return 'This deployment has no supported writer, so the gate cannot be satisfied.';
        }
        if ($layoutId === '') {
            return 'The writer rests on the emulator preset for this profile and codec.';
        }
        return $layoutReviewed
            ? 'The writer rests on the reviewed layout ' . $layoutId . ' and on the operator format approval.'
            : 'The writer rests on the operator format approval alone, because the selected layout is not reviewed.';
    }

    /**
     * The records on disk that read like approvals and grant nothing.
     *
     * The historical generated registry is a reference, not a trust
     * boundary, and a deployment's profile record describes a scan. Neither
     * is read by a Commerce Core write path.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function inertRecords(string $root): array
    {
        $records = [];
        $generated = rtrim(str_replace('\\', '/', $root), '/') . '/includes/commerce-core/Resources/serial-allocators-dynamic.php';
        if (is_file($generated)) {
            $records[] = [
                'surface' => 'Resources/serial-allocators-dynamic.php',
                'present' => true,
                'entries' => null,
                'grants' => 'nothing',
                'detail' => 'Historical generated allocator file is present. Its PHP is not executed or counted; presence grants no approval.',
            ];
        }
        $profile = rtrim(str_replace('\\', '/', $root), '/') . '/includes/config/server-mode-profiles.json';
        if (is_file($profile)) {
            $raw = json_decode((string)file_get_contents($profile), true);
            $profiles = is_array($raw['profiles'] ?? null) ? $raw['profiles'] : [];
            $verified = 0;
            foreach ($profiles as $entry) {
                if (is_array($entry) && ($entry['detection_status'] ?? '') === 'Verified') ++$verified;
            }
            $records[] = [
                'surface' => 'includes/config/server-mode-profiles.json',
                'present' => true,
                'entries' => count($profiles),
                'marked_verified' => $verified,
                'grants' => 'nothing',
                'detail' => 'A profile record describes a scan and presents the deployment as verified. No Commerce Core write path reads it.',
            ];
        }
        return $records;
    }
}
