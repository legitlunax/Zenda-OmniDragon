<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the support mechanism's operations.
 *
 * The ticket class owns the activation, the category, the message limits, the
 * open-ticket quota, the owner scope, the reply rules and the audit log; the
 * gateway repeats none of them and never answers for a missing support
 * mechanism.
 */
final class Support implements SupportInterface
{
    private ?\SupportTickets $tickets;

    public function __construct(?\SupportTickets $tickets = null)
    {
        $this->tickets = $tickets;
    }

    private function tickets(): \SupportTickets
    {
        if ($this->tickets === null) throw new \LogicException('Support mechanism is unavailable.');
        return $this->tickets;
    }

    public function active(): bool
    {
        return (bool)$this->tickets()->isActive();
    }

    public function title(): string
    {
        return (string)$this->tickets()->moduleTitle();
    }

    public function categories(): array
    {
        return (array)$this->tickets()->categories();
    }

    public function open(int $userId, string $account, string $category, string $subject, string $message): int
    {
        return (int)$this->tickets()->createTicket($userId, $account, $category, $subject, $message);
    }

    public function mine(int $userId, string $account, int $limit = 50): array
    {
        return (array)$this->tickets()->getUserTickets($userId, $limit, $account);
    }

    public function ticket(int $id, int $userId, string $account): ?array
    {
        $ticket = $this->tickets()->getTicketById($id, $userId, $account);
        return is_array($ticket) ? $ticket : null;
    }

    public function replies(int $id): array
    {
        return (array)$this->tickets()->getTicketReplies($id);
    }

    public function reply(int $id, int $userId, string $account, string $message): bool
    {
        return (bool)$this->tickets()->addReply($id, $userId, $account, $message, false);
    }

    public function inbox(?string $status = null, int $limit = 300): array
    {
        return (array)$this->tickets()->getAllTickets($status, $limit);
    }

    public function counts(): array
    {
        return (array)$this->tickets()->adminCounts();
    }

    public function status(int $id, string $status): bool
    {
        return (bool)$this->tickets()->setStatus($id, $status);
    }

    public function remove(int $id): bool
    {
        return (bool)$this->tickets()->deleteTicket($id);
    }
}
