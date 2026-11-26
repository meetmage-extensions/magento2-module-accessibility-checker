<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\Fix;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * Fills empty product image labels (default scope) with the product name, so every image gets alt text.
 * The first image gets the name; the others "<name>, image 2", "<name>, image 3"… so they differ.
 * Existing labels are never changed.
 */
class ImageLabelFixer
{
    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var MetadataPool
     */
    private MetadataPool $metadataPool;

    /**
     * @var TypeListInterface
     */
    private TypeListInterface $cacheTypeList;

    /**
     * @param ResourceConnection $resource
     * @param MetadataPool $metadataPool
     * @param TypeListInterface $cacheTypeList
     */
    public function __construct(
        ResourceConnection $resource,
        MetadataPool $metadataPool,
        TypeListInterface $cacheTypeList
    ) {
        $this->resource = $resource;
        $this->metadataPool = $metadataPool;
        $this->cacheTypeList = $cacheTypeList;
    }

    /**
     * Fill the empty labels; returns how many were set.
     *
     * @return int
     */
    public function fill(): int
    {
        $connection = $this->resource->getConnection();
        $link = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $nameAttribute = (int) $connection->fetchOne(
            $connection->select()
                ->from(['a' => $this->resource->getTableName('eav_attribute')], ['attribute_id'])
                ->join(
                    ['t' => $this->resource->getTableName('eav_entity_type')],
                    't.entity_type_id = a.entity_type_id',
                    []
                )
                ->where('t.entity_type_code = ?', 'catalog_product')
                ->where('a.attribute_code = ?', 'name')
        );
        if ($nameAttribute === 0) {
            return 0;
        }
        $valueTable = $this->resource->getTableName('catalog_product_entity_media_gallery_value');
        $select = $connection->select()
            ->from(['v' => $valueTable], ['record_id', 'label', 'position', 'link' => "v.$link"])
            ->join(
                ['g' => $this->resource->getTableName('catalog_product_entity_media_gallery')],
                'g.value_id = v.value_id',
                []
            )
            ->join(
                ['n' => $this->resource->getTableName('catalog_product_entity_varchar')],
                "n.$link = v.$link AND n.store_id = 0 AND n.attribute_id = " . $nameAttribute,
                ['name' => 'n.value']
            )
            ->where('v.store_id = 0')
            ->where('g.media_type = ?', 'image')
            ->order(["v.$link", 'v.position', 'v.record_id']);

        $updated = 0;
        $positionInProduct = [];
        $connection->beginTransaction();
        try {
            foreach ($connection->fetchAll($select) as $row) {
                $product = (int) $row['link'];
                $positionInProduct[$product] = ($positionInProduct[$product] ?? 0) + 1;
                if (trim((string) $row['label']) !== '' || trim((string) $row['name']) === '') {
                    continue;
                }
                $label = $this->label((string) $row['name'], $positionInProduct[$product]);
                $connection->update($valueTable, ['label' => $label], ['record_id = ?' => (int) $row['record_id']]);
                $updated++;
            }
            $connection->commit();
        } catch (\Exception $e) {
            $connection->rollBack();
            throw $e;
        }
        if ($updated > 0) {
            $this->cacheTypeList->invalidate(['full_page', 'block_html']);
        }
        return $updated;
    }

    /**
     * Label for the n-th image of a product.
     *
     * @param string $name
     * @param int $position
     * @return string
     */
    public function label(string $name, int $position): string
    {
        $name = trim($name);
        $label = $position <= 1 ? $name : sprintf('%s, image %d', $name, $position);
        return mb_substr($label, 0, 255);
    }
}
