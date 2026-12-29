<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Prepare the existing homepage schedule; templates retain their own artwork and copy. */
final class HomeEvents
{
    private $calendarFactory;
    private $clock;

    public function __construct(callable $calendarFactory, ?callable $clock = null)
    {
        $this->calendarFactory = $calendarFactory;
        $this->clock = $clock ?? static function (\DateTimeZone $zone): \DateTimeImmutable {
            return new \DateTimeImmutable('now', $zone);
        };
    }

    public function read(): array
    {
        $calendar = ($this->calendarFactory)();
        $config = $calendar->config();
        $pageSize = max(1, (int)($config['homepage_limit'] ?? 6));
        $now = ($this->clock)(new \DateTimeZone($config['timezone'] ?? 'UTC'));
        $events = !empty($config['active']) ? $calendar->upcoming(0, $now) : [];
        return ['config'=>$config, 'page_size'=>$pageSize, 'now'=>$now,
            'events'=>$events, 'active_seconds'=>\EventCalendar::ACTIVE_SECONDS];
    }
}
