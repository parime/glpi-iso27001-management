<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditionalText as Text;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditions;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyTemplateCatalog as Catalog;
use PHPUnit\Framework\TestCase;

/** Issue #882 : blocs conditionnels d'une politique (référentiels activés, connecteurs configurés). */
final class PolicyConditionalTextTest extends TestCase
{
    private const STATE = [
        'framework:nis2'  => true,
        'framework:dora'  => false,
        'connector:veeam' => false,
    ];

    public function testShownAndHiddenBlocksWithoutMarkersInTheResult(): void
    {
        $text = "Intro.\n\n[[if framework:nis2]]\nNIS2 paragraph.\n[[endif]]\n\n"
            . "[[if framework:dora]]\nDORA paragraph.\n"
            . "[[endif]]\n\nEnd.";
        $result = Text::render($text, self::STATE);

        self::assertSame("Intro.\n\nNIS2 paragraph.\n\nEnd.", $result['text']);
        self::assertSame([], $result['errors']);
        self::assertCount(2, $result['blocks']);
        self::assertSame(['nis2', true, Text::REASON_SHOWN, 3, 'NIS2 paragraph.'], [
            $result['blocks'][0]['key'], $result['blocks'][0]['shown'], $result['blocks'][0]['reason'],
            $result['blocks'][0]['line'], $result['blocks'][0]['excerpt'],
        ]);
        self::assertSame([false, Text::REASON_HIDDEN], [$result['blocks'][1]['shown'], $result['blocks'][1]['reason']]);
    }

    public function testNegationUnknownConditionAndCaseInsensitiveMarkers(): void
    {
        $text = "[[ IF NOT connector:veeam ]]\nManual check.\n[[ENDIF]]\n"
            . "[[if connector:unknown_tool]]\nSecret.\n[[endif]]";
        $result = Text::render($text, self::STATE);

        self::assertSame('Manual check.', $result['text']);
        self::assertTrue($result['blocks'][0]['negated']);
        self::assertSame(Text::REASON_SHOWN, $result['blocks'][0]['reason']);
        self::assertSame(Text::REASON_UNKNOWN, $result['blocks'][1]['reason'], 'condition inconnue : masquée');
        self::assertFalse($result['blocks'][1]['shown']);
    }

    public function testNestedBlocksFollowTheirParent(): void
    {
        $text = "[[if framework:dora]]\nA\n[[if framework:nis2]]\nB\n[[endif]]\n[[endif]]\nC";
        $result = Text::render($text, self::STATE);

        self::assertSame('C', $result['text']);
        self::assertSame(Text::REASON_PARENT_HIDDEN, $result['blocks'][1]['reason']);
        self::assertSame(1, $result['blocks'][1]['depth']);
    }

    public function testMalformedMarkersAreReportedAndNeverShown(): void
    {
        $result = Text::render("A\n[[endif]]\n[[if framework:nis2]]\nB", self::STATE);

        self::assertSame("A\nB", $result['text']);
        self::assertSame(
            [['error' => Text::ERROR_ORPHAN_END, 'line' => 2], ['error' => Text::ERROR_UNCLOSED, 'line' => 3]],
            $result['errors']
        );
    }

    public function testNothingIsEvaluatedOutsideTheClosedSyntax(): void
    {
        // Ni code, ni variable, ni repère au milieu d'une ligne : du texte comme un autre.
        $text = "[[if framework:nis2 || 1]]\nX\n[[endif]] trailing\nInline [[if framework:dora]] stays.\n"
            . '[[if php:system(\'id\')]]';
        self::assertSame(['kind' => 'text'], Text::parseLine('[[if framework:nis2 || 1]]'));
        self::assertSame(['kind' => 'text'], Text::parseLine("[[if php:system('id')]]"));
        self::assertSame(['kind' => 'text'], Text::parseLine('[[endif]] trailing'));
        $result = Text::render($text, self::STATE);
        self::assertSame([], $result['blocks']);
        self::assertSame(trim($text), $result['text']);
    }

    public function testTextWithoutMarkersIsReturnedUnchanged(): void
    {
        $text = "  Line one\r\n\r\n\r\n\r\nLine two  ";
        self::assertFalse(Text::hasMarkers($text));
        self::assertSame($text, Text::renderText($text, self::STATE));
        self::assertTrue(Text::hasMarkers("x\n  [[endif]]"));
    }

    public function testMarkersBuiltForTheEditorAreParsedBack(): void
    {
        self::assertSame('[[if framework:nis2]]', Text::openMarker('framework', 'nis2'));
        self::assertSame('[[if not connector:veeam]]', Text::openMarker('connector', 'veeam', true));
        self::assertSame(
            ['kind' => 'open', 'type' => 'connector', 'key' => 'veeam', 'negated' => true],
            Text::parseLine(Text::openMarker('connector', 'veeam', true))
        );
        self::assertSame(['kind' => 'close'], Text::parseLine(Text::closeMarker()));
        self::assertSame(
            ['framework:nis2', 'connector:veeam'],
            Text::conditions("[[if framework:nis2]]\n[[endif]]\n[[if not connector:veeam]]\n[[if connector:veeam]]")
        );
    }

    public function testProvidedTemplatesOnlyUseKnownConditionsAndRenderCleanly(): void
    {
        $known = [];
        foreach (array_keys(FrameworkSelection::FRAMEWORKS) as $key) {
            $known[] = Text::conditionId(Text::TYPE_FRAMEWORK, $key);
        }
        foreach (array_keys(PolicyConditions::connectorLabels()) as $key) {
            $known[] = Text::conditionId(Text::TYPE_CONNECTOR, $key);
        }
        foreach (Catalog::LANGUAGES as $language) {
            $data = Catalog::load($language);
            $templates = Catalog::templates($data);
            self::assertContains('framework:nis2', $templates['incident_management']['conditions'], $language);
            $used = 0;
            foreach ($templates as $key => $template) {
                $text = Catalog::render($template, $data, ['organisation' => 'Fictive', 'ciso' => 'Alice']);
                $all = array_fill_keys($known, true);
                $none = array_fill_keys($known, false);
                foreach ([$all, $none] as $state) {
                    $result = Text::render($text, $state);
                    self::assertSame([], $result['errors'], $language . ' ' . $key);
                    self::assertStringNotContainsString('[[', $result['text'], $language . ' ' . $key);
                    foreach ($result['blocks'] as $block) {
                        self::assertNotSame(Text::REASON_UNKNOWN, $block['reason'], $language . ' ' . $key);
                    }
                }
                $used += count($template['conditions']);
            }
            self::assertGreaterThanOrEqual(5, $used, $language);
        }
    }
}
