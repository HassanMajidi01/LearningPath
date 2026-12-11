<?php
declare(strict_types=1);

use Majidi\Core\Auth;
use Majidi\Core\Security;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return Auth::url($path);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Security::csrfToken()) . '">';
}

function fa_num(int|string|float $value): string
{
    return strtr((string) $value, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
}

function money_rial(int $rial): string
{
    return fa_num(number_format(intdiv($rial, 10))) . ' تومان';
}

function product_has_discount(array $product): bool
{
    $current = max(0, (int) ($product['price_rial'] ?? 0));
    $compare = max(0, (int) ($product['compare_price_rial'] ?? 0));
    return $compare > $current && $current > 0;
}

function product_discount_percent(array $product): int
{
    if (!product_has_discount($product)) {
        return 0;
    }
    return (int) round((1 - ((int) $product['price_rial'] / (int) $product['compare_price_rial'])) * 100);
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['_flash'][] = ['message' => $message, 'type' => $type];
}

function take_flashes(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($items) ? $items : [];
}

function slugify(string $value): string
{
    $value = trim(mb_strtolower($value));
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
    return trim($value, '-') ?: bin2hex(random_bytes(4));
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

