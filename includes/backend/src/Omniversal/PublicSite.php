<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\PublicSite\Branding;
use WebEngine\Backend\PublicSite\Content;
use WebEngine\Backend\PublicSite\HomeRankings;
use WebEngine\Backend\PublicSite\RankingTicker;

/**
 * Names the public site mechanism's operations.
 *
 * The content service owns the validated public content, the promotional
 * visibility, the navigation and the information page; the branding service
 * owns the color, the uploaded images and the revision lock; the homepage
 * panels own their own grouping. The gateway repeats none of them and never
 * answers for a missing public site mechanism.
 */
final class PublicSite implements PublicSiteInterface
{
    private ?Content $content;
    private ?Branding $branding;
    private ?HomeRankings $rankings;
    private ?RankingTicker $ticker;

    public function __construct(?Content $content = null, ?Branding $branding = null, ?HomeRankings $rankings = null, ?RankingTicker $ticker = null)
    {
        $this->content = $content; $this->branding = $branding;
        $this->rankings = $rankings; $this->ticker = $ticker;
    }

    private function content(): Content
    {
        if ($this->content === null) throw new \LogicException('Public site mechanism is unavailable.');
        return $this->content;
    }

    private function branding(): Branding
    {
        if ($this->branding === null) throw new \LogicException('Public site mechanism is unavailable.');
        return $this->branding;
    }

    private function rankings(): HomeRankings
    {
        if ($this->rankings === null) throw new \LogicException('Public site mechanism is unavailable.');
        return $this->rankings;
    }

    private function ticker(): RankingTicker
    {
        if ($this->ticker === null) throw new \LogicException('Public site mechanism is unavailable.');
        return $this->ticker;
    }

    public function home(string $locale): array
    {
        return (array)$this->content()->read($locale, true);
    }

    public function page(string $locale): array
    {
        return (array)$this->content()->read($locale, false);
    }

    public function information(string $locale, array $classes): array
    {
        return (array)$this->content()->information($locale, $classes);
    }

    public function settings(bool $withCommands = true): array
    {
        return (array)$this->content()->settings($withCommands);
    }

    public function navigation(): array
    {
        $this->content();
        return (array)Content::links();
    }

    public function homeRankings(): array
    {
        return (array)$this->rankings()->read();
    }

    public function leaders(): array
    {
        return (array)$this->ticker()->leaders();
    }

    public function brandingPreview(array $input, array $files): array
    {
        return (array)$this->branding()->prepare($input, $files);
    }

    public function brandingPublish(array $prepared, string $revision): void
    {
        $this->branding()->save($prepared, $revision);
    }
}
