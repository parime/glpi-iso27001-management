<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1783 (lots 2 et 3) : recherche plein texte dans le texte approuvé, extrait du passage
 * trouvé, classification de confidentialité. Données fictives (« Orion Andina »), aucun libellé
 * traduit n'est comparé.
 */
final class PolicyLibraryFullTextTest extends TestCase
{
    /**
     * @return list<array{code: string, title: string, text: string}>
     */
    private static function entries(): array
    {
        return [
            [
                'code'  => 'POL-SI-004',
                'title' => 'Politique de cryptographie et de gestion des clés',
                'text'  => "Objectif : définir où et comment l'information est chiffrée.\n"
                    . 'Au repos : CHIFFREMENT du disque.',
            ],
            [
                'code'  => 'POL-SH-001',
                'title' => 'Politique de sécurité et d\'hygiène au travail',
                'text'  => 'Deux exercices d\'évacuation sont réalisés par an.',
            ],
            [
                'code'  => 'POL-CHIFFR',
                'title' => 'Chiffrement des sauvegardes',
                'text'  => 'Sans rapport.',
            ],
        ];
    }

    public function testFullTextIgnoresCaseAndAccents(): void
    {
        $found = PolicyLibraryRules::search(self::entries(), 'evacuation');
        $this->assertSame(['POL-SH-001'], array_column($found, 'code'));
        $found = PolicyLibraryRules::search(self::entries(), 'ÉVACUATION realises');
        $this->assertSame(['POL-SH-001'], array_column($found, 'code'));
        $this->assertSame([], PolicyLibraryRules::search(self::entries(), 'inexistant'));
    }

    public function testCodeAndNameMatchesComeFirst(): void
    {
        // « chiffrement » : dans le nom de POL-CHIFFR, seulement dans le texte de POL-SI-004.
        $found = PolicyLibraryRules::search(self::entries(), 'chiffrement');
        $this->assertSame(['POL-CHIFFR', 'POL-SI-004'], array_column($found, 'code'));
    }

    public function testEveryWordMustBeSomewhere(): void
    {
        // Un mot dans le nom, l'autre dans le texte.
        $found = PolicyLibraryRules::search(self::entries(), 'cryptographie disque');
        $this->assertSame(['POL-SI-004'], array_column($found, 'code'));
    }

    public function testEntriesWithoutTextStillWork(): void
    {
        $entries = [['code' => 'A-1', 'title' => 'Orion1783']];
        $this->assertSame($entries, PolicyLibraryRules::search($entries, 'orion1783'));
        $this->assertSame([], PolicyLibraryRules::search($entries, 'texte'));
    }

    public function testExcerptKeepsTheWordAsWritten(): void
    {
        $excerpt = PolicyLibraryRules::excerpt(self::entries()[0]['text'], 'chiffrement');
        $this->assertNotNull($excerpt);
        $this->assertSame('CHIFFREMENT', $excerpt['match']);
        $this->assertStringEndsWith('Au repos : ', $excerpt['before']);
        $this->assertSame(' du disque.', $excerpt['after']);
        // Retours à la ligne réduits à une espace.
        $this->assertStringNotContainsString("\n", $excerpt['before']);

        $excerpt = PolicyLibraryRules::excerpt('Plan d\'évacuation du site', 'EVACUATION');
        $this->assertSame('évacuation', $excerpt['match']);
        $this->assertSame('Plan d\'', $excerpt['before']);
    }

    public function testExcerptIsCutAroundTheWord(): void
    {
        $text = str_repeat('alpha ', 40) . 'cible ' . str_repeat('omega ', 40);
        $excerpt = PolicyLibraryRules::excerpt($text, 'cible', 30);
        $this->assertNotNull($excerpt);
        $this->assertSame('cible', $excerpt['match']);
        $this->assertStringStartsWith('…', $excerpt['before']);
        $this->assertStringEndsWith('…', $excerpt['after']);
        $this->assertLessThanOrEqual(31, mb_strlen($excerpt['before']));
        $this->assertLessThanOrEqual(31, mb_strlen($excerpt['after']));
        // Coupé entre deux mots, jamais au milieu d'un mot.
        $this->assertSame('… ', mb_substr($excerpt['before'], 0, 1) . ' ');
        $this->assertStringNotContainsString('lpha', str_replace('alpha', '', $excerpt['before']));
    }

    public function testExcerptReturnsRawTextForTheTemplateToEscape(): void
    {
        $excerpt = PolicyLibraryRules::excerpt('Avant <script>alert(1)</script> mot-clé après', 'mot-cle');
        $this->assertNotNull($excerpt);
        // Texte brut, sans balise ajoutée : le gabarit l'échappe et met le terme dans <mark>.
        $this->assertSame('mot-clé', $excerpt['match']);
        $this->assertStringContainsString('<script>', $excerpt['before']);
        $this->assertStringNotContainsString('<mark>', implode('', $excerpt));
    }

    public function testNoExcerptWithoutMatch(): void
    {
        $this->assertNull(PolicyLibraryRules::excerpt('Texte quelconque', 'absent'));
        $this->assertNull(PolicyLibraryRules::excerpt('', 'mot'));
        $this->assertNull(PolicyLibraryRules::excerpt('Texte', '   '));
        $this->assertTrue(PolicyLibraryRules::textMatches('Gestion des Clés', 'cles'));
        $this->assertFalse(PolicyLibraryRules::textMatches('Gestion des clés', 'fournisseurs'));
    }

    public function testConfidentialityDefaultsToInternal(): void
    {
        $this->assertSame('internal', PolicyLibraryRules::sanitizeConfidentiality(null));
        $this->assertSame('internal', PolicyLibraryRules::sanitizeConfidentiality('confidential'));
        $this->assertSame('internal', PolicyLibraryRules::sanitizeConfidentiality(['public']));
        $this->assertSame('public', PolicyLibraryRules::sanitizeConfidentiality('public'));
        $this->assertSame('restricted', PolicyLibraryRules::sanitizeConfidentiality('restricted'));
    }

    public function testVisibilityByClassification(): void
    {
        foreach (PolicyLibraryRules::CONFIDENTIALITIES as $classification) {
            // Destinataire de la diffusion : toujours.
            $this->assertTrue(PolicyLibraryRules::isVisible($classification, true, false, false));
        }
        // Publique : toute personne connectée de l'entité.
        $this->assertTrue(PolicyLibraryRules::isVisible('public', false, true, false));
        $this->assertFalse(PolicyLibraryRules::isVisible('public', false, false, false));
        // Interne : destinataires seulement, même pour un gestionnaire.
        $this->assertFalse(PolicyLibraryRules::isVisible('internal', false, true, true));
        // Restreinte : destinataires et gestionnaires.
        $this->assertTrue(PolicyLibraryRules::isVisible('restricted', false, true, true));
        $this->assertFalse(PolicyLibraryRules::isVisible('restricted', false, true, false));
        // Valeur inconnue : interne.
        $this->assertFalse(PolicyLibraryRules::isVisible('unknown', false, true, true));
    }
}
