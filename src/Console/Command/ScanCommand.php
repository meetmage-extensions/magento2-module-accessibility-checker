<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Console\Command;

use MeetMage\AccessibilityChecker\Model\ContentScanner;
use MeetMage\AccessibilityChecker\Model\Impact;
use MeetMage\AccessibilityChecker\Model\IssueStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento meetmage:a11y:scan [--fail-on=serious]
 */
class ScanCommand extends Command
{
    private const OPTION_FAIL_ON = 'fail-on';

    /**
     * @var ContentScanner
     */
    private ContentScanner $scanner;

    /**
     * @var IssueStore
     */
    private IssueStore $store;

    /**
     * @param ContentScanner $scanner
     * @param IssueStore $store
     * @param string|null $name
     */
    public function __construct(ContentScanner $scanner, IssueStore $store, ?string $name = null)
    {
        $this->scanner = $scanner;
        $this->store = $store;
        parent::__construct($name);
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('meetmage:a11y:scan')
            ->setDescription('Scan catalog and CMS content for accessibility problems (MeetMage Accessibility Checker)')
            ->addOption(
                self::OPTION_FAIL_ON,
                null,
                InputOption::VALUE_REQUIRED,
                'Exit with code 1 when an issue of this impact or worse is found (critical, serious, moderate, minor)'
            );
        parent::configure();
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $counts = $this->scanner->scan();
        $output->writeln(sprintf('<info>%d issue(s) found.</info>', array_sum($counts)));
        $summary = $this->store->summary();
        if ($summary) {
            $table = new Table($output);
            $table->setHeaders(['Impact', 'Rule', 'WCAG', 'Count']);
            foreach ($summary as $row) {
                $table->addRow([$row['impact'], $row['rule'], $row['wcag'], $row['count']]);
            }
            $table->render();
        }
        $failOn = strtolower((string) $input->getOption(self::OPTION_FAIL_ON));
        if (isset(Impact::RANK[$failOn])) {
            foreach ($summary as $row) {
                if ((Impact::RANK[$row['impact']] ?? 9) <= Impact::RANK[$failOn]) {
                    return Command::FAILURE;
                }
            }
        }
        return Command::SUCCESS;
    }
}
