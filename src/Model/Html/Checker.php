<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Model\Html;

use MeetMage\AccessibilityChecker\Model\Impact;

/**
 * Checks an HTML fragment (product description, CMS page, block) for common WCAG problems
 * that can be found without a browser. Page-level checks (colour contrast, focus order,
 * landmarks) need a rendered page and are done by the axe-core page scan.
 */
class Checker
{
    private const SNIPPET_LENGTH = 160;

    /**
     * Link texts that don't say where the link goes (WCAG 2.4.4).
     */
    private const GENERIC_LINK_TEXT = [
        'click here', 'here', 'read more', 'more', 'learn more', 'this link', 'link', 'click', 'details',
    ];

    /**
     * Alt texts that don't describe the image.
     */
    private const MEANINGLESS_ALT = ['image', 'img', 'picture', 'photo', 'graphic', 'banner', 'icon', 'logo.png'];

    private const LABELLED_INPUT_TYPES_SKIP = ['hidden', 'submit', 'button', 'reset', 'image'];

    /**
     * Find problems in an HTML fragment.
     *
     * @param string $html
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    public function check(string $html): array
    {
        $html = $this->stripDirectives($html);
        if (trim($html) === '' || stripos($html, '<') === false) {
            return [];
        }
        $dom = $this->load($html);
        if ($dom === null) {
            return [];
        }
        $xpath = new \DOMXPath($dom);
        return array_merge(
            $this->images($xpath),
            $this->links($xpath),
            $this->buttons($xpath),
            $this->headings($xpath),
            $this->frames($xpath),
            $this->tables($xpath),
            $this->formFields($xpath, $dom),
            $this->media($xpath)
        );
    }

    /**
     * Images: missing or meaningless alt text (WCAG 1.1.1).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function images(\DOMXPath $xpath): array
    {
        $issues = [];
        foreach ($this->elements($xpath, '//img') as $img) {
            $role = strtolower($img->getAttribute('role'));
            if ($this->isHidden($img) || in_array($role, ['presentation', 'none'], true)) {
                continue;
            }
            if (!$img->hasAttribute('alt')) {
                $issues[] = $this->issue(
                    'image-alt',
                    Impact::CRITICAL,
                    '1.1.1',
                    'Image has no alt attribute. Describe the image, or use alt="" if it is only decoration.',
                    $img
                );
                continue;
            }
            $alt = strtolower(trim($img->getAttribute('alt')));
            if ($alt !== '' && (in_array($alt, self::MEANINGLESS_ALT, true)
                || preg_match('/\.(jpe?g|png|gif|webp|avif|svg)$/', $alt))) {
                $issues[] = $this->issue(
                    'image-alt-meaningless',
                    Impact::MODERATE,
                    '1.1.1',
                    sprintf('Alt text "%s" does not describe the image.', $img->getAttribute('alt')),
                    $img
                );
            }
        }
        return $issues;
    }

    /**
     * Links without a name, or with text that doesn't say where they go (WCAG 2.4.4, 4.1.2).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function links(\DOMXPath $xpath): array
    {
        $issues = [];
        foreach ($this->elements($xpath, '//a[@href]') as $link) {
            if ($this->isHidden($link)) {
                continue;
            }
            $name = $this->accessibleName($link);
            if ($name === '') {
                $issues[] = $this->issue(
                    'link-name',
                    Impact::SERIOUS,
                    '2.4.4',
                    'Link has no text that screen readers can read. Add link text, or alt text to the image inside it.',
                    $link
                );
            } elseif (in_array(strtolower(trim($name, " \t\n\r.:!»>›→")), self::GENERIC_LINK_TEXT, true)) {
                $issues[] = $this->issue(
                    'link-generic',
                    Impact::MINOR,
                    '2.4.4',
                    sprintf('Link text "%s" does not say where the link goes.', $name),
                    $link
                );
            }
        }
        return $issues;
    }

    /**
     * Buttons without a name (WCAG 4.1.2).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function buttons(\DOMXPath $xpath): array
    {
        $issues = [];
        $query = '//button | //input[@type="submit" or @type="button" or @type="reset"] | //*[@role="button"]';
        foreach ($this->elements($xpath, $query) as $button) {
            if ($this->isHidden($button)) {
                continue;
            }
            $name = $button->nodeName === 'input'
                ? trim($button->getAttribute('value') . ' ' . $button->getAttribute('aria-label'))
                : $this->accessibleName($button);
            if ($name === '') {
                $issues[] = $this->issue(
                    'button-name',
                    Impact::CRITICAL,
                    '4.1.2',
                    'Button has no text that screen readers can read. Add text or an aria-label.',
                    $button
                );
            }
        }
        return $issues;
    }

    /**
     * Empty headings and skipped heading levels (WCAG 1.3.1).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function headings(\DOMXPath $xpath): array
    {
        $issues = [];
        $previous = 0;
        foreach ($this->elements($xpath, '//h1 | //h2 | //h3 | //h4 | //h5 | //h6') as $heading) {
            if ($this->isHidden($heading)) {
                continue;
            }
            $level = (int) substr($heading->nodeName, 1);
            if ($this->accessibleName($heading) === '') {
                $issues[] = $this->issue(
                    'empty-heading',
                    Impact::MINOR,
                    '1.3.1',
                    'Heading is empty. Remove it or add text; screen reader users navigate by headings.',
                    $heading
                );
            }
            if ($previous > 0 && $level > $previous + 1) {
                $issues[] = $this->issue(
                    'heading-order',
                    Impact::MODERATE,
                    '1.3.1',
                    sprintf(
                        'Heading level jumps from h%d to h%d. Use the next level (h%d).',
                        $previous,
                        $level,
                        $previous + 1
                    ),
                    $heading
                );
            }
            $previous = $level;
        }
        return $issues;
    }

    /**
     * Iframes (videos, maps, forms) need a title (WCAG 4.1.2).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function frames(\DOMXPath $xpath): array
    {
        $issues = [];
        foreach ($this->elements($xpath, '//iframe') as $frame) {
            if ($this->isHidden($frame)) {
                continue;
            }
            if (trim($frame->getAttribute('title') . $frame->getAttribute('aria-label')) === '') {
                $issues[] = $this->issue(
                    'frame-title',
                    Impact::SERIOUS,
                    '4.1.2',
                    'Iframe has no title. Add a title that says what it contains, e.g. title="Product video".',
                    $frame
                );
            }
        }
        return $issues;
    }

    /**
     * Data tables need header cells (WCAG 1.3.1).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function tables(\DOMXPath $xpath): array
    {
        $issues = [];
        foreach ($this->elements($xpath, '//table') as $table) {
            $role = strtolower($table->getAttribute('role'));
            if ($this->isHidden($table) || in_array($role, ['presentation', 'none'], true)) {
                continue;
            }
            $rows = $xpath->query('.//tr', $table);
            $headers = $xpath->query('.//th', $table);
            if ($rows !== false && $rows->length >= 2 && $headers !== false && $headers->length === 0) {
                $issues[] = $this->issue(
                    'table-header',
                    Impact::SERIOUS,
                    '1.3.1',
                    'Table has no header cells. Use <th> for the header row or column, or role="presentation" '
                    . 'if the table is only for layout.',
                    $table
                );
            }
        }
        return $issues;
    }

    /**
     * Form fields need a label (WCAG 1.3.1, 4.1.2).
     *
     * @param \DOMXPath $xpath
     * @param \DOMDocument $dom
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function formFields(\DOMXPath $xpath, \DOMDocument $dom): array
    {
        $labelled = [];
        foreach ($this->elements($xpath, '//label[@for]') as $label) {
            $labelled[$label->getAttribute('for')] = true;
        }
        $issues = [];
        foreach ($this->elements($xpath, '//input | //select | //textarea') as $field) {
            $type = strtolower($field->getAttribute('type'));
            if ($this->isHidden($field) || ($field->nodeName === 'input'
                && in_array($type, self::LABELLED_INPUT_TYPES_SKIP, true))) {
                continue;
            }
            $id = $field->getAttribute('id');
            $hasLabel = ($id !== '' && isset($labelled[$id]))
                || $this->hasAncestor($field, 'label')
                || trim($field->getAttribute('aria-label') . $field->getAttribute('aria-labelledby')
                    . $field->getAttribute('title')) !== '';
            if (!$hasLabel) {
                $issues[] = $this->issue(
                    'label',
                    Impact::CRITICAL,
                    '1.3.1',
                    'Form field has no label. Add a <label for="..."> or an aria-label; a placeholder is not enough.',
                    $field
                );
            }
        }
        return $issues;
    }

    /**
     * Video or audio that starts with sound (WCAG 1.4.2).
     *
     * @param \DOMXPath $xpath
     * @return array<int,array{rule:string,impact:string,wcag:string,message:string,snippet:string}>
     */
    private function media(\DOMXPath $xpath): array
    {
        $issues = [];
        foreach ($this->elements($xpath, '//video[@autoplay] | //audio[@autoplay]') as $media) {
            if (!$media->hasAttribute('muted')) {
                $issues[] = $this->issue(
                    'media-autoplay',
                    Impact::SERIOUS,
                    '1.4.2',
                    'Media plays sound automatically. Add muted, or let visitors start it themselves.',
                    $media
                );
            }
        }
        return $issues;
    }

