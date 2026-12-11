<?php
declare(strict_types=1);

namespace Majidi\Domain\Payments;

use Majidi\Core\Config;
use RuntimeException;

final class BaleGateway implements PaymentGateway
{
    private string $botToken;
    private string $providerToken;

    public function __construct()
    {
        $this->botToken = (string) Config::get('BALE_BOT_TOKEN', '');
        $this->providerToken = (string) Config::get('BALE_PROVIDER_TOKEN', '');
    }

    public function create(array $order, array $user, array $items): array
    {
        if (!Config::bool('BALE_ENABLED') || $this->botToken === '' || $this->providerToken === '') {
            throw new RuntimeException('پرداخت بله هنوز در محیط عملیاتی فعال نشده است.');
        }
        if (empty($user['bale_chat_id'])) {
            throw new RuntimeException('ابتدا حساب بله خود را از داشبورد به حساب سایت متصل کنید.');
        }
        $prices = array_map(static fn (array $item): array => ['label' => mb_substr((string) $item['product_name'], 0, 32), 'amount' => (int) $item['total_rial']], $items);
        $payload = 'order:' . $order['id'] . ':' . $order['order_number'];
        return $this->call('sendInvoice', [
            'chat_id' => $user['bale_chat_id'],
            'title' => mb_substr('سفارش ' . $order['order_number'], 0, 32),
            'description' => mb_substr('خرید محتوای آموزشی از مدرسه مجازی مجیدی', 0, 255),
            'payload' => $payload,
            'provider_token' => $this->providerToken,
            'prices' => $prices,
        ]);
    }

    public function inquire(string $transactionId): array
    {
        return $this->call('inquireTransaction', ['transaction_id' => $transactionId]);
    }

    public function answerPreCheckout(string $id, bool $ok, ?string $error = null): array
    {
        $params = ['pre_checkout_query_id' => $id, 'ok' => $ok];
        if (!$ok) {
            $params['error_message'] = $error ?: 'امکان تأیید این پرداخت وجود ندارد.';
        }
        return $this->call('answerPreCheckoutQuery', $params);
    }

    public function sendMessage(string $chatId, string $text): array
    {
        return $this->call('sendMessage', ['chat_id' => $chatId, 'text' => $text]);
    }

    private function call(string $method, array $payload): array
    {
        if ($this->botToken === '') {
            throw new RuntimeException('توکن بازوی بله تنظیم نشده است.');
        }
        $handle = curl_init('https://tapi.bale.ai/bot' . rawurlencode($this->botToken) . '/' . $method);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 9,
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('ارتباط امن با سرویس بله برقرار نشد: ' . ($error ?: 'HTTP ' . $status));
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded) || ($decoded['ok'] ?? false) !== true) {
            throw new RuntimeException('سرویس بله درخواست را نپذیرفت.');
        }
        return $decoded;
    }
}

