<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model;

/**
 * Impact levels, the same scale axe-core uses.
 */
class Impact
{
    public const CRITICAL = 'critical';
    public const SERIOUS = 'serious';
    public const MODERATE = 'moderate';
    public const MINOR = 'minor';

    /**
     * Sort order, most serious first.
     */
    public const RANK = [
        self::CRITICAL => 0,
        self::SERIOUS => 1,
        self::MODERATE => 2,
        self::MINOR => 3,
    ];
}
