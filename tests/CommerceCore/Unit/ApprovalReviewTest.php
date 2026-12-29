<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Domain\Diagnostics\ApprovalReview;

/**
 * What a persisted approval grants, and what it does not.
 *
 * A deployment keeps several things that read like approvals. This suite
 * pins what each of them actually authorises, so the authorisation model
 * cannot rot into prose. Nothing here opens a database: the review reports
 * the conditions that need a live schema as unknown, because they are
 * unknown until they are measured.
 */
return static function (callable $check, callable $throws): void {
    $root = dirname(__DIR__, 3);
    $layouts = require $root . '/includes/commerce-core/Resources/codec-layouts.php';
    $contracts = require $root . '/includes/commerce-core/Resources/serial-allocators.php';

    $settings = static function (string $profile, array $overrides = []): array {
        return MappingValidator::validate(array_replace(Presets::defaults($profile), $overrides));
    };
    $surface = static function (array $review, string $name): ?array {
        foreach ($review['approvals'] as $approval) {
            if ($approval['surface'] === $name) return $approval;
        }
        return null;
    };
    $condition = static function (array $review, string $id): ?array {
        foreach ($review['conditions'] as $entry) {
            if ($entry['id'] === $id) return $entry;
        }
        return null;
    };

    // --------------------------------------------------------------
    // The write gate is a set of conditions, and one of them is live.
    // --------------------------------------------------------------

    $review = (new ApprovalReview(
        $settings('muemu', ['enabled' => true, 'format_verified' => true, 'format_evidence' => 'A tested vendor layout note.']),
        $contracts,
        $layouts
    ))->review();

    $check($review['verdict']['no_persisted_approval_authorises_a_write_alone'] === true,
        'The review states that no persisted approval authorises a write on its own.');
    $check(in_array('schema.diagnostic', $review['verdict']['write_requires'], true),
        'A live schema diagnostic is one of the conditions of a write.');
    $live = $condition($review, 'schema.diagnostic');
    $check($live !== null && $live['source'] === 'live fact' && $live['state'] === null,
        'The live condition is reported as unknown, because a saved diagnostic is not authorization.');

    $verified = $condition($review, 'format.verified');
    $check($verified !== null && $verified['source'] === 'operator attestation' && $verified['state'] === true,
        'The operator format approval is reported as a condition and as an attestation, not as a fact.');

    // --------------------------------------------------------------
    // The evidence note is documentation, and grants nothing.
    // --------------------------------------------------------------

    $evidence = $surface($review, 'settings.format_evidence');
    $check($evidence !== null && $evidence['grants'] === 'nothing',
        'The format evidence note grants nothing on its own.');
    $check($evidence !== null && $evidence['kind'] === 'operator note',
        'The format evidence note is reported as a note and not as an approval.');
    $check($review['verdict']['evidence_length'] === mb_strlen('A tested vendor layout note.'),
        'The review reports how long the note is, so a thin one is visible.');
    $check($review['verdict']['evidence_minimum_length'] === 20,
        'The review names the minimum length the platform asks for.');

    // --------------------------------------------------------------
    // The flag without the writer is not a write.
    // --------------------------------------------------------------

    $unverified = (new ApprovalReview(
        $settings('muemu', ['enabled' => true, 'format_verified' => false, 'format_evidence' => '']),
        $contracts,
        $layouts
    ))->review();
    $check($condition($unverified, 'format.verified')['state'] === false,
        'A deployment that has not approved its format fails the format condition.');
    $check($unverified['verdict']['no_persisted_approval_authorises_a_write_alone'] === true,
        'Removing the operator approval does not make anything else authorise a write.');

    // --------------------------------------------------------------
    // An extended writer rests on a reviewed layout, not on the note.
    // --------------------------------------------------------------

    $reviewed32 = (new ApprovalReview(
        $settings('custom', ['enabled' => true, 'format_verified' => true, 'format_evidence' => 'A tested 32-byte layout.',
            'codec_layout' => ['id' => 'modern32-serial64-tailff-v1']]),
        $contracts,
        $layouts
    ))->review();
    $check($condition($reviewed32, 'format.writer')['state'] === true,
        'A reviewed layout together with the operator approval gives an extended deployment its writer.');
    $check(strpos($condition($reviewed32, 'format.writer')['detail'], 'modern32-serial64-tailff-v1') !== false,
        'The review names the reviewed layout the writer rests on.');

    $unreviewed32 = (new ApprovalReview(
        $settings('custom', ['enabled' => true, 'format_verified' => true, 'format_evidence' => 'A tested 32-byte layout.',
            'codec_layout' => ['id' => 'mudevs-s21-25byte-v1']]),
        $contracts,
        $layouts
    ))->review();
    $check($condition($unreviewed32, 'format.writer')['state'] === false,
        'An unreviewed layout leaves the extended writer unsupported, whatever the operator approved.');
    $layoutSurface = $surface($unreviewed32, 'Resources/codec-layouts.php');
    $check($layoutSurface !== null && $layoutSurface['state'] === false,
        'The review says the selected layout is not reviewed by the deployment.');

    // --------------------------------------------------------------
    // The serial approval is matched against the live procedure.
    // --------------------------------------------------------------

    $serial = $surface($review, 'Resources/serial-allocators.php');
    $check($serial !== null && $serial['kind'] === 'reviewed source contract',
        'The allocator registry is reported as a reviewed source contract.');
    $check(strpos($serial['matched_against'], 'definition') !== false,
        'The allocator contract is matched against the live procedure definition, not against a name.');
    $check($review['verdict']['reviewed_contracts'] === count($contracts),
        'The review counts the reviewed contracts the deployment actually has.');

    $unsafe = (new ApprovalReview(
        $settings('muemu', ['enabled' => true, 'format_verified' => true, 'format_evidence' => 'A tested vendor layout note.',
            'allow_unreviewed_serial_allocator' => true]),
        $contracts,
        $layouts
    ))->review();
    $check(strpos($unsafe['verdict']['serial_requires'], 'unsafe override') !== false,
        'The unsafe serial override is named in the serial requirement when it is on.');
    $check(strpos($review['verdict']['serial_requires'], 'unsafe override') === false,
        'A deployment without the unsafe override is told it needs a reviewed contract.');

    // --------------------------------------------------------------
    // The records that read like approvals and grant nothing.
    // --------------------------------------------------------------

    $withRecords = (new ApprovalReview(
        $settings('muemu', ['enabled' => true, 'format_verified' => true, 'format_evidence' => 'A tested vendor layout note.']),
        $contracts,
        $layouts,
        [
            ['surface' => 'Resources/serial-allocators-dynamic.php', 'present' => true, 'entries' => 412, 'grants' => 'nothing',
                'detail' => 'Auto-generated allocator contracts from a scan.'],
        ]
    ))->review();
    $check(count($withRecords['inert_records']) === 1,
        'The review reports the records that read like approvals.');
    $check($withRecords['inert_records'][0]['grants'] === 'nothing',
        'A record that reads like an approval is reported as granting nothing.');
    $check($withRecords['inert_records'][0]['entries'] === 412,
        'The review reports how many entries such a record carries, so its size is visible.');

    // --------------------------------------------------------------
    // The review is a statement about the model, not about a deployment.
    // --------------------------------------------------------------

    $check($review['profile'] === 'muemu' && $review['item_bytes'] === 16 && $review['codec'] === 'muemu-16',
        'The review names the format the deployment would run with.');
    $check(count($review['approvals']) === 6,
        'Every persisted approval surface is named, including the ones that grant nothing.');
};
