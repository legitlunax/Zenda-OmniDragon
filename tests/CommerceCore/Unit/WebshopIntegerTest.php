<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Admin\WebshopWorkspace;

return static function(callable $check, callable $throws): void {
    foreach ([1, '1', ' 1 ', 1.0] as $value) {
        $check(WebshopWorkspace::integer($value, 'Quantity') === 1, 'Existing whole-number scalar input remains accepted');
    }
    $check(WebshopWorkspace::integer('0', 'Quantity', 0, 0) === 0, 'Zero remains valid at an explicit zero bound');
    $check(WebshopWorkspace::integer((string)PHP_INT_MAX, 'Identifier') === PHP_INT_MAX, 'Exact native integer maximum is preserved');
    $check(WebshopWorkspace::integer('100', 'Quantity', 1, 100) === 100, 'Exact configured upper bound remains valid');
    foreach (['101', '999', str_repeat('9', 19)] as $value) {
        $throws(static function() use ($value): void {
            WebshopWorkspace::integer($value, 'Quantity', 1, 100);
        }, 'Above-bound values are rejected before narrowing', DomainException::class);
    }
    $throws(static function(): void {
        WebshopWorkspace::integer(str_repeat('9', 19), 'Identifier');
    }, 'Overflow cannot saturate to a valid native maximum', DomainException::class);

    $warnings = [];
    set_error_handler(static function($level, $message) use (&$warnings): bool {
        $warnings[] = $message;
        return true;
    });
    try {
        foreach ([[], ['1'], new stdClass(), true, false, null, '', '01', '-1', '1.5', 1.5] as $value) {
            try {
                WebshopWorkspace::integer($value, 'Quantity');
                $check(false, 'Malformed integer must be rejected');
            } catch (DomainException $error) {
                $check($error->getMessage() === 'Quantity must be a whole number.', 'Malformed input retains the actionable validation message');
            }
        }
    } finally {
        restore_error_handler();
    }
    $check($warnings === [], 'Malformed AdminCP input produces no PHP warnings');
};