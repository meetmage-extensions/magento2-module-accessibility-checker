<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * Reads and writes content issues and page scan results.
 */
class IssueStore
{
    public const ISSUE_TABLE = 'meetmage_a11y_issue';
    public const SCAN_TABLE = 'meetmage_a11y_page_scan';
    private const KEEP_SCANS = 200;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Replace all content issues with a new set.
     *
     * @param array<int,array<string,mixed>> $issues
     * @return void
     */
    public function replaceIssues(array $issues): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::ISSUE_TABLE);
        $connection->beginTransaction();
        try {
            $connection->delete($table);
            foreach (array_chunk($issues, 500) as $chunk) {
                $connection->insertMultiple($table, $chunk);
            }
            $connection->commit();
        } catch (\Exception $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Number of issues per rule and impact.
     *
     * @return array<int,array{rule:string,impact:string,wcag:string,count:int,message:string}>
     */
    public function summary(): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                $this->resource->getTableName(self::ISSUE_TABLE),
                ['rule', 'impact', 'wcag', 'count' => 'COUNT(*)', 'message' => 'MIN(message)']
            )
            ->group(['rule', 'impact', 'wcag']);
        $rows = $connection->fetchAll($select);
        usort(
            $rows,
            static fn (array $a, array $b): int =>
                [Impact::RANK[$a['impact']] ?? 9, -(int) $a['count']]
                <=> [Impact::RANK[$b['impact']] ?? 9, -(int) $b['count']]
        );
        return array_map(static fn (array $r): array => [
            'rule' => (string) $r['rule'],
            'impact' => (string) $r['impact'],
            'wcag' => (string) $r['wcag'],
            'count' => (int) $r['count'],
            'message' => (string) $r['message'],
        ], $rows);
    }

    /**
     * Issues for one rule.
     *
     * @param string $rule
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    public function issuesForRule(string $rule, int $limit = 50): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::ISSUE_TABLE))
            ->where('rule = ?', $rule)
            ->order(['source', 'entity_id'])
            ->limit($limit);
        return $connection->fetchAll($select);
    }

    /**
     * All issues, for the CSV export.
     *
     * @return \Generator<int,array<string,mixed>>
     */
    public function allIssues(): \Generator
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::ISSUE_TABLE))
            ->order(['rule', 'source', 'entity_id']);
        $statement = $connection->query($select);
        while ($row = $statement->fetch()) {
            yield $row;
        }
    }

    /**
     * When the last content scan finished, or empty.
     *
     * @return string
     */
    public function lastScanTime(): string
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::ISSUE_TABLE), ['last' => 'MAX(created_at)']);
        return (string) $connection->fetchOne($select);
    }

    /**
     * Save a page scan.
     *
     * @param array<string,mixed> $scan
     * @return void
     */
    public function addPageScan(array $scan): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::SCAN_TABLE);
        $connection->insert($table, $scan);
        $keepFrom = (int) $connection->fetchOne(
            $connection->select()->from($table, ['scan_id'])->order('scan_id DESC')->limit(1, self::KEEP_SCANS - 1)
        );
        if ($keepFrom > 0) {
            $connection->delete($table, ['scan_id < ?' => $keepFrom]);
        }
    }

    /**
     * Latest page scans, newest first.
     *
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    public function pageScans(int $limit = 20): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::SCAN_TABLE))
            ->order('scan_id DESC')
            ->limit($limit);
        return $connection->fetchAll($select);
    }
}
