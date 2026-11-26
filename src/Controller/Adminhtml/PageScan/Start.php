<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Controller\Adminhtml\PageScan;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use MeetMage\AccessibilityChecker\Model\Config;
use MeetMage\AccessibilityChecker\Model\PageScan\Token;

/**
 * Opens a storefront page with a signed scan token (only paths on your own store are accepted).
 */
class Start extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_AccessibilityChecker::report';

    /**
     * @var Token
     */
    private Token $token;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @param Action\Context $context
     * @param Token $token
     * @param StoreManagerInterface $storeManager
     * @param Config $config
     */
    public function __construct(
        Action\Context $context,
        Token $token,
        StoreManagerInterface $storeManager,
        Config $config
    ) {
        parent::__construct($context);
        $this->token = $token;
        $this->storeManager = $storeManager;
        $this->config = $config;
    }

    /**
     * Redirect to the storefront page with the token.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- decoding our own URL parameter
        $path = (string) base64_decode((string) $this->getRequest()->getParam('path'), true);
        if (!$this->config->isPageScanEnabled() || !str_starts_with($path, '/') || str_starts_with($path, '//')
            || str_contains($path, '\\') || preg_match('/[\x00-\x1f]/', $path)) {
            $this->messageManager->addErrorMessage((string) __('This page cannot be scanned.'));
            return $redirect->setPath('*/report/index');
        }
        $store = $this->storeManager->getDefaultStoreView();
        if ($store === null) {
            return $redirect->setPath('*/report/index');
        }
        $secure = $store instanceof \Magento\Store\Model\Store && $store->isUrlSecure();
        $base = rtrim((string) $store->getBaseUrl(UrlInterface::URL_TYPE_WEB, $secure), '/');
        $url = $base . $path . (str_contains($path, '?') ? '&' : '?') . Token::PARAM . '=' . $this->token->create();
        return $redirect->setUrl($url);
    }
}
