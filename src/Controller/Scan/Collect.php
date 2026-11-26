<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Controller\Scan;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use MeetMage\AccessibilityChecker\Model\Config;
use MeetMage\AccessibilityChecker\Model\IssueStore;
use MeetMage\AccessibilityChecker\Model\PageScan\ResultParser;
use MeetMage\AccessibilityChecker\Model\PageScan\Token;
use Psr\Log\LoggerInterface;

/**
 * Receives an axe-core page scan result. Authorised by the signed token, not by a session.
 */
class Collect implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @var HttpRequest
     */
    private HttpRequest $request;

    /**
     * @var JsonFactory
     */
    private JsonFactory $jsonFactory;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var ResultParser
     */
    private ResultParser $parser;

    /**
     * @var Token
     */
    private Token $token;

    /**
     * @var IssueStore
     */
    private IssueStore $store;

    /**
     * @var JsonSerializer
     */
    private JsonSerializer $json;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param HttpRequest $request
     * @param JsonFactory $jsonFactory
     * @param Config $config
     * @param ResultParser $parser
     * @param Token $token
     * @param IssueStore $store
     * @param JsonSerializer $json
     * @param LoggerInterface $logger
     */
    public function __construct(
        HttpRequest $request,
        JsonFactory $jsonFactory,
        Config $config,
        ResultParser $parser,
        Token $token,
        IssueStore $store,
        JsonSerializer $json,
        LoggerInterface $logger
    ) {
        $this->request = $request;
        $this->jsonFactory = $jsonFactory;
        $this->config = $config;
        $this->parser = $parser;
        $this->token = $token;
        $this->store = $store;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * Store the scan result.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store', true);
        if (!$this->config->isPageScanEnabled()) {
            return $result->setHttpResponseCode(404)->setData([]);
        }
        $scan = $this->parser->parse((string) $this->request->getContent());
        if ($scan === null || !$this->token->isValid($scan['token'])) {
            return $result->setHttpResponseCode(400)->setData([]);
        }
        $nodes = 0;
        foreach ($scan['violations'] as $violation) {
            $nodes += (int) $violation['count'];
        }
        try {
            $this->store->addPageScan([
                'url' => $scan['url'],
                'violation_count' => count($scan['violations']),
                'node_count' => $nodes,
                'incomplete_count' => $scan['incomplete'],
                'pass_count' => $scan['passes'],
                'violations' => $this->json->serialize($scan['violations']),
                'axe_version' => $scan['version'],
            ]);
        } catch (\Exception $e) {
            $this->logger->error('[AccessibilityChecker] Could not save page scan: ' . $e->getMessage());
            return $result->setHttpResponseCode(500)->setData([]);
        }
        return $result->setData(['saved' => true]);
    }

    /**
     * @inheritDoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * The signed token authorises the request instead of a form key.
     *
     * @param RequestInterface $request
     * @return bool|null
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
