<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use MeetMage\AccessibilityChecker\Model\ContentScanner;
use MeetMage\AccessibilityChecker\Model\Fix\ImageLabelFixer;

/**
 * Fill empty product image labels with the product name.
 */
class FixLabels extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_AccessibilityChecker::fix';

    /**
     * @var ImageLabelFixer
     */
    private ImageLabelFixer $fixer;

    /**
     * @var ContentScanner
     */
    private ContentScanner $scanner;

    /**
     * @param Action\Context $context
     * @param ImageLabelFixer $fixer
     * @param ContentScanner $scanner
     */
    public function __construct(Action\Context $context, ImageLabelFixer $fixer, ContentScanner $scanner)
    {
        parent::__construct($context);
        $this->fixer = $fixer;
        $this->scanner = $scanner;
    }

    /**
     * Fill the labels, rescan and go back.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        try {
            $count = $this->fixer->fill();
            $this->scanner->scan();
            $this->messageManager->addSuccessMessage((string) __(
                '%1 product image label(s) filled with the product name. Refresh the full page cache to show them '
                . 'on the storefront.',
                $count
            ));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage((string) __('The labels could not be filled: %1', $e->getMessage()));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
