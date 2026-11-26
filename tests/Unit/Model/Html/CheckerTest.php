<?php
declare(strict_types=1);

namespace MeetMage\AccessibilityChecker\Test\Unit\Model\Html;

use MeetMage\AccessibilityChecker\Model\Html\Checker;
use MeetMage\AccessibilityChecker\Model\Impact;
use PHPUnit\Framework\TestCase;

class CheckerTest extends TestCase
{
    private Checker $checker;

    protected function setUp(): void
    {
        $this->checker = new Checker();
    }

    /**
     * @return string[]
     */
    private function rules(string $html): array
    {
        return array_map(static fn (array $i): string => $i['rule'], $this->checker->check($html));
    }

    public function testCleanAccessibleContentHasNoIssues(): void
    {
        $html = '<h2>Size guide</h2><p>Our <a href="/size-guide">size guide for shirts</a> helps.</p>'
            . '<img src="{{media url="wysiwyg/a.jpg"}}" alt="Blue cotton shirt, front">'
            . '<img src="divider.png" alt="">'
            . '<h3>Washing</h3><table><tr><th>Temp</th></tr><tr><td>30°C</td></tr></table>'
            . '<iframe src="https://www.youtube.com/embed/x" title="How to measure"></iframe>'
            . '<label for="q">Search</label><input id="q" type="text">'
            . '<button type="submit">Subscribe</button>'
            . '<a href="/"><img src="logo.png" alt="Home"></a>';
        $this->assertSame([], $this->checker->check($html));
    }

    public function testImageProblems(): void
    {
        $this->assertSame(['image-alt'], $this->rules('<img src="a.jpg">'));
        $this->assertSame(['image-alt-meaningless'], $this->rules('<img src="a.jpg" alt="IMG_1234.jpg">'));
        $this->assertSame(['image-alt-meaningless'], $this->rules('<img src="a.jpg" alt="image">'));
        $this->assertSame([], $this->rules('<img src="a.jpg" role="presentation">'));
        $this->assertSame([], $this->rules('<div aria-hidden="true"><img src="a.jpg"></div>'));
    }

    public function testLinksWithoutNameAndGenericText(): void
    {
        $this->assertSame(['link-name'], $this->rules('<a href="/sale"><img src="sale.jpg" alt=""></a>'));
        $this->assertSame(['link-name'], $this->rules('<a href="/x"><span aria-hidden="true">→</span></a>'));
        $this->assertSame(['link-generic'], $this->rules('<a href="/returns">Click here</a>'));
        $this->assertSame(['link-generic'], $this->rules('<a href="/blog/1">Read more »</a>'));
        $this->assertSame([], $this->rules('<a href="/blog/1" aria-label="Read more about returns">Read more</a>'));
        $this->assertSame([], $this->rules('<a href="/x"><svg aria-label="Cart"></svg></a>'));
    }

    public function testButtons(): void
    {
        $this->assertSame(['button-name'], $this->rules('<button><i class="icon-close"></i></button>'));
        $this->assertSame(['button-name'], $this->rules('<input type="submit" value="">'));
        $this->assertSame([], $this->rules('<button aria-label="Close"><i class="icon"></i></button>'));
    }

    public function testHeadings(): void
    {
        $this->assertSame(['heading-order'], $this->rules('<h2>A</h2><h4>B</h4>'));
        $this->assertSame([], $this->rules('<h2>A</h2><h3>B</h3><h2>C</h2>'));
        $this->assertSame(['empty-heading'], $this->rules('<h2>A</h2><h3> </h3>'));
    }

    public function testFramesTablesFieldsAndMedia(): void
    {
        $this->assertSame(['frame-title'], $this->rules('<iframe src="https://maps.example"></iframe>'));
        $this->assertSame(['table-header'], $this->rules('<table><tr><td>a</td></tr><tr><td>b</td></tr></table>'));
        $this->assertSame([], $this->rules('<table role="presentation"><tr><td>a</td></tr><tr><td>b</td></tr></table>'));
        $this->assertSame(['label'], $this->rules('<input type="email" placeholder="Your email">'));
        $this->assertSame([], $this->rules('<label>Email <input type="email"></label>'));
        $this->assertSame([], $this->rules('<input type="hidden" name="form_key">'));
        $this->assertSame(['media-autoplay'], $this->rules('<video src="a.mp4" autoplay></video>'));
        $this->assertSame([], $this->rules('<video src="a.mp4" autoplay muted></video>'));
    }

    public function testIssueDetailsAndSafeInput(): void
    {
        $issue = $this->checker->check('<img src="a.jpg">')[0];
        $this->assertSame(Impact::CRITICAL, $issue['impact']);
        $this->assertSame('1.1.1', $issue['wcag']);
        $this->assertStringContainsString('<img', $issue['snippet']);

        $this->assertSame([], $this->checker->check(''));
        $this->assertSame([], $this->checker->check('Plain text description without tags'));
        // Broken HTML must not throw
        $this->assertSame(['image-alt'], $this->rules('<p><img src="a.jpg"<div></p>'));
        // External entities are not loaded
        $this->assertSame([], $this->checker->check('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><p>&e;</p>'));
    }
}
