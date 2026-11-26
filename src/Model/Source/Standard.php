<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Standard named in the accessibility statement.
 */
class Standard implements OptionSourceInterface
{
    /**
     * Options.
     *
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'wcag21aa', 'label' => __('WCAG 2.1 level AA')],
            ['value' => 'wcag22aa', 'label' => __('WCAG 2.2 level AA')],
        ];
    }
}
