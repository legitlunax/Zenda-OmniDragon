<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Read public ranking leaders; individual source outages preserve the other ticker entries. */
final class RankingTicker
{
    private $configurationReader;
    private $rankingsFactory;
    private $honorFactory;
    private $honorVisible;

    public function __construct(callable $configurationReader, callable $rankingsFactory, callable $honorFactory, ?callable $honorVisible=null)
    {
        $this->configurationReader = $configurationReader;
        $this->rankingsFactory = $rankingsFactory;
        $this->honorFactory = $honorFactory;
        $this->honorVisible = $honorVisible??static function():bool{return true;};
    }

    public function leaders(): array
    {
        $configuration = null;
        $leaders = [];
        try {
            $configuration = ($this->configurationReader)();
            $leaders = !empty($configuration['active']) ? ($this->rankingsFactory)()->tickerLeaders() : [];
        } catch (\Throwable $error) {
            // Retain the original optional ticker failure behavior.
        }
        try {
            if (!empty($configuration['active'])&&($this->honorVisible)()) {
                $honor = ($this->honorFactory)()->entries();
                if (isset($honor[0])) {
                    $names = array_column($honor[0]['characters'], 'name');
                    $leaders[] = ['title' => 'Hall of Honor', 'slug' => 'hall-of-honor',
                        'name' => $names ? implode(' · ', $names) : 'Honored supporter',
                        'guild' => false, 'fame' => false, 'honor' => true];
                }
            }
        } catch (\Throwable $error) {
            // Honor exposes only public character names; keep the other rankings if unavailable.
        }
        return $leaders;
    }
}
