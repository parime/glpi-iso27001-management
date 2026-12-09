<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditionalText as Text;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1429 : conditions « module » et « entité », blocs d'entité en attente (repères gardés pour
 * être résolus selon l'entité du lecteur), nombre de blocs masqués.
 */
final class PolicyConditionalTextEntityTest extends TestCase
{
    private const STATE = [
        'framework:nis2'        => true,
        'module:trust_center'   => true,
        'module:ai_systems'     => false,
        'entity:3'              => true,
        'entity_tree:1'         => true,
    ];

    public function testModuleAndEntityMarkersAreParsed(): void
    {
        self::assertSame(
            ['kind' => 'open', 'type' => 'module', 'key' => 'trust_center', 'negated' => false],
            Text::parseLine('[[if module:trust_center]]')
        );
        self::assertSame(
            ['kind' => 'open', 'type' => 'entity_tree', 'key' => '12', 'negated' => true],
            Text::parseLine('[[if not entity_tree:12]]')
        );
        self::assertSame(
            ['kind' => 'open', 'type' => 'entity', 'key' => '0', 'negated' => false],
            Text::parseLine('[[if entity:0]]')
        );
        self::assertSame(['kind' => 'text'], Text::parseLine('[[if group:4]]'));
        self::assertSame('[[if entity_tree:5]]', Text::openMarker(Text::TYPE_ENTITY_TREE, '5'));
    }

    public function testModuleConditionsAndHiddenCount(): void
    {
        $text = "Intro.\n[[if module:trust_center]]\nTrust.\n[[endif]]\n[[if module:ai_systems]]\nAI.\n"
            . "[[if framework:nis2]]\nNested.\n[[endif]]\n[[endif]]\n[[if module:unknown_module]]\nX.\n[[endif]]";
        $result = Text::render($text, self::STATE);

        self::assertSame("Intro.\nTrust.", $result['text']);
        self::assertSame(
            [Text::REASON_SHOWN, Text::REASON_HIDDEN, Text::REASON_PARENT_HIDDEN, Text::REASON_UNKNOWN],
            array_column($result['blocks'], 'reason')
        );
        // Le bloc imbriqué dans un bloc masqué n'est pas compté deux fois.
        self::assertSame(2, Text::hiddenCount($result['blocks']));
    }

    public function testEntityBlocksResolvedWithTheState(): void
    {
        $text = "A.\n[[if entity:3]]\nThree.\n[[endif]]\n[[if not entity_tree:1]]\nOutside one.\n[[endif]]\nZ.";

        self::assertSame("A.\nThree.\nZ.", Text::renderText($text, self::STATE));
    }

    public function testDeferredEntityBlocksKeepTheirMarkers(): void
    {
        $text = "A.\n[[if framework:nis2]]\nNIS2.\n[[if entity:3]]\nThree.\n[[endif]]\n[[endif]]\n"
            . "[[if module:ai_systems]]\n[[if not entity_tree:1]]\nHidden.\n[[endif]]\n[[endif]]\n"
            . "[[if entity:9]]\nNine.";
        $result = Text::render($text, self::STATE, Text::ENTITY_TYPES);

        self::assertSame(
            "A.\nNIS2.\n[[if entity:3]]\nThree.\n[[endif]]\n[[if entity:9]]\nNine.\n[[endif]]",
            $result['text'],
            'bloc d\'entité visible gardé avec ses repères, fermé à la fin s\'il ne l\'était pas'
        );
        self::assertSame(
            [
                Text::REASON_SHOWN, Text::REASON_DEFERRED, Text::REASON_HIDDEN,
                Text::REASON_PARENT_HIDDEN, Text::REASON_DEFERRED,
            ],
            array_column($result['blocks'], 'reason')
        );
        self::assertSame(1, Text::hiddenCount($result['blocks']), 'un bloc en attente n\'est pas masqué');

        // Résolution ultérieure selon l'entité du lecteur : seul le texte des entités reste à trancher.
        self::assertSame(
            "A.\nNIS2.\nThree.",
            Text::renderText($result['text'], ['entity:3' => true, 'entity:9' => false])
        );
    }

    public function testDocumentLines(): void
    {
        self::assertSame(
            [
                ['kind' => 'text', 'text' => 'A.'],
                ['kind' => 'open', 'type' => 'entity', 'key' => '3', 'negated' => false],
                ['kind' => 'text', 'text' => 'Three.'],
                ['kind' => 'close'],
            ],
            Text::lines("A.\n[[if entity:3]]\nThree.\n[[endif]]")
        );
    }
}
