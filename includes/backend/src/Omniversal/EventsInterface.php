<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Event schedule, event state and the saved configuration; the event mechanism keeps every rule. */
interface EventsInterface
{
    /** The configured event schedule, including its timezone and activation. */
    public function configuration(): array;
    /** The active event definitions of the schedule. */
    public function definitions(): array;
    /** The running and upcoming occurrences; the calendar owns the timezone and the active window. */
    public function upcoming(int $limit = 0, ?\DateTimeImmutable $at = null): array;
    /** Persist the schedule; the calendar owns the validation and the locked write. */
    public function save(array $input): void;
}
