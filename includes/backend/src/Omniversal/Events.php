<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the event mechanism's operations.
 *
 * The calendar owns the timezone, the active window, the schedule validation
 * and the locked write of the configuration file. The gateway repeats none
 * of them and never answers for a missing calendar.
 */
final class Events implements EventsInterface
{
    private ?\EventCalendar $calendar;

    public function __construct(?\EventCalendar $calendar = null)
    {
        $this->calendar = $calendar;
    }

    private function calendar(): \EventCalendar
    {
        if ($this->calendar === null) throw new \LogicException('Event mechanism is unavailable.');
        return $this->calendar;
    }

    public function configuration(): array
    {
        return (array)$this->calendar()->config();
    }

    public function definitions(): array
    {
        return (array)$this->calendar()->events();
    }

    public function upcoming(int $limit = 0, ?\DateTimeImmutable $at = null): array
    {
        return (array)$this->calendar()->upcoming($limit, $at);
    }

    public function save(array $input): void
    {
        $this->calendar()->save($input);
    }
}
