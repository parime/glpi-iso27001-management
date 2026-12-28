<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\Context\ContextItemRules;
use GlpiPlugin\Grcmanager\Services\Privacy\DataDisclosureRules as Rules;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterExport;
use Supplier;
use Ticket;

/**
 * Issue #1899 : registre des communications de données à des tiers et aux autorités. Données fictives,
 * aucun libellé comparé.
 */
final class DataDisclosureTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @param array<string, mixed> $input */
    private function disclosure(array $input = []): DataDisclosure
    {
        $item = new DataDisclosure();
        $id = (int) $item->add($input + ['entities_id' => 0, 'recipient_name' => 'PHPUnit administration fictive']);
        $this->assertGreaterThan(0, $id, 'Communication fictive enregistrée.');
        $item->getFromDB($id);

        return $item;
    }

    private function ticket(int $entity = 0): Ticket
    {
        $ticket = new Ticket();
        $id = (int) $ticket->add([
            'name' => 'PHPUnit réquisition fictive', 'content' => 'Demande fictive', 'entities_id' => $entity,
        ]);
        $this->assertGreaterThan(0, $id);
        $ticket->getFromDB($id);

        return $ticket;
    }

    public function testRecipientIsKeptWhenTheSupplierDisappears(): void
    {
        $this->assertFalse((new DataDisclosure())->add(['entities_id' => 0]), 'Sans destinataire : refusée.');

        $supplier = new Supplier();
        $supplierId = (int) $supplier->add(['name' => 'PHPUnit partenaire fictif', 'entities_id' => 0]);
        $item = $this->disclosure([
            'recipient_type' => Rules::RECIPIENT_SUPPLIER, 'suppliers_id' => $supplierId, 'recipient_name' => '',
        ]);
        $id = (int) $item->getID();
        $this->assertSame($supplierId, (int) $item->fields['suppliers_id']);
        $this->assertSame('PHPUnit partenaire fictif', $item->fields['recipient_name']);
        $this->assertStringContainsString('PHPUnit partenaire fictif', $item->fields['name'], 'Intitulé proposé.');

        // Le nom suit le fournisseur choisi, pas une saisie contradictoire.
        $this->assertTrue($item->update(['id' => $id, 'recipient_name' => 'Autre nom']));
        $item->getFromDB($id);
        $this->assertSame('PHPUnit partenaire fictif', $item->fields['recipient_name']);

        $supplier->delete(['id' => $supplierId], true);
        $this->assertTrue($item->update(['id' => $id, 'means' => 'Portail sécurisé fictif']));
        $item->getFromDB($id);
        $this->assertSame('PHPUnit partenaire fictif', $item->fields['recipient_name']);

        // Changer de type retire le lien.
        $this->assertTrue($item->update([
            'id' => $id, 'recipient_type' => Rules::RECIPIENT_OTHER, 'recipient_name' => 'Notaire fictif',
        ]));
        $item->getFromDB($id);
        $this->assertSame(0, (int) $item->fields['suppliers_id']);
        $this->assertSame('Notaire fictif', $item->fields['recipient_name']);
    }

    public function testAuthorityComesFromTheOfficialContactsOnly(): void
    {
        $party = [
            'kind' => ContextItemRules::KIND_PARTY, 'party_type' => 'authority', 'entities_id' => 0,
            'contact_category' => 'supervisory_authority',
        ];
        $contactId = (int) (new ContextItem())->add($party + [
            'name' => 'PHPUnit autorité fictive', 'is_official_contact' => 1,
        ]);
        $otherId = (int) (new ContextItem())->add($party + [
            'name' => 'PHPUnit partie intéressée', 'is_official_contact' => 0,
        ]);
        $item = $this->disclosure([
            'recipient_type' => Rules::RECIPIENT_AUTHORITY, DataDisclosure::CONTACT_FK => $contactId,
        ]);
        $this->assertSame('PHPUnit autorité fictive', $item->fields['recipient_name']);
        $this->assertFalse((new DataDisclosure())->add([
            'entities_id' => 0, 'recipient_type' => Rules::RECIPIENT_AUTHORITY, 'recipient_name' => 'x',
            DataDisclosure::CONTACT_FK => $otherId,
        ]), 'Partie intéressée qui n\'est pas un contact officiel : refusée.');
    }

    public function testDecisionIsNeverMadeByThePlugin(): void
    {
        $item = $this->disclosure(['date_disclosed' => '2026-02-10']);
        $id = (int) $item->getID();
        $this->assertSame('pending', $item->fields['decision']);
        $this->assertSame('pending', $item->fields['subjects_decision']);
        $this->assertSame('not_applicable', $item->fields['customer_decision']);
        $this->assertSame(0, (int) $item->fields['users_id_validator']);

        $this->assertFalse($item->update(['id' => $id, 'decision' => 'approved']), 'Ni auteur ni date.');
        $this->assertTrue($item->update([
            'id' => $id, 'decision' => 'approved', 'users_id_validator' => 2, 'decision_date' => '2026-02-09',
        ]));
        $item->getFromDB($id);
        $this->assertFalse($item->update([
            'id' => $id, 'decision' => 'refused', 'decision_reason' => 'Motif fictif',
        ]), 'Refusée alors que les données sont parties.');
        $this->assertTrue($item->update([
            'id' => $id, 'decision' => 'refused', 'decision_reason' => 'Motif fictif', 'date_disclosed' => '',
        ]));
        $item->getFromDB($id);
        $this->assertNull($item->fields['date_disclosed']);
        $this->assertSame(Rules::STATE_REFUSED, DataDisclosure::stateOf($item->fields)['state']);
    }

    public function testTicketIsProposedAndNeverChanged(): void
    {
        $ticket = $this->ticket();
        $ticketId = (int) $ticket->getID();
        $prefill = DataDisclosure::prefillFromTicket($ticketId);
        $this->assertSame($ticketId, $prefill['tickets_id']);
        $this->assertSame('PHPUnit réquisition fictive', $prefill['name']);
        $this->assertSame(0, countElementsInTable(DataDisclosure::getTable(), ['tickets_id' => $ticketId]));

        ob_start();
        try {
            (new DataDisclosure())->showForm(0, ['tickets_id' => $ticketId]);
        } finally {
            $form = (string) ob_get_clean();
        }
        $this->assertStringContainsString('PHPUnit réquisition fictive', $form);
        $this->assertStringContainsString('name="decision_reason"', $form);

        $item = $this->disclosure($prefill);
        $id = (int) $item->getID();
        $this->assertSame($ticketId, (int) $item->fields['tickets_id']);
        $this->assertTrue($item->update(['id' => $id, 'tickets_id' => 0, 'means' => 'x']));
        $item->getFromDB($id);
        $this->assertSame($ticketId, (int) $item->fields['tickets_id'], 'Le ticket d\'origine ne change pas.');

        ob_start();
        try {
            $this->assertTrue(DataDisclosure::displayTabContentForItem($ticket));
        } finally {
            $tab = (string) ob_get_clean();
        }
        $this->assertStringContainsString(DataDisclosure::getFormURLWithID($id), $tab);

        $after = new Ticket();
        $after->getFromDB($ticketId);
        $this->assertSame($ticket->fields, $after->fields, 'Ticket inchangé.');

        $after->delete(['id' => $ticketId], true);
        $this->assertTrue($item->getFromDB($id), 'La communication reste au registre.');
        $this->assertSame(0, (int) $item->fields['tickets_id']);
    }

    public function testNothingIsVisibleWithoutTheRight(): void
    {
        $ticket = $this->ticket();
        $item = $this->disclosure(['tickets_id' => (int) $ticket->getID(), 'recipient_type' => 'authority']);
        $id = (int) $item->getID();
        $documentId = (int) (new Document())->add(['name' => 'PHPUnit réquisition signée', 'entities_id' => 0]);
        (new Document_Item())->add([
            'documents_id' => $documentId, 'itemtype' => DataDisclosure::class, 'items_id' => $id,
        ]);
        $this->assertTrue(RestrictedDocument::canReadSource($documentId));
        $this->assertNotSame('', (new DataDisclosure())->getTabNameForItem($ticket));
        $this->assertNotNull(DataDisclosure::evidence('A.5.34'));
        $this->assertNull(DataDisclosure::evidence('A.5.1'));
        $logged = static fn (): int => countElementsInTable(
            AuditLog::getTable(),
            AuditLog::criteria(AuditLog::filtersFrom([])) + ['itemtype' => DataDisclosure::class, 'items_id' => $id]
        );
        $this->assertGreaterThan(0, $logged(), 'Création tracée.');

        $_SESSION['glpiactiveprofile'][DataDisclosure::RIGHTNAME] = 0;
        $this->assertFalse(DataDisclosure::canView());
        $this->assertSame(0, $logged(), 'Journal d\'audit : lignes masquées sans le droit.');
        $this->assertFalse((new DataDisclosure())->can($id, READ));
        $this->assertFalse(DataDisclosure::getMenuContent());
        $this->assertNull(DataDisclosure::evidence('A.5.34'), 'Pas même un nombre.');
        $this->assertSame([], DataDisclosure::registerRows());
        $this->assertSame('', (new DataDisclosure())->getTabNameForItem($ticket));
        ob_start();
        $shown = DataDisclosure::displayTabContentForItem($ticket);
        $html = (string) ob_get_clean();
        $this->assertFalse($shown);
        $this->assertSame('', $html);
        $this->assertFalse(RestrictedDocument::canReadSource($documentId), 'Pièce jointe refusée.');

        global $CFG_GLPI;
        $this->assertNotContains(DataDisclosure::class, $CFG_GLPI['globalsearch_types'] ?? []);
    }

    public function testRegisterFollowsTheEntitiesAndTheReadableActivities(): void
    {
        $activity = new ProcessingActivity();
        $activityId = (int) $activity->add(['name' => 'PHPUnit paie', 'entities_id' => 0]);
        $item = $this->disclosure([
            'name' => '=PHPUnit formule', 'data_subjects' => ['employees', 'inconnu'], 'subjects_count' => '1 200',
            DataDisclosure::LISTS_MARKER => 1, DataDisclosure::ACTIVITIES_FIELD => [$activityId, 999999],
        ]);
        $id = (int) $item->getID();
        $this->assertSame('["employees"]', $item->fields['data_subjects']);
        $this->assertSame([$activityId], DataDisclosure::getActivityIds($id));

        $rows = array_values(array_filter(
            DataDisclosure::registerRows(),
            static fn (array $row): bool => $row['id'] === (string) $id
        ));
        $this->assertCount(1, $rows);
        $this->assertSame(array_keys(DataDisclosure::registerColumns()), array_keys($rows[0]));
        $this->assertSame('PHPUnit paie', $rows[0]['activities']);
        $this->assertSame('1200', $rows[0]['subjects_count']);
        $csv = RegisterExport::csv(DataDisclosure::registerColumns(), $rows);
        $this->assertStringContainsString("'=PHPUnit formule", $csv, 'Formule neutralisée.');

        $childId = $this->createTestEntity(0, 'PHPUnit filiale communications');
        $child = $this->disclosure(['entities_id' => $childId]);
        $_SESSION['glpiactiveentities'] = [$childId];
        $_SESSION['glpiactiveentities_string'] = "'" . $childId . "'";
        $this->assertSame([(string) $child->getID()], array_column(DataDisclosure::registerRows(), 'id'));
        $this->assertFalse((new DataDisclosure())->can($id, READ));
        $this->assertSame(1, DataDisclosure::evidence('A.5.34')['total'] ?? null);

        $_SESSION['glpiactiveentities'] = $this->session['glpiactiveentities'];
        $_SESSION['glpiactiveentities_string'] = $this->session['glpiactiveentities_string'];
        $activity->delete(['id' => $activityId], true);
        $this->assertSame([], DataDisclosure::getActivityIds($id));
    }

    public function testExpiredEntriesAreReportedNotDeleted(): void
    {
        $item = $this->disclosure(['name' => 'PHPUnit ancienne communication', 'date_disclosed' => '2001-01-01']);
        $overview = static function (): string {
            ob_start();
            DataDisclosure::showOverview();

            return (string) ob_get_clean();
        };
        DataDisclosure::saveRetention(0);
        $this->assertStringNotContainsString('PHPUnit ancienne communication', $overview());
        $this->assertTrue(DataDisclosure::saveRetention('5'));
        $this->assertSame(5, DataDisclosure::retentionYears());
        $this->assertStringContainsString('PHPUnit ancienne communication', $overview());
        $this->assertTrue($item->getFromDB((int) $item->getID()), 'Signalée, jamais supprimée.');
    }
}
