<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use MeetMage\AccessibilityChecker\Model\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private function config(array $values): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(static fn (string $path) => !empty($values[$path]));
        return new Config($scopeConfig);
    }

    public function testSourcesComeFromTheMultiselect(): void
    {
        $config = $this->config([Config::XML_PATH_SOURCES => 'product_image, cms_page']);
        $this->assertTrue($config->isSourceEnabled('product_image'));
        $this->assertTrue($config->isSourceEnabled('cms_page'));
        $this->assertFalse($config->isSourceEnabled('cms_block'));
    }

    public function testExtraUrlsAcceptOnlyLocalPaths(): void
    {
        $config = $this->config([
            Config::XML_PATH_EXTRA_URLS => "/contact\n//evil.example/x\nhttps://evil.example\n  /faq  \n",
        ]);
        $this->assertSame(['/contact', '/faq'], $config->getExtraUrls());
    }

    public function testStatementValuesAreTrimmed(): void
    {
        $config = $this->config([Config::XML_PATH_STATEMENT . 'company' => '  Acme Ltd ']);
        $this->assertSame('Acme Ltd', $config->getStatement('company'));
        $this->assertSame('', $config->getStatement('email'));
    }
}
