<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use MeetMage\AccessibilityChecker\Model\ContentScanner;

/**
 * Content the scan can check.
 */
class ContentSources implements OptionSourceInterface
{
    /**
     * Options.
     *
     * @return array<int,array{value:string,label:\Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => ContentScanner::SOURCE_PRODUCT_IMAGE, 'label' => __('Product image labels (alt text)')],
            ['value' => ContentScanner::SOURCE_PRODUCT, 'label' => __('Product descriptions')],
            ['value' => ContentScanner::SOURCE_CATEGORY, 'label' => __('Category descriptions')],
            ['value' => ContentScanner::SOURCE_CMS_PAGE, 'label' => __('CMS pages')],
            ['value' => ContentScanner::SOURCE_CMS_BLOCK, 'label' => __('CMS blocks')],
        ];
    }
}