    /**
     * Text a screen reader would announce for an element (simplified accessible name).
     *
     * @param \DOMElement $element
     * @return string
     */
    private function accessibleName(\DOMElement $element): string
    {
        foreach (['aria-label', 'aria-labelledby', 'title'] as $attribute) {
            $value = trim($element->getAttribute($attribute));
            if ($value !== '') {
                return $value;
            }
        }
        return trim(preg_replace('/\s+/u', ' ', $this->visibleText($element)) ?? '');
    }

    /**
     * Text content plus image alt text, skipping aria-hidden parts.
     *
     * @param \DOMNode $node
     * @return string
     */
    private function visibleText(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return $node->wholeText;
        }
        if (!$node instanceof \DOMElement || $this->isHidden($node)) {
            return '';
        }
        if ($node->nodeName === 'img') {
            return ' ' . $node->getAttribute('alt') . ' ';
        }
        if ($node->nodeName === 'svg') {
            return ' ' . $node->getAttribute('aria-label') . ' ';
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= $this->visibleText($child);
        }
        return $text;
    }

    /**
     * Whether the element is hidden from assistive technology.
     *
     * @param \DOMElement $element
     * @return bool
     */
    private function isHidden(\DOMElement $element): bool
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            if (strtolower($node->getAttribute('aria-hidden')) === 'true' || $node->hasAttribute('hidden')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether an ancestor has the given tag name.
     *
     * @param \DOMElement $element
     * @param string $tag
     * @return bool
     */
    private function hasAncestor(\DOMElement $element, string $tag): bool
    {
        for ($node = $element->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            if ($node->nodeName === $tag) {
                return true;
            }
        }
        return false;
    }

    /**
     * Elements matching an XPath query.
     *
     * @param \DOMXPath $xpath
     * @param string $query
     * @return \DOMElement[]
     */
    private function elements(\DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        if ($nodes === false) {
            return [];
        }
        $result = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $result[] = $node;
            }
        }
        return $result;
    }

    /**
     * Build an issue record.
     *
     * @param string $rule
     * @param string $impact
     * @param string $wcag
     * @param string $message
     * @param \DOMElement $element
     * @return array{rule:string,impact:string,wcag:string,message:string,snippet:string}
     */
    private function issue(string $rule, string $impact, string $wcag, string $message, \DOMElement $element): array
    {
        $html = (string) $element->ownerDocument?->saveHTML($element);
        $html = preg_replace('/\s+/u', ' ', $html) ?? $html;
        if (mb_strlen($html) > self::SNIPPET_LENGTH) {
            $html = mb_substr($html, 0, self::SNIPPET_LENGTH) . '…';
        }
        return ['rule' => $rule, 'impact' => $impact, 'wcag' => $wcag, 'message' => $message, 'snippet' => $html];
    }

    /**
     * Replace Magento directives ({{media url=...}}, {{widget ...}}) so they don't break parsing.
     *
     * @param string $html
     * @return string
     */
    private function stripDirectives(string $html): string
    {
        return preg_replace('/\{\{[^{}]*\}\}/', 'directive', $html) ?? $html;
    }

    /**
     * Parse an HTML fragment.
     *
     * @param string $html
     * @return \DOMDocument|null
     */
    private function load(string $html): ?\DOMDocument
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML(
            '<?xml encoding="utf-8"?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $loaded ? $dom : null;
    }
}
