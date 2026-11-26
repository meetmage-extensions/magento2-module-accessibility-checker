<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use MeetMage\AccessibilityChecker\Model\Config;
use MeetMage\AccessibilityChecker\Model\PageScan\Token;

/**
 * Storefront side of a page scan: active only when the URL carries a valid admin-signed token.
 */
class ScanRunner implements ArgumentInterface
{
    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var Token
     */
    private Token $token;

    /**
     * @var AssetRepository
     */
    private AssetRepository $assetRepository;

    /**
     * @var UrlInterface
     */
    private UrlInterface $urlBuilder;

    /**
     * @param RequestInterface $request
     * @param Config $config
     * @param Token $token
     * @param AssetRepository $assetRepository
     * @param UrlInterface $urlBuilder
     */
    public function __construct(
        RequestInterface $request,
        Config $config,
        Token $token,
        AssetRepository $assetRepository,
        UrlInterface $urlBuilder
    ) {
        $this->request = $request;
        $this->config = $config;
        $this->token = $token;
        $this->assetRepository = $assetRepository;
        $this->urlBuilder = $urlBuilder;
    }

    /**
     * Whether this page view should run the scan.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->config->isPageScanEnabled() && $this->token->isValid($this->getToken());
    }

    /**
     * Token from the URL.
     *
     * @return string
     */
    public function getToken(): string
    {
        $value = $this->request->getParam(Token::PARAM);
        return is_string($value) ? $value : '';
    }

    /**
     * URL of the bundled axe-core file.
     *
     * @return string
     */
    public function getAxeUrl(): string
    {
        return $this->assetRepository->getUrl('MeetMage_AccessibilityChecker::js/vendor/axe.min.js');
    }

    /**
     * Endpoint that receives the results.
     *
     * @return string
     */
    public function getCollectUrl(): string
    {
        return $this->urlBuilder->getUrl('meetmage_a11y/scan/collect', ['_secure' => true]);
    }

    /**
     * Settings for the scan script, safe to print inside a script tag.
     *
     * @return string
     */
    public function getConfigJson(): string
    {
        return (string) json_encode(
            ['axe' => $this->getAxeUrl(), 'collect' => $this->getCollectUrl(), 'token' => $this->getToken()],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );
    }
}
