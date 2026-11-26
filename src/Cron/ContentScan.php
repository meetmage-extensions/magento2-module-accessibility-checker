<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Cron;

use MeetMage\AccessibilityChecker\Model\Config;
use MeetMage\AccessibilityChecker\Model\ContentScanner;

/**
 * Weekly content scan (Monday night), so the report stays current as content changes.
 */
class ContentScan
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var ContentScanner
     */
    private ContentScanner $scanner;

    /**
     * @param Config $config
     * @param ContentScanner $scanner
     */
    public function __construct(Config $config, ContentScanner $scanner)
    {
        $this->config = $config;
        $this->scanner = $scanner;
    }

    /**
     * Run the scan.
     *
     * @return void
     */
    public function execute(): void
    {
        if ($this->config->isEnabled()) {
            $this->scanner->scan();
        }
    }
}
