<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use MeetMage\AccessibilityChecker\Model\ContentScanner;

/**
 * "Scan content now" button.
 */
class Scan extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_AccessibilityChecker::report';

    /**
     * @var ContentScanner
     */
    private ContentScanner $scanner;

    /**
     * @param Action\Context $context
     * @param ContentScanner $scanner
     */
    public function __construct(Action\Context $context, ContentScanner $scanner)
    {
        parent::__construct($context);
        $this->scanner = $scanner;
    }

    /**
     * Scan and go back to the report.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        try {
            $counts = $this->scanner->scan();
            $this->messageManager->addSuccessMessage((string) __(
                'Content scan finished: %1 issue(s) found.',
                array_sum($counts)
            ));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage((string) __('The scan could not run: %1', $e->getMessage()));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
