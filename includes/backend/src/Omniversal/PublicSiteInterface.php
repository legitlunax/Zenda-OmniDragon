<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** The public site surfaces: content, navigation, pages and branding; the public site mechanism keeps every rule. */
interface PublicSiteInterface
{
    /** The homepage content: the news, the cards, the navigation and the palettes. */
    public function home(string $locale): array;
    /** The content of one module page. */
    public function page(string $locale): array;
    /** The content of the information page. */
    public function information(string $locale, array $classes): array;
    /** The stored public content, for the administration editor. */
    public function settings(bool $withCommands = true): array;
    /** The navigation catalog of the public site. */
    public function navigation(): array;
    /** The ranking panels of the homepage. */
    public function homeRankings(): array;
    /** The leader ticker of the homepage. */
    public function leaders(): array;
    /** Prepare one branding change; nothing is written and no image is published. */
    public function brandingPreview(array $input, array $files): array;
    /** Publish one prepared branding change; the branding service owns the revision lock. */
    public function brandingPublish(array $prepared, string $revision): void;
}
