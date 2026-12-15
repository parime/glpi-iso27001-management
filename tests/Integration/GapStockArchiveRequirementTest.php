<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\RestrictedDocument;

/**
 * Issue #1587 : le stock d'écarts archivé retrouve les exigences 10.1 et 10.2 par leur identifiant
 * (plus par getFromDBByCrit(), qui ne trouvait rien dès qu'un code était présent deux fois) et ne
 * crée aucun document quand elles manquent : un document rattaché à rien n'était réservé par
 * personne. Aucune assertion ne dépend de la langue.
 */
final class GapStockArchiveRequirementTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<int> */
    private array $documents = [];

    protected function tearDown(): void
    {
        foreach ($this->documents as $documentsId) {
            (new Document())->delete(['id' => $documentsId], true);
        }
        parent::tearDown();
    }

    /** @return array<string, int> code => identifiant, lus directement */
    private static function expectedIds(): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'FROM'  => IsmsRequirement::getTable(),
                'WHERE' => ['code' => GapStockReport::CLAUSES],
                'ORDER' => ['id ASC'],
            ]) as $row
        ) {
            $ids[(string) $row['code']] ??= (int) $row['id'];
        }

        return $ids;
    }

    public function testRequirementsAreFoundByIdentifierInClauseOrder(): void
    {
        $expected = self::expectedIds();
        $this->assertCount(count(GapStockReport::CLAUSES), $expected, 'Exigences amorcées à l\'installation.');

        $ordered = [];
        foreach (GapStockReport::CLAUSES as $code) {
            $ordered[] = $expected[$code];
        }
        $this->assertSame($ordered, GapStockReport::clauseRequirementIds());
    }

    public function testArchiveIsLinkedToEachRequirementAndReserved(): void
    {
        $ids = GapStockReport::clauseRequirementIds();
        $documentsId = GapStockReport::archive(GapStockReport::filters([]));
        $this->assertGreaterThan(0, $documentsId);
        $this->documents[] = $documentsId;

        foreach ($ids as $requirementId) {
            $this->assertSame(1, countElementsInTable(Document_Item::getTable(), [
                'documents_id' => $documentsId,
                'itemtype'     => IsmsRequirement::class,
                'items_id'     => $requirementId,
            ]));
        }
        $source = RestrictedDocument::sourceOf($documentsId);
        $this->assertNotNull($source);
        $this->assertSame(GapStockReport::class, $source['itemtype']);
        $this->assertSame($ids[0], (int) $source['items_id']);
    }

    public function testNoDocumentWithoutTheRequirements(): void
    {
        global $DB;

        // Annulé par la transaction du test.
        $DB->delete(IsmsRequirement::getTable(), ['code' => GapStockReport::CLAUSES]);
        $this->assertSame([], GapStockReport::clauseRequirementIds());

        $before = countElementsInTable(Document::getTable());
        $this->assertSame(0, GapStockReport::archive(GapStockReport::filters([])));
        $this->assertSame($before, countElementsInTable(Document::getTable()));
    }
}
