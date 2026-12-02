<?php

namespace Haidev6199\PaySwitch;

/**
 * Giá trị status theo API docs của server PaySwitch (enum chung cho acquirer, reader, acquirer TID, SYS TID).
 */
final class CommonStatus
{
    public const ACTIVE = 'ACTIVE';
    public const PENDING = 'PENDING';
    public const SUSPENDED = 'SUSPENDED';

    /**
     * @return string[]
     */
    public static function values(): array
    {
        return [self::ACTIVE, self::PENDING, self::SUSPENDED];
    }

    public static function isValid(string $value): bool
    {
        return in_array($value, self::values(), true);
    }
}
