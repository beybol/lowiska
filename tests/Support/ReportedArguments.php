<?php

namespace Tests\Support;

use Throwable;

/**
 * Argumenty wywołań ze śladu wyjątku, także zagnieżdżone w tablicach — tak jak niesie je zgłoszenie błędu do Flare.
 * Obiekt zostaje zastąpiony nazwą klasy, bo zgłoszenie nie zagląda do środka.
 */
final class ReportedArguments
{
    /**
     * Wykonuje kod ze śladem niosącym argumenty (Flare wymusza to ustawienie na każdym środowisku).
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    public static function recorded(callable $call): mixed
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            return $call();
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    }

    /** @return list<mixed> */
    public static function of(Throwable $exception): array
    {
        $values = [];
        $arguments = array_column($exception->getTrace(), 'args');
        array_walk_recursive($arguments, function (mixed $value) use (&$values): void {
            $values[] = is_object($value) ? $value::class : $value;
        });

        return $values;
    }
}
