<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed access to Stores > Configuration > MeetMage > Accessibility Checker (global settings).
 */
class Config
{
    public const XML_PATH_ENABLED = 'meetmage_accessibilitychecker/general/enabled';
    public const XML_PATH_SOURCES = 'meetmage_accessibilitychecker/general/sources';
    public const XML_PATH_PAGE_SCAN = 'meetmage_accessibilitychecker/page_scan/enabled';
    public const XML_PATH_EXTRA_URLS = 'meetmage_accessibilitychecker/page_scan/extra_urls';
    public const XML_PATH_STATEMENT = 'meetmage_accessibilitychecker/statement/';

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Whether the weekly content scan runs.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED);
    }

    /**
     * Whether a content source (see ContentScanner::SOURCE_*) is scanned.
     *
     * @param string $source
     * @return bool
     */
    public function isSourceEnabled(string $source): bool
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_SOURCES);
        return in_array($source, array_map('trim', explode(',', $value)), true);
    }

    /**
     * Whether storefront page scans with axe-core are allowed.
     *
     * @return bool
     */
    public function isPageScanEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_PAGE_SCAN);
    }

    /**
     * Extra storefront paths to offer for page scans.
     *
     * @return string[]
     */
    public function getExtraUrls(): array
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_EXTRA_URLS);
        $paths = [];
        foreach (preg_split('/[\r\n]+/', $value) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && str_starts_with($line, '/') && !str_starts_with($line, '//')) {
                $paths[] = $line;
            }
        }
        return $paths;
    }

    /**
     * An accessibility statement setting.
     *
     * @param string $field
     * @return string
     */
    public function getStatement(string $field): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_STATEMENT . $field));
    }
}
