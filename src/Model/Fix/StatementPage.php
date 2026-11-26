<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\Fix;

use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\PageFactory;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\Escaper;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\Store;
use MeetMage\AccessibilityChecker\Model\Config;

/**
 * Creates a draft accessibility statement CMS page from the settings. The page is created disabled,
 * so the merchant can review it (ideally with a legal advisor) before publishing. An existing page
 * with the same URL key is never overwritten.
 */
class StatementPage
{
    public const IDENTIFIER = 'accessibility-statement';

    private const STANDARDS = [
        'wcag21aa' => 'WCAG 2.1 level AA',
        'wcag22aa' => 'WCAG 2.2 level AA',
    ];

    private const STATUS = [
        'full' => 'fully conforms to',
        'partial' => 'partially conforms to',
        'none' => 'does not yet conform to',
    ];

    /**
     * @var PageFactory
     */
    private PageFactory $pageFactory;

    /**
     * @var PageResource
     */
    private PageResource $pageResource;

    /**
     * @var PageRepositoryInterface
     */
    private PageRepositoryInterface $pageRepository;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var Escaper
     */
    private Escaper $escaper;

    /**
     * @var TimezoneInterface
     */
    private TimezoneInterface $timezone;

    /**
     * @param PageFactory $pageFactory
     * @param PageResource $pageResource
     * @param PageRepositoryInterface $pageRepository
     * @param Config $config
     * @param Escaper $escaper
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        PageFactory $pageFactory,
        PageResource $pageResource,
        PageRepositoryInterface $pageRepository,
        Config $config,
        Escaper $escaper,
        TimezoneInterface $timezone
    ) {
        $this->pageFactory = $pageFactory;
        $this->pageResource = $pageResource;
        $this->pageRepository = $pageRepository;
        $this->config = $config;
        $this->escaper = $escaper;
        $this->timezone = $timezone;
    }

    /**
     * Create the draft page; returns [page id, created?].
     *
     * @return array{int,bool}
     */
    public function create(): array
    {
        $existing = $this->pageFactory->create();
        $this->pageResource->load($existing, self::IDENTIFIER, 'identifier');
        if ($existing->getId()) {
            return [(int) $existing->getId(), false];
        }
        /** @var \Magento\Cms\Model\Page $page */
        $page = $this->pageFactory->create();
        $page->setIdentifier(self::IDENTIFIER)
            ->setTitle('Accessibility statement')
            ->setPageLayout('1column')
            ->setIsActive(false)
            ->setContent($this->content());
        $page->setStores([Store::DEFAULT_STORE_ID]);
        $this->pageRepository->save($page);
        return [(int) $page->getId(), true];
    }

    /**
     * Statement HTML from the settings.
     *
     * @return string
     */
    public function content(): string
    {
        $company = $this->config->getStatement('company');
        $standard = self::STANDARDS[$this->config->getStatement('standard')] ?? self::STANDARDS['wcag21aa'];
        $status = self::STATUS[$this->config->getStatement('status')] ?? self::STATUS['partial'];
        $email = $this->config->getStatement('email');
        $phone = $this->config->getStatement('phone');
        $authority = $this->config->getStatement('authority');
        $issues = array_values(array_filter(array_map(
            'trim',
            preg_split('/[\r\n]+/', $this->config->getStatement('known_issues')) ?: []
        )));
        $date = $this->timezone->formatDate(null, \IntlDateFormatter::LONG);
        $e = fn (string $s): string => (string) $this->escaper->escapeHtml($s);

        $html = '<p>' . ($company !== '' ? 'At ' . $e($company) . ', we' : 'We')
            . ' want everyone, including people with disabilities, to be able to use '
            . 'this online store. This statement explains how accessible the store is, what we know does not '
            . 'work yet, and how to contact us.</p>';
        $html .= '<h2>Conformance status</h2><p>We aim to meet ' . $e($standard) . ' (Web Content Accessibility '
            . 'Guidelines), the standard behind EN 301 549 and the European Accessibility Act. This store '
            . $e($status) . ' ' . $e($standard) . '.</p>';
        $html .= '<h2>Known limitations</h2>';
        if ($issues) {
            $items = array_map(static fn (string $i): string => '<li>' . $e($i) . '</li>', $issues);
            $html .= '<ul>' . implode('', $items)
                . '</ul><p>We are working on these.</p>';
        } else {
            $html .= '<p>We are not aware of any limitations. If you find one, please tell us.</p>';
        }
        $html .= '<h2>How we test</h2><p>We check the store with automated tests (axe-core) and manual review. '
            . 'This statement was prepared on ' . $e($date) . '.</p>';
        $html .= '<h2>Feedback and contact</h2><p>If you have difficulty using any part of this store, or need '
            . 'information in another format, please contact us';
        $contacts = [];
        if ($email !== '') {
            $contacts[] = 'by email at <a href="mailto:' . $this->escaper->escapeHtmlAttr($email) . '">' . $e($email)
                . '</a>';
        }
        if ($phone !== '') {
            $contacts[] = 'by phone on ' . $e($phone);
        }
        $html .= ($contacts ? ' ' . implode(' or ', $contacts) : '') . '.</p>';
        if ($authority !== '') {
            $html .= '<h2>Enforcement</h2><p>If you are not satisfied with our response, you can contact the '
                . 'responsible authority: ' . $e($authority) . '.</p>';
        }
        return $html;
    }
}
