<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib\exception;

class TypeException extends \RuntimeException
{
    /**
     * @throws self
     */
    public static function throwUnexpected(string $expected, string $actual): never
    {
        throw new self("Verkeerd type. Verwachtte {$expected} maar was {$actual}");
    }

    /**
     * @throw self
     */
    public static function throwInvalid(string $type): never
    {
        throw new self("Invalid type: {$type}");
    }
}
