<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Conformance status in the accessibility statement.
 */
class Status implements OptionSourceInterface
{
    /**
     * Options.
     *
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'partial', 'label' => __('Partially conforms')],
            ['value' => 'full', 'label' => __('Fully conforms')],
            ['value' => 'none', 'label' => __('Does not yet conform')],
        ];
    }
}
