<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use MeetMage\AccessibilityChecker\Model\Fix\StatementPage;

/**
 * Create the draft accessibility statement page.
 */
class Statement extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_AccessibilityChecker::fix';

    /**
     * @var StatementPage
     */
    private StatementPage $statement;

    /**
     * @param Action\Context $context
     * @param StatementPage $statement
     */
    public function __construct(Action\Context $context, StatementPage $statement)
    {
        parent::__construct($context);
        $this->statement = $statement;
    }

    /**
     * Create the page (or open the existing one).
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        try {
            [$id, $created] = $this->statement->create();
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage((string) __('The page could not be created: %1', $e->getMessage()));
            return $this->resultRedirectFactory->create()->setPath('*/*/index');
        }
        if ($created) {
            $this->messageManager->addSuccessMessage((string) __(
                'Draft accessibility statement created (disabled). Review the text, ideally with your legal advisor, '
                . 'then enable the page and link to it from your footer.'
            ));
        } else {
            $this->messageManager->addNoticeMessage((string) __(
                'A page with the URL key "%1" already exists; it was not changed.',
                StatementPage::IDENTIFIER
            ));
        }
        return $this->resultRedirectFactory->create()->setPath('cms/page/edit', ['page_id' => $id]);
    }
}
