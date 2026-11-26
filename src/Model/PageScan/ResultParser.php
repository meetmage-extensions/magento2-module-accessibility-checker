<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\PageScan;

/**
 * Validates and trims the JSON a page scan sends, so only expected, size-limited data is stored.
 */
class ResultParser
{
    public const MAX_BYTES = 1048576;
    private const MAX_VIOLATIONS = 100;
    private const MAX_NODES = 10;
    private const IMPACTS = ['critical', 'serious', 'moderate', 'minor'];

    /**
     * Parse a scan result.
     *
     * @param string $body Raw request body
     * @return array{token:string,url:string,version:string,violations:array<int,array<string,mixed>>,incomplete:int,passes:int}|null
     */
    public function parse(string $body): ?array
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }
        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return null;
        }
        if (!is_array($data) || !is_string($data['token'] ?? null) || !is_string($data['url'] ?? null)
            || !is_array($data['violations'] ?? null)) {
            return null;
        }
        $url = $data['url'];
        if (!preg_match('#^https?://#i', $url) || strlen($url) > 2048) {
            return null;
        }
        $violations = [];
        foreach (array_slice($data['violations'], 0, self::MAX_VIOLATIONS) as $v) {
            if (!is_array($v) || !is_string($v['id'] ?? null)) {
                continue;
            }
            $nodes = [];
            foreach (array_slice(is_array($v['nodes'] ?? null) ? $v['nodes'] : [], 0, self::MAX_NODES) as $n) {
                if (is_array($n)) {
                    $nodes[] = [
                        'target' => $this->text($n['target'] ?? '', 300),
                        'html' => $this->text($n['html'] ?? '', 300),
                        'summary' => $this->text($n['summary'] ?? '', 400),
                    ];
                }
            }
            $impact = is_string($v['impact'] ?? null) && in_array($v['impact'], self::IMPACTS, true)
                ? $v['impact'] : 'moderate';
            $helpUrl = $this->text($v['helpUrl'] ?? '', 300);
            $violations[] = [
                'id' => $this->text($v['id'], 80),
                'impact' => $impact,
                'help' => $this->text($v['help'] ?? '', 300),
                'helpUrl' => str_starts_with($helpUrl, 'https://dequeuniversity.com/') ? $helpUrl : '',
                'tags' => array_values(array_filter(
                    array_map(fn ($t): string => $this->text($t, 30), is_array($v['tags'] ?? null) ? $v['tags'] : []),
                    static fn (string $t): bool => (bool) preg_match('/^wcag[0-9a-z.]+$/', $t)
                )),
                'count' => max(0, (int) ($v['count'] ?? count($nodes))),
                'nodes' => $nodes,
            ];
        }
        return [
            'token' => $data['token'],
            'url' => $url,
            'version' => $this->text($data['version'] ?? '', 16),
            'violations' => $violations,
            'incomplete' => max(0, (int) ($data['incomplete'] ?? 0)),
            'passes' => max(0, (int) ($data['passes'] ?? 0)),
        ];
    }

    /**
     * A string value, trimmed to a maximum length.
     *
     * @param mixed $value
     * @param int $max
     * @return string
     */
    private function text(mixed $value, int $max): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : '';
    }
}
