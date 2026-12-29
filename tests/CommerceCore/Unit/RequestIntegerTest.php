<?php
declare(strict_types=1);

use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Exception as HttpException;

return static function(callable $check, callable $throws): void {
    foreach ([
        [PHP_INT_MAX, PHP_INT_MAX], [(string)PHP_INT_MAX, PHP_INT_MAX],
        [PHP_INT_MIN, PHP_INT_MIN], [(string)PHP_INT_MIN, PHP_INT_MIN],
        [' 00042 ', 42], ['-00042', -42], ['-000', 0], ['0', 0],
        [str_repeat('0', 100) . '42', 42], ['-' . str_repeat('0', 100) . '42', -42],
    ] as [$input, $expected]) {
        $request = new Request('POST', '/isolated', ['value' => $input]);
        $check($request->int('value') === $expected, 'Representable integer and legacy formatting are preserved');
        $check($request->optionalInt('value') === $expected, 'Optional integer shares the exact same parsing');
    }
    foreach ([str_repeat('9', 30), '-' . str_repeat('9', 30), (string)PHP_INT_MAX . '0',
        (string)PHP_INT_MIN . '0', [], new stdClass(), true, 1.5, '+1', '1e3', "1\n2", null, ''] as $input) {
        $request = new Request('POST', '/isolated', ['value' => $input]);
        try {
            $request->int('value');
            $check(false, 'Malformed or overflowing integer must be rejected');
        } catch (HttpException $error) {
            $check($error->status === 422 && $error->getMessage() === 'value must be an integer.', 'Invalid integer returns a safe HTTP 422 validation error');
        }
    }
    $request = new Request('POST', '/isolated', ['null' => null, 'empty' => '', 'small' => '-2', 'large' => '11']);
    foreach (['missing', 'null', 'empty'] as $key) {
        $check($request->optionalInt($key, 7) === 7, 'Optional absent values retain their default');
    }
    foreach ([['small', 0, 10, 'small must be at least 0.'], ['large', 0, 10, 'large must be at most 10.']] as [$key, $min, $max, $message]) {
        try {
            $request->int($key, $min, $max);
            $check(false, 'Configured range must be enforced');
        } catch (HttpException $error) {
            $check($error->status === 422 && $error->getMessage() === $message, 'Configured range errors retain their messages');
        }
    }
};