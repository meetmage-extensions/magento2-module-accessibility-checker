<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model;

use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Stdlib\DateTime\DateTime;
use MeetMage\AccessibilityChecker\Model\Html\Checker;

/**
 * Scans catalog and CMS content for accessibility problems and stores the result.
 */
class ContentScanner
{
    public const SOURCE_PRODUCT_IMAGE = 'product_image';
    public const SOURCE_PRODUCT = 'product';
    public const SOURCE_CATEGORY = 'category';
    public const SOURCE_CMS_PAGE = 'cms_page';
    public const SOURCE_CMS_BLOCK = 'cms_block';

    private const BATCH = 500;
    private const MAX_ISSUES = 20000;
    private const PRODUCT_HTML_ATTRIBUTES = ['description', 'short_description'];

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var MetadataPool
     */
    private MetadataPool $metadataPool;

    /**
     * @var Checker
     */
    private Checker $checker;

    /**
     * @var IssueStore
     */
    private IssueStore $store;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var DateTime
     */
    private DateTime $dateTime;

    /**
     * @var array<int,array<string,mixed>>
     */
    private array $issues = [];

    /**
     * @var string
     */
    private string $now = '';

    /**
     * @param ResourceConnection $resource
     * @param MetadataPool $metadataPool
     * @param Checker $checker
     * @param IssueStore $store
     * @param Config $config
     * @param DateTime $dateTime
     */
    public function __construct(
        ResourceConnection $resource,
        MetadataPool $metadataPool,
        Checker $checker,
        IssueStore $store,
        Config $config,
        DateTime $dateTime
    ) {
        $this->resource = $resource;
        $this->metadataPool = $metadataPool;
        $this->checker = $checker;
        $this->store = $store;
        $this->config = $config;
        $this->dateTime = $dateTime;
    }

    /**
     * Scan everything and replace the stored issues.
     *
     * @return array<string,int> Number of issues per source
     */
    public function scan(): array
    {
        $this->issues = [];
        $this->now = $this->dateTime->gmtDate();
        $counts = [];
        $steps = [
            self::SOURCE_PRODUCT_IMAGE => fn () => $this->scanProductImages(),
            self::SOURCE_PRODUCT => fn () => $this->scanProductHtml(),
            self::SOURCE_CATEGORY => fn () => $this->scanCategoryHtml(),
            self::SOURCE_CMS_PAGE => fn () => $this->scanCms('cms_page', 'page_id', self::SOURCE_CMS_PAGE),
            self::SOURCE_CMS_BLOCK => fn () => $this->scanCms('cms_block', 'block_id', self::SOURCE_CMS_BLOCK),
        ];
        foreach ($steps as $source => $step) {
            $before = count($this->issues);
            if ($this->config->isSourceEnabled($source)) {
                $step();
            }
            $counts[$source] = count($this->issues) - $before;
        }
        $this->store->replaceIssues(array_slice($this->issues, 0, self::MAX_ISSUES));
        return $counts;
    }

    /**
     * Product gallery images without a label (Magento's alt text for product images).
     *
     * @return void
     */
    private function scanProductImages(): void
    {
        $connection = $this->resource->getConnection();
        $link = $this->linkField(ProductInterface::class);
        $select = $connection->select()
            ->from(['g' => $this->resource->getTableName('catalog_product_entity_media_gallery')], [])
            ->join(
                ['ve' => $this->resource->getTableName('catalog_product_entity_media_gallery_value_to_entity')],
                've.value_id = g.value_id',
                []
            )
            ->join(['e' => $this->resource->getTableName('catalog_product_entity')], "e.$link = ve.$link", [])
            ->joinLeft(
                ['v' => $this->resource->getTableName('catalog_product_entity_media_gallery_value')],
                "v.value_id = g.value_id AND v.store_id = 0 AND v.$link = ve.$link",
                []
            )
            ->where('g.media_type = ?', 'image')
            ->where('g.disabled = 0')
            ->where('v.disabled IS NULL OR v.disabled = 0')
            ->where("v.label IS NULL OR TRIM(v.label) = ''")
            ->columns(['entity_id' => 'e.entity_id', 'sku' => 'e.sku', 'missing' => 'COUNT(DISTINCT g.value_id)'])
            ->group(['e.entity_id', 'e.sku']);
        foreach ($connection->fetchAll($select) as $row) {
            $this->add(
                self::SOURCE_PRODUCT_IMAGE,
                (int) $row['entity_id'],
                0,
                'media_gallery',
                (string) $row['sku'],
                [
                    'rule' => 'product-image-label',
                    'impact' => Impact::MODERATE,
                    'wcag' => '1.1.1',
                    'message' => sprintf(
                        '%d product image(s) have no label. Magento then uses the product name as alt text for '
                        . 'every image, so screen reader users cannot tell the images apart.',
                        (int) $row['missing']
                    ),
                    'snippet' => '',
                ]
            );
        }
    }

    /**
     * Product description and short description HTML.
     *
     * @return void
     */
    private function scanProductHtml(): void
    {
        $connection = $this->resource->getConnection();
        $attributes = $this->attributeIds('catalog_product', self::PRODUCT_HTML_ATTRIBUTES);
        if (!$attributes) {
            return;
        }
        $link = $this->linkField(ProductInterface::class);
        $select = $connection->select()
            ->from(
                ['t' => $this->resource->getTableName('catalog_product_entity_text')],
                ['value_id', 'store_id', 'attribute_id', 'value']
            )
            ->join(
                ['e' => $this->resource->getTableName('catalog_product_entity')],
                "e.$link = t.$link",
                ['entity_id', 'sku']
            )
            ->where('t.attribute_id IN (?)', array_keys($attributes))
            ->where('t.value LIKE ?', '%<%');
        $this->eachBatch($connection, $select, 't.value_id', function (array $row) use ($attributes): void {
            foreach ($this->checker->check((string) $row['value']) as $issue) {
                $this->add(
                    self::SOURCE_PRODUCT,
                    (int) $row['entity_id'],
                    (int) $row['store_id'],
                    $attributes[(int) $row['attribute_id']],
                    (string) $row['sku'],
                    $issue
                );
            }
        });
    }

    /**
     * Category description HTML.
     *
     * @return void
     */
    private function scanCategoryHtml(): void
    {
        $connection = $this->resource->getConnection();
        $attributes = $this->attributeIds('catalog_category', ['description']);
        if (!$attributes) {
            return;
        }
        $link = $this->linkField(CategoryInterface::class);
        $names = $this->categoryNames();
        $select = $connection->select()
            ->from(
                ['t' => $this->resource->getTableName('catalog_category_entity_text')],
                ['value_id', 'store_id', 'value']
            )
            ->join(
                ['e' => $this->resource->getTableName('catalog_category_entity')],
                "e.$link = t.$link",
                ['entity_id']
            )
            ->where('t.attribute_id IN (?)', array_keys($attributes))
            ->where('t.value LIKE ?', '%<%');
        $this->eachBatch($connection, $select, 't.value_id', function (array $row) use ($names): void {
            foreach ($this->checker->check((string) $row['value']) as $issue) {
                $id = (int) $row['entity_id'];
                $store = (int) $row['store_id'];
                $this->add(self::SOURCE_CATEGORY, $id, $store, 'description', $names[$id] ?? '', $issue);
            }
        });
    }

