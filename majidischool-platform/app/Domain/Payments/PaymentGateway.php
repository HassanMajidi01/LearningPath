<?php
declare(strict_types=1);

namespace Majidi\Domain\Payments;

interface PaymentGateway
{
    public function create(array $order, array $user, array $items): array;
    public function inquire(string $transactionId): array;
}

