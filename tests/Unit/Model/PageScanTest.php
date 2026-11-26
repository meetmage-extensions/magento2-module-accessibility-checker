<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Test\Unit\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\EntityManager\MetadataPool;
use MeetMage\AccessibilityChecker\Model\Fix\ImageLabelFixer;
use MeetMage\AccessibilityChecker\Model\PageScan\ResultParser;
use MeetMage\AccessibilityChecker\Model\PageScan\Token;
use PHPUnit\Framework\TestCase;

class PageScanTest extends TestCase
{
    private function token(): Token
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn (string $d): string => hash_hmac('sha256', $d, 'k'));
        return new Token($encryptor);
    }

    public function testTokenIsValidUntilItExpires(): void
    {
        $token = $this->token();
        $value = $token->create(1_800_000_000);
        $this->assertTrue($token->isValid($value, 1_800_000_000));
        $this->assertTrue($token->isValid($value, 1_800_003_599));
        $this->assertFalse($token->isValid($value, 1_800_003_601), 'expired after an hour');
    }

    public function testTamperedTokensAreRejected(): void
    {
        $token = $this->token();
        $value = $token->create(1_800_000_000);
        [$expires, $signature] = explode('.', $value);
        $this->assertFalse($token->isValid(($expires + 999999) . '.' . $signature, 1_800_000_000), 'longer expiry');
        $this->assertFalse($token->isValid($expires . '.' . str_repeat('0', 64), 1_800_000_000));
        $this->assertFalse($token->isValid('garbage', 1_800_000_000));
        $this->assertFalse($token->isValid('', 1_800_000_000));
    }

    public function testParserKeepsOnlyExpectedData(): void
    {
        $body = json_encode([
            'token' => 't', 'url' => 'https://shop.example/product.html', 'version' => '4.14.0',
            'incomplete' => 3, 'passes' => 40, 'extra' => 'ignored',
            'violations' => [[
                'id' => 'image-alt', 'impact' => 'critical', 'help' => 'Images must have alternative text',
                'helpUrl' => 'https://dequeuniversity.com/rules/axe/4.14/image-alt',
                'tags' => ['wcag2a', 'wcag111', 'cat.text-alternatives', '<script>'], 'count' => 12,
                'nodes' => array_fill(0, 30, ['target' => '#x', 'html' => '<img src="a.jpg">', 'summary' => 'Fix']),
            ], [
                'id' => 'color-contrast', 'impact' => 'evil', 'helpUrl' => 'https://evil.example/',
            ]],
        ]);
        $scan = (new ResultParser())->parse((string) $body);
        $this->assertNotNull($scan);
        $this->assertSame(['wcag2a', 'wcag111'], $scan['violations'][0]['tags']);
        $this->assertCount(10, $scan['violations'][0]['nodes']);
        $this->assertSame(12, $scan['violations'][0]['count']);
        $this->assertSame('moderate', $scan['violations'][1]['impact']);
        $this->assertSame('', $scan['violations'][1]['helpUrl'], 'only Deque help links are kept');
        $this->assertSame(3, $scan['incomplete']);
    }

    public function testParserRejectsBadInput(): void
    {
        $parser = new ResultParser();
        $this->assertNull($parser->parse(''));
        $this->assertNull($parser->parse('{not json'));
        $this->assertNull($parser->parse((string) json_encode(['token' => 't', 'url' => 'javascript:alert(1)', 'violations' => []])));
        $this->assertNull($parser->parse((string) json_encode(['token' => 't', 'url' => 'https://x.example'])));
        $this->assertNull($parser->parse(str_repeat('x', ResultParser::MAX_BYTES + 1)));
    }

    public function testImageLabelsDifferPerImage(): void
    {
        $fixer = new ImageLabelFixer(
            $this->createMock(ResourceConnection::class),
            $this->createMock(MetadataPool::class),
            $this->createMock(TypeListInterface::class)
        );
        $this->assertSame('Trail Backpack', $fixer->label(' Trail Backpack ', 1));
        $this->assertSame('Trail Backpack, image 3', $fixer->label('Trail Backpack', 3));
    }
}
