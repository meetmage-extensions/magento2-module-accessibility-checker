<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use MeetMage\AccessibilityChecker\Model\IssueStore;

/**
 * Download all content issues as CSV.
 */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_AccessibilityChecker::report';

    private const COLUMNS = ['rule', 'impact', 'wcag', 'source', 'entity_id', 'store_id', 'field', 'label', 'message',
        'snippet', 'created_at'];

    /**
     * @var IssueStore
     */
    private IssueStore $store;

    /**
     * @var FileFactory
     */
    private FileFactory $fileFactory;

    /**
     * @param Action\Context $context
     * @param IssueStore $store
     * @param FileFactory $fileFactory
     */
    public function __construct(Action\Context $context, IssueStore $store, FileFactory $fileFactory)
    {
        parent::__construct($context);
        $this->store = $store;
        $this->fileFactory = $fileFactory;
    }

    /**
     * Send the CSV.
     *
     * @return ResponseInterface
     */
    public function execute(): ResponseInterface
    {
        $lines = [$this->csvLine(self::COLUMNS)];
        foreach ($this->store->allIssues() as $issue) {
            $lines[] = $this->csvLine(
                array_map(static fn (string $c): string => (string) ($issue[$c] ?? ''), self::COLUMNS)
            );
        }
        return $this->fileFactory->create(
            'accessibility-issues-' . gmdate('Y-m-d') . '.csv',
            implode("\n", $lines) . "\n",
            DirectoryList::VAR_DIR,
            'text/csv'
        );
    }

    /**
     * One CSV line; cells starting with = + - @ are prefixed so spreadsheets don't run them as formulas.
     *
     * @param string[] $cells
     * @return string
     */
    private function csvLine(array $cells): string
    {
        return implode(',', array_map(static function (string $cell): string {
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $cell = "'" . $cell;
            }
            return '"' . str_replace('"', '""', $cell) . '"';
        }, $cells));
    }
}
