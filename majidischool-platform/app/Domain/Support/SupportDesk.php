<?php
declare(strict_types=1);

namespace Majidi\Domain\Support;

use Majidi\Core\Database;
use RuntimeException;

final class SupportDesk
{
    private const STATUSES = ['open', 'in_progress', 'closed'];

    public function ticketsForUser(int $userId): array
    {
        return Database::all(
            'SELECT t.*, (SELECT COUNT(*) FROM support_messages sm WHERE sm.ticket_id=t.id) AS message_count '
            . 'FROM support_tickets t WHERE t.user_id=? ORDER BY t.updated_at DESC, t.id DESC',
            [$userId]
        );
    }

    public function ticketsForAdmin(string $status = ''): array
    {
        $sql = 'SELECT t.*,u.name AS customer_name,u.email AS customer_email,'
            . '(SELECT COUNT(*) FROM support_messages sm WHERE sm.ticket_id=t.id) AS message_count '
            . 'FROM support_tickets t JOIN users u ON u.id=t.user_id';
        $params = [];
        if (in_array($status, self::STATUSES, true)) {
            $sql .= ' WHERE t.status=?';
            $params[] = $status;
        }
        return Database::all($sql . ' ORDER BY t.updated_at DESC,t.id DESC', $params);
    }

    public function ticketForUser(int $userId, int $ticketId): ?array
    {
        return Database::fetch(
            'SELECT t.*,u.name AS customer_name,u.email AS customer_email FROM support_tickets t '
            . 'JOIN users u ON u.id=t.user_id WHERE t.id=? AND t.user_id=?',
            [$ticketId, $userId]
        );
    }

    public function ticketForAdmin(int $ticketId): ?array
    {
        return Database::fetch(
            'SELECT t.*,u.name AS customer_name,u.email AS customer_email FROM support_tickets t '
            . 'JOIN users u ON u.id=t.user_id WHERE t.id=?',
            [$ticketId]
        );
    }

    public function messages(int $ticketId): array
    {
        return Database::all(
            'SELECT sm.*,u.name,u.role FROM support_messages sm JOIN users u ON u.id=sm.user_id '
            . 'WHERE sm.ticket_id=? ORDER BY sm.id ASC',
            [$ticketId]
        );
    }

    public function createTicket(int $userId, string $subject, string $body): int
    {
        $subject = trim($subject);
        $body = $this->validatedBody($body);
        if ($subject === '' || mb_strlen($subject) > 190) {
            throw new RuntimeException('موضوع تیکت باید بین یک تا ۱۹۰ نویسه باشد.');
        }
        $now = now();
        return Database::transaction(function () use ($userId, $subject, $body, $now): int {
            Database::execute(
                'INSERT INTO support_tickets (user_id,subject,status,priority,created_at,updated_at) VALUES (?,?,?,?,?,?)',
                [$userId, $subject, 'open', 'normal', $now, $now]
            );
            $ticketId = (int) Database::pdo()->lastInsertId();
            Database::execute(
                'INSERT INTO support_messages (ticket_id,user_id,body,created_at) VALUES (?,?,?,?)',
                [$ticketId, $userId, $body, $now]
            );
            return $ticketId;
        });
    }

    public function replyAsUser(int $userId, int $ticketId, string $body): void
    {
        $ticket = $this->ticketForUser($userId, $ticketId);
        if (!$ticket) {
            throw new RuntimeException('تیکت موردنظر پیدا نشد.');
        }
        if ((string) $ticket['status'] === 'closed') {
            throw new RuntimeException('این تیکت بسته شده است. برای پیگیری جدید، تیکت تازه‌ای بسازید.');
        }
        $this->insertReply($ticketId, $userId, $body, 'open');
    }

    public function replyAsAdmin(int $actorId, int $ticketId, string $body): void
    {
        if (!$this->ticketForAdmin($ticketId)) {
            throw new RuntimeException('تیکت موردنظر پیدا نشد.');
        }
        $this->insertReply($ticketId, $actorId, $body, 'in_progress');
    }

    public function setStatus(int $ticketId, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('وضعیت تیکت معتبر نیست.');
        }
        if (!$this->ticketForAdmin($ticketId)) {
            throw new RuntimeException('تیکت موردنظر پیدا نشد.');
        }
        Database::execute('UPDATE support_tickets SET status=?,updated_at=? WHERE id=?', [$status, now(), $ticketId]);
    }

    private function insertReply(int $ticketId, int $userId, string $body, string $status): void
    {
        $body = $this->validatedBody($body);
        $now = now();
        Database::transaction(function () use ($ticketId, $userId, $body, $status, $now): void {
            Database::execute(
                'INSERT INTO support_messages (ticket_id,user_id,body,created_at) VALUES (?,?,?,?)',
                [$ticketId, $userId, $body, $now]
            );
            Database::execute('UPDATE support_tickets SET status=?,updated_at=? WHERE id=?', [$status, $now, $ticketId]);
        });
    }

    private function validatedBody(string $body): string
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw new RuntimeException('متن پیام باید بین یک تا ۵۰۰۰ نویسه باشد.');
        }
        return $body;
    }
}