    /**
     * Active CMS pages or blocks.
     *
     * @param string $table
     * @param string $idField
     * @param string $source
     * @return void
     */
    private function scanCms(string $table, string $idField, string $source): void
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName($table), [$idField, 'identifier', 'title', 'content'])
            ->where('is_active = 1');
        $this->eachBatch($connection, $select, $idField, function (array $row) use ($idField, $source): void {
            foreach ($this->checker->check((string) $row['content']) as $issue) {
                $label = trim((string) $row['title']) !== '' ? (string) $row['title'] : (string) $row['identifier'];
                $this->add($source, (int) $row[$idField], 0, 'content', $label, $issue);
            }
        });
    }

    /**
     * Run a select in batches ordered by a numeric key.
     *
     * @param AdapterInterface $connection
     * @param \Magento\Framework\DB\Select $select
     * @param string $key
     * @param callable $callback
     * @return void
     */
    private function eachBatch(
        AdapterInterface $connection,
        \Magento\Framework\DB\Select $select,
        string $key,
        callable $callback
    ): void {
        $column = str_contains($key, '.') ? substr($key, (int) strpos($key, '.') + 1) : $key;
        $last = 0;
        do {
            $batch = clone $select;
            $batch->where("$key > ?", $last)->order("$key ASC")->limit(self::BATCH);
            $rows = $connection->fetchAll($batch);
            foreach ($rows as $row) {
                $callback($row);
                $last = (int) $row[$column];
            }
        } while (count($rows) === self::BATCH && count($this->issues) < self::MAX_ISSUES);
    }

    /**
     * Record an issue.
     *
     * @param string $source
     * @param int $entityId
     * @param int $storeId
     * @param string $field
     * @param string $label
     * @param array{rule:string,impact:string,wcag:string,message:string,snippet:string} $issue
     * @return void
     */
    private function add(string $source, int $entityId, int $storeId, string $field, string $label, array $issue): void
    {
        $this->issues[] = [
            'source' => $source,
            'entity_id' => $entityId,
            'store_id' => $storeId,
            'field' => $field,
            'label' => mb_substr($label, 0, 255),
            'rule' => $issue['rule'],
            'impact' => $issue['impact'],
            'wcag' => $issue['wcag'],
            'message' => $issue['message'],
            'snippet' => $issue['snippet'],
            'created_at' => $this->now,
        ];
    }

    /**
     * Attribute IDs by code for an entity type.
     *
     * @param string $entityTypeCode
     * @param string[] $codes
     * @return array<int,string> attribute_id => code
     */
    private function attributeIds(string $entityTypeCode, array $codes): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['a' => $this->resource->getTableName('eav_attribute')], ['attribute_id', 'attribute_code'])
            ->join(['t' => $this->resource->getTableName('eav_entity_type')], 't.entity_type_id = a.entity_type_id', [])
            ->where('t.entity_type_code = ?', $entityTypeCode)
            ->where('a.attribute_code IN (?)', $codes);
        $result = [];
        foreach ($connection->fetchPairs($select) as $id => $code) {
            $result[(int) $id] = (string) $code;
        }
        return $result;
    }

    /**
     * Default-scope category names.
     *
     * @return array<int,string>
     */
    private function categoryNames(): array
    {
        $attributes = $this->attributeIds('catalog_category', ['name']);
        if (!$attributes) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $link = $this->linkField(CategoryInterface::class);
        $select = $connection->select()
            ->from(['v' => $this->resource->getTableName('catalog_category_entity_varchar')], [])
            ->join(['e' => $this->resource->getTableName('catalog_category_entity')], "e.$link = v.$link", [])
            ->where('v.attribute_id IN (?)', array_keys($attributes))
            ->where('v.store_id = 0')
            ->columns(['entity_id' => 'e.entity_id', 'value' => 'v.value']);
        $names = [];
        foreach ($connection->fetchPairs($select) as $id => $name) {
            $names[(int) $id] = (string) $name;
        }
        return $names;
    }

    /**
     * Link field of an entity: entity_id (Magento Open Source) or row_id (Adobe Commerce).
     *
     * @param string $entityType
     * @return string
     */
    private function linkField(string $entityType): string
    {
        return $this->metadataPool->getMetadata($entityType)->getLinkField();
    }
}
