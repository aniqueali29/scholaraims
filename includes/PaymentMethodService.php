<?php
/**
 * Central fee collection payment method definitions.
 */

class PaymentMethodService {
    private const METHODS = [
        'voucher' => [
            'label' => 'Voucher / Deposit Slip',
            'icon' => 'fas fa-receipt',
            'accounting_type' => 'bank',
        ],
        'cash' => [
            'label' => 'Cash',
            'icon' => 'fas fa-money-bill-wave',
            'accounting_type' => 'cash',
        ],
        'bank_transfer' => [
            'label' => 'Bank / Online Transfer',
            'icon' => 'fas fa-university',
            'accounting_type' => 'bank',
        ],
        'online_gateway' => [
            'label' => 'Verified Online Payment',
            'icon' => 'fas fa-bolt',
            'accounting_type' => 'bank',
            'selectable' => false,
        ],
    ];

    private const LEGACY_MAP = [
        'bank' => 'bank_transfer',
        'online' => 'bank_transfer',
        'cheque' => 'bank_transfer',
        'card' => 'bank_transfer',
    ];

    public static function all(): array {
        return array_filter(self::METHODS, static fn(array $method): bool => ($method['selectable'] ?? true) === true);
    }

    public static function normalize(string $method): string {
        $method = strtolower(trim($method));
        $method = preg_replace('/[\s-]+/', '_', $method);
        return self::LEGACY_MAP[$method] ?? $method;
    }

    public static function isAllowed(string $method): bool {
        return isset(self::METHODS[self::normalize($method)]);
    }

    public static function label(string $method): string {
        $method = self::normalize($method);
        return self::METHODS[$method]['label'] ?? ucwords(str_replace('_', ' ', $method));
    }

    public static function isBankMethod(string $method): bool {
        $method = self::normalize($method);
        return (self::METHODS[$method]['accounting_type'] ?? 'cash') === 'bank';
    }
}
