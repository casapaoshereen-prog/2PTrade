<?php
/**
 * Pure order/inventory business rules.
 * No PDO, no session, no output -> directly unit testable.
 */

declare(strict_types=1);

/** Map the label shown in the UI to the value stored in the database. */
function normalize_order_status(string $status): ?string
{
    return match ($status) {
        'Pending' => 'Pending',
        'Confirmed' => 'Confirmed',
        'Processing' => 'Processing',
        'Ready' => 'Ready',
        'Delivered' => 'Completed',
        'Completed' => 'Completed',
        'Cancelled' => 'Cancelled',
        default => null,
    };
}

/** Allowed forward workflow. Cancelled and Completed are terminal. */
function allowed_order_transitions(): array
{
    return [
        'Pending' => ['Confirmed', 'Cancelled'],
        'Confirmed' => ['Processing', 'Cancelled'],
        'Processing' => ['Ready', 'Cancelled'],
        'Ready' => ['Completed', 'Cancelled'],
        'Completed' => [],
        'Cancelled' => [],
    ];
}

/**
 * Same status is a harmless no-op; anything outside the whitelist is rejected.
 * This prevents regressions such as Completed -> Pending -> Cancelled, which
 * used to restore inventory twice.
 */
function can_transition_order(string $current, string $target): bool
{
    $map = allowed_order_transitions();

    if (!isset($map[$current])) {
        return false;
    }

    if ($current === $target) {
        return true;
    }

    return in_array($target, $map[$current], true);
}

/** Inventory is returned to stock only when an active order is cancelled. */
function restocks_inventory(string $current, string $target): bool
{
    return $target === 'Cancelled' &&
        in_array($current, ['Pending', 'Confirmed', 'Processing', 'Ready'], true);
}

/** A product is sellable only while its remaining stock is above zero. */
function status_for_stock(float $stock): string
{
    return $stock > 0 ? 'Available' : 'Unavailable';
}

function parse_nonnegative_amount(mixed $value): ?float
{
    if (is_int($value) || is_float($value)) {
        $number = (float) $value;
    } elseif (is_string($value) && $value !== '' && is_numeric($value)) {
        $number = (float) $value;
    } else {
        return null;
    }

    return is_finite($number) && $number >= 0 ? $number : null;
}

function parse_positive_amount(mixed $value): ?float
{
    $number = parse_nonnegative_amount($value);

    return $number !== null && $number > 0 ? $number : null;
}

function order_subtotal(float $price, float $quantity): float
{
    return round($price * $quantity, 2);
}

/** Flat delivery fee charged once per order, in pesos. */
function delivery_fee(): float
{
    return 50.0;
}

/** Grand total charged to the customer: item subtotal plus delivery fee. */
function order_total(float $subtotal): float
{
    return round($subtotal + delivery_fee(), 2);
}
