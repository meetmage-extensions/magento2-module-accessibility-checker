<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\ViewModel;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use MeetMage\AccessibilityChecker\Model\Config;
use MeetMage\AccessibilityChecker\Model\ContentScanner;
use MeetMage\AccessibilityChecker\Model\IssueStore;

/**
 * Data for Content > Accessibility Checker.
 */
class Report implements ArgumentInterface
{
    /**
     * @var IssueStore
     */
    private IssueStore $store;

    /**
     * @var BackendUrl
     */
    private BackendUrl $backendUrl;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @var TimezoneInterface
     */
    private TimezoneInterface $timezone;

    /**
     * @param IssueStore $store
     * @param BackendUrl $backendUrl
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resource
     * @param Json $json
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        IssueStore $store,
        BackendUrl $backendUrl,
        Config $config,
        StoreManagerInterface $storeManager,
        ResourceConnection $resource,
        Json $json,
        TimezoneInterface $timezone
    ) {
        $this->store = $store;
        $this->backendUrl = $backendUrl;
        $this->config = $config;
        $this->storeManager = $storeManager;
        $this->resource = $resource;
        $this->json = $json;
        $this->timezone = $timezone;
    }

    /**
     * Issue counts per rule.
     *
     * @return array<int,array{rule:string,impact:string,wcag:string,count:int,message:string}>
     */
    public function getSummary(): array
    {
        return $this->store->summary();
    }

    /**
     * Issues of one rule.
     *
     * @param string $rule
     * @return array<int,array<string,mixed>>
     */
    public function getIssues(string $rule): array
    {
        return $this->store->issuesForRule($rule, 50);
    }

    /**
     * When the content scan last ran, in the admin's timezone.
     *
     * @return string
     */
    public function getLastScan(): string
    {
        return $this->formatTime($this->store->lastScanTime());
    }

    /**
     * Admin edit URL for the entity an issue belongs to.
     *
     * @param array<string,mixed> $issue
     * @return string
     */
    public function getEditUrl(array $issue): string
    {
        $id = (int) $issue['entity_id'];
        switch ($issue['source']) {
            case ContentScanner::SOURCE_PRODUCT:
            case ContentScanner::SOURCE_PRODUCT_IMAGE:
                return $this->backendUrl->getUrl('catalog/product/edit', ['id' => $id]);
            case ContentScanner::SOURCE_CATEGORY:
                return $this->backendUrl->getUrl('catalog/category/edit', ['id' => $id]);
            case ContentScanner::SOURCE_CMS_PAGE:
                return $this->backendUrl->getUrl('cms/page/edit', ['page_id' => $id]);
            case ContentScanner::SOURCE_CMS_BLOCK:
                return $this->backendUrl->getUrl('cms/block/edit', ['block_id' => $id]);
            default:
                return '';
        }
    }

    /**
     * Human label for a content source.
     *
     * @param string $source
     * @return string
     */
    public function getSourceLabel(string $source): string
    {
        $labels = [
            ContentScanner::SOURCE_PRODUCT_IMAGE => __('Product images'),
            ContentScanner::SOURCE_PRODUCT => __('Product'),
            ContentScanner::SOURCE_CATEGORY => __('Category'),
            ContentScanner::SOURCE_CMS_PAGE => __('CMS page'),
            ContentScanner::SOURCE_CMS_BLOCK => __('CMS block'),
        ];
        return (string) ($labels[$source] ?? $source);
    }

    /**
     * Whether storefront page scans are enabled.
     *
     * @return bool
     */
    public function isPageScanEnabled(): bool
    {
        return $this->config->isPageScanEnabled();
    }

    /**
     * Storefront pages to offer for a scan: label => path.
     *
     * @return array<string,string>
     */
    public function getScanPages(): array
    {
        $pages = ['Home page' => '/'];
        $connection = $this->resource->getConnection();
        $storeId = (int) $this->storeManager->getDefaultStoreView()?->getId();
        foreach (['category' => 'A category page', 'product' => 'A product page'] as $type => $label) {
            $path = (string) $connection->fetchOne(
                $connection->select()
                    ->from($this->resource->getTableName('url_rewrite'), ['request_path'])
                    ->where('entity_type = ?', $type)
                    ->where('store_id = ?', $storeId)
                    ->where('redirect_type = 0')
                    ->where('metadata IS NULL')
                    ->order('url_rewrite_id ASC')
                    ->limit(1)
            );
            if ($path !== '') {
                $pages[$label] = '/' . ltrim($path, '/');
            }
        }
        $pages['Cart'] = '/checkout/cart/';
        $pages['Checkout (add a product to the cart first)'] = '/checkout/';
        foreach ($this->config->getExtraUrls() as $path) {
            $pages[$path] = $path;
        }
        return $pages;
    }

    /**
     * Admin URL that starts a scan of a storefront path.
     *
     * @param string $path
     * @return string
     */
    public function getStartScanUrl(string $path): string
    {
        return $this->backendUrl->getUrl('meetmage_a11y/pagescan/start', ['path' => base64_encode($path)]);
    }

    /**
     * Latest page scans with decoded violations.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getPageScans(): array
    {
        $scans = [];
        foreach ($this->store->pageScans(20) as $scan) {
            try {
                $violations = $this->json->unserialize((string) $scan['violations']);
            } catch (\InvalidArgumentException $e) {
                $violations = [];
            }
            $scan['violations'] = is_array($violations) ? $violations : [];
            $scan['created_at'] = $this->formatTime((string) $scan['created_at']);
            $scans[] = $scan;
        }
        return $scans;
    }

    /**
     * Admin action URLs.
     *
     * @param string $action scan, export, fixlabels, statement
     * @return string
     */
    public function getActionUrl(string $action): string
    {
        return $this->backendUrl->getUrl('meetmage_a11y/report/' . $action);
    }

    /**
     * Settings page URL.
     *
     * @return string
     */
    public function getSettingsUrl(): string
    {
        return $this->backendUrl->getUrl(
            'adminhtml/system_config/edit',
            ['section' => 'meetmage_accessibilitychecker']
        );
    }

    /**
     * Format a UTC time for the admin.
     *
     * @param string $utc
     * @return string
     */
    private function formatTime(string $utc): string
    {
        if ($utc === '') {
            return '';
        }
        try {
            return $this->timezone->formatDateTime(
                new \DateTime($utc, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::SHORT
            );
        } catch (\Exception $e) {
            return $utc;
        }
    }
}
