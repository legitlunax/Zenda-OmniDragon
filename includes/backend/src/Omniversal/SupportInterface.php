<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Support tickets, replies and the moderation queue; the support mechanism keeps every rule. */
interface SupportInterface
{
    /** Whether the support module accepts tickets. */
    public function active(): bool;
    /** The support module title. */
    public function title(): string;
    /** The categories a ticket may use. */
    public function categories(): array;
    /** Open one ticket; the support mechanism owns the activation, the category, the message limits and the open-ticket quota. */
    public function open(int $userId, string $account, string $category, string $subject, string $message): int;
    /** The tickets of one account. */
    public function mine(int $userId, string $account, int $limit = 50): array;
    /** One ticket of one account; null when the ticket belongs to somebody else. */
    public function ticket(int $id, int $userId, string $account): ?array;
    /** The replies of one ticket. */
    public function replies(int $id): array;
    /** Reply to one ticket; the support mechanism owns the ownership and the open-ticket rules. */
    public function reply(int $id, int $userId, string $account, string $message): bool;
    /** The moderation queue; the administrative authorization stays with the consumer. */
    public function inbox(?string $status = null, int $limit = 300): array;
    /** The moderation counters; the administrative authorization stays with the consumer. */
    public function counts(): array;
    /** Move one ticket to another status; the administrative authorization stays with the consumer. */
    public function status(int $id, string $status): bool;
    /** Delete one ticket with its replies; the administrative authorization stays with the consumer. */
    public function remove(int $id): bool;
}
