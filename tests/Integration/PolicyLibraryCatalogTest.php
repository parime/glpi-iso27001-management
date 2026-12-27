<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyConsultation;
use GlpiPlugin\Grcmanager\PolicyLibrary;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Group;

/**
 * Issue #1783 (lots 2 à 4) : catalogue par type, recherche plein texte, classification de
 * confidentialité et journal de consultation de « Mes politiques ».
 *
 * Le public est appliqué avant la recherche : un non-destinataire qui cherche un mot présent
 * seulement dans une politique qui ne lui est pas destinée ne la voit ni en résultat, ni dans les
 * compteurs par type, ni en suggestion, ni en extrait. Données fictives ; seuls des identifiants,
 * codes, mots de test et attributs HTML sont comparés (aucun libellé traduit).
 */
final class PolicyLibraryCatalogTest extends GrcmanagerIntegrationTestCase
{
    /** Mot présent seulement dans le texte de la politique fournisseurs. */
    private const SECRET_WORD = 'Fournizzeurq';

    /**
     * Politique approuvée ; diffusée à un groupe si des membres sont donnés.
     *
     * @param list<int>             $members
     * @param array<string, mixed>  $fields
     */
    private function policy(string $code, string $text, array $members, array $fields = []): Policy
    {
        global $DB;

        $policy = new Policy();
        $id = (int) $policy->add($fields + [
            'title'                => 'PHPUnit 1783 ' . $code,
            'code'                 => $code,
            'version'              => '1.0',
            'status'               => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'        => date('Y-m-d'),
            'description'          => $text,
            'acknowledgement_days' => 15,
            '_policy_approval'     => true,
        ]);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);
        if ($members !== []) {
            $groupId = (int) (new Group())->add(['name' => 'PHPUnit 1783 ' . $code, 'entities_id' => 0]);
            foreach ($members as $usersId) {
                $DB->insert('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $usersId]);
            }
            $this->assertTrue(PolicyAcknowledgement::addAudience($id, 'Group', $groupId));
            $this->assertGreaterThan(0, PolicyAcknowledgement::launch($policy, 2));
        }

        return $policy;
    }

    /**
     * @return array{alice: int, bob: int, oscar: int, general: Policy, health: Policy, supplier: Policy}
     */
    private function library(): array
    {
        $alice = $this->createTestUser('Alice', 'Catalogue1783');
        $bob = $this->createTestUser('Bob', 'Catalogue1783');
        $oscar = $this->createTestUser('Oscar', 'Catalogue1783');
        $general = $this->policy('TST-1783-PSSI', 'Protéger la disponibilité. Évacuation des locaux.', [$alice, $bob], [
            'policy_type' => 'information_security',
        ]);
        $health = $this->policy('TST-1783-HS', 'Exercices d\'évacuation deux fois par an.', [$alice], [
            'policy_type' => 'health_safety',
        ]);
        // Politique fournisseurs : destinée à Bob seulement, même type que la politique générale.
        $supplier = $this->policy('TST-1783-FRN', 'Tout ' . self::SECRET_WORD . ' critique est évalué.', [$bob], [
            'policy_type' => 'information_security',
        ]);

        return compact('alice', 'bob', 'oscar', 'general', 'health', 'supplier');
    }

    private function render(int $usersId, string $query, string $group = ''): string
    {
        ob_start();
        PolicyLibrary::show($usersId, $query, $group);

        return (string) ob_get_clean();
    }

    private function renderOne(int $usersId, int $policyId): string
    {
        ob_start();
        try {
            PolicyLibrary::showOne($usersId, $policyId);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /** Nombre affiché pour un type dans le filtre (« Libellé (n) »). */
    private static function typeCount(string $html, string $type): ?int
    {
        if (!preg_match('#<option value="' . preg_quote($type, '#') . '"[^>]*>[^<]*\((\d+)\)</option>#', $html, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    public function testCatalogueGroupsAndFiltersAfterTheAudience(): void
    {
        $data = $this->library();

        $html = $this->render($data['alice'], '');
        // Alice : une politique par type ; jamais la politique fournisseurs dans les compteurs.
        $this->assertSame(1, self::typeCount($html, 'information_security'));
        $this->assertSame(1, self::typeCount($html, 'health_safety'));
        $this->assertStringContainsString('data-group="information_security"', $html);
        $this->assertStringContainsString('data-group="health_safety"', $html);

        $html = $this->render($data['alice'], '', 'information_security');
        $this->assertStringContainsString('data-policy="' . $data['general']->getID() . '"', $html);
        // La politique santé et sécurité reste en suggestion (elle est destinée à Alice), pas en résultat.
        $this->assertStringNotContainsString('data-policy="' . $data['health']->getID() . '"', $html);
        $this->assertStringNotContainsString('TST-1783-FRN', $html);

        // Bob : deux politiques de sécurité de l'information, un seul type (pas de filtre à choisir).
        $html = $this->render($data['bob'], '');
        $this->assertStringContainsString('data-group="information_security"', $html);
        $this->assertSame(2, substr_count($html, 'data-policy='));
        $this->assertStringNotContainsString('id="grc-policylibrary-type"', $html);

        // Un type sans politique pour la personne : aucun résultat, rien d'autre ne fuit.
        $html = $this->render($data['alice'], '', 'quality');
        $this->assertStringContainsString('id="grc-policylibrary-noresult"', $html);
        $this->assertStringNotContainsString('data-policy=', $html);
    }

    public function testFullTextNeverRevealsAPolicyNotMeantForThePerson(): void
    {
        $data = $this->library();

        foreach ([self::SECRET_WORD, strtoupper(self::SECRET_WORD), 'critique ' . self::SECRET_WORD] as $query) {
            $this->assertSame([], PolicyLibraryRules::search(PolicyLibrary::getEntries($data['alice']), $query));
            $html = $this->render($data['alice'], $query);
            $this->assertStringContainsString('id="grc-policylibrary-noresult"', $html);
            $this->assertStringNotContainsString('TST-1783-FRN', $html);
            $this->assertStringNotContainsString('<mark>', $html);
            $this->assertStringNotContainsString('grc-policylibrary-excerpt', $html);
            // Compteurs : aucun type n'en compte une.
            $this->assertNull(self::typeCount($html, 'information_security'));
            $this->assertStringNotContainsString('<option value="TST-1783-FRN"', $html);
            // Oscar, à qui rien n'est destiné, ne voit rien non plus.
            $html = $this->render($data['oscar'], $query);
            $this->assertStringNotContainsString('TST-1783-FRN', $html);
            $this->assertStringNotContainsString(self::SECRET_WORD, str_replace($query, '', $html));
        }

        // Bob, destinataire, la trouve par un mot de son texte, avec l'extrait.
        $html = $this->render($data['bob'], strtolower(self::SECRET_WORD));
        $this->assertStringContainsString('TST-1783-FRN', $html);
        $this->assertStringContainsString('<mark>' . self::SECRET_WORD . '</mark>', $html);
    }

    public function testFullTextIgnoresAccentsAndShowsAnEscapedExcerpt(): void
    {
        $data = $this->library();
        $found = PolicyLibraryRules::search(PolicyLibrary::getEntries($data['alice']), 'EVACUATION');
        $this->assertEqualsCanonicalizing(
            [$data['general']->getID(), $data['health']->getID()],
            array_column($found, 'policies_id')
        );

        $trap = $this->policy(
            'TST-1783-XSS',
            'Avant <img src=x onerror=alert(1)> motpiege1783 après',
            [$data['alice']]
        );
        $html = $this->render($data['alice'], 'motpiege1783');
        $this->assertStringContainsString('data-policy="' . $trap->getID() . '"', $html);
        $this->assertStringContainsString('<mark>motpiege1783</mark>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
    }

    public function testClassificationDecidesWhoSeesWithoutDistribution(): void
    {
        $data = $this->library();
        $oscar = $data['oscar'];
        $public = $this->policy('TST-1783-PUB', 'Texte public.', [], ['confidentiality' => 'public']);
        $internal = $this->policy('TST-1783-INT', 'Texte interne.', [], ['confidentiality' => 'internal']);
        $restricted = $this->policy('TST-1783-RES', 'Texte restreint.', [], ['confidentiality' => 'restricted']);
        $owned = $this->policy('TST-1783-OWN', 'Texte restreint du responsable.', [], [
            'confidentiality' => 'restricted',
            'users_id'        => $oscar,
        ]);

        $ids = array_column(PolicyLibrary::getEntries($oscar), 'policies_id');
        $this->assertContains($public->getID(), $ids);
        $this->assertNotContains($internal->getID(), $ids);
        $this->assertNotContains($restricted->getID(), $ids);
        // Restreinte : son responsable (gestionnaire) la voit.
        $this->assertContains($owned->getID(), $ids);
        $entry = array_values(array_filter(
            PolicyLibrary::getEntries($oscar),
            static fn (array $e): bool => $e['policies_id'] === $public->getID()
        ))[0];
        $this->assertSame(PolicyLibraryRules::ACK_NOT_SENT, $entry['ack_state']);

        // Restreinte : le droit de modifier les politiques de la session en fait un gestionnaire.
        $this->assertContains($restricted->getID(), array_column(PolicyLibrary::getEntries(2), 'policies_id'));
        $this->assertNotContains($internal->getID(), array_column(PolicyLibrary::getEntries(2), 'policies_id'));

        // La recherche plein texte suit la même règle.
        $this->assertSame([], PolicyLibraryRules::search(PolicyLibrary::getEntries($oscar), 'interne'));
        $this->assertTrue(PolicyLibrary::isReadable($public->getID(), $oscar));
        $this->assertFalse(PolicyLibrary::isReadable($internal->getID(), $oscar));
        $this->assertFalse(PolicyLibrary::isReadable($restricted->getID(), $oscar));

        // Destinataire d'une politique restreinte : il la voit.
        $bobIds = array_column(PolicyLibrary::getEntries($data['bob']), 'policies_id');
        $this->assertContains($data['supplier']->getID(), $bobIds);

        // Retirée : plus visible, même publique.
        $public->update(['id' => $public->getID(), 'status' => PolicyLifecycle::STATUS_ARCHIVED]);
        $this->assertFalse(PolicyLibrary::isReadable($public->getID(), $oscar));
    }

    public function testDefaultClassificationKeepsTheFirstBatchBehaviour(): void
    {
        $data = $this->library();
        $this->assertSame(
            PolicyLibraryRules::CONFIDENTIALITY_INTERNAL,
            $data['general']->fields['confidentiality']
        );
        $this->assertSame(0, (int) $data['general']->fields['log_consultations']);
        $oscarIds = array_column(PolicyLibrary::getEntries($data['oscar']), 'policies_id');
        foreach (['general', 'health', 'supplier'] as $key) {
            $this->assertNotContains($data[$key]->getID(), $oscarIds);
        }
        // Valeur inconnue : ramenée à interne.
        $data['general']->update(['id' => $data['general']->getID(), 'confidentiality' => 'everyone']);
        $this->assertSame(PolicyLibraryRules::CONFIDENTIALITY_INTERNAL, $data['general']->fields['confidentiality']);
    }

    public function testReadingPageIsRefusedToANonRecipient(): void
    {
        $data = $this->library();
        $this->expectException(AccessDeniedHttpException::class);
        $this->renderOne($data['alice'], $data['supplier']->getID());
    }

    public function testConsultationLogOnlyWhenTicked(): void
    {
        $data = $this->library();
        $policyId = $data['general']->getID();

        // Case décochée : aucune ligne, ni à l'ouverture ni par l'appel direct.
        $html = $this->renderOne($data['alice'], $policyId);
        $this->assertStringContainsString('data-policy="' . $policyId . '"', $html);
        $this->assertSame(0, PolicyConsultation::countFor($policyId));
        $this->assertFalse(PolicyConsultation::recordIfEnabled($policyId, $data['alice']));

        $this->assertTrue($data['general']->update(['id' => $policyId, 'log_consultations' => 1]));

        // Liste : ni texte ni extrait d'une politique au journal, et rien n'est noté.
        $html = $this->render($data['alice'], 'disponibilite');
        $this->assertStringNotContainsString('Protéger la disponibilité', $html);
        $this->assertStringContainsString('grc-policylibrary-read', $html);
        $this->assertStringContainsString('grc-policylibrary-intext', $html);
        $this->assertSame(0, PolicyConsultation::countFor($policyId));

        // Ouverture de la page de lecture : une ligne, avec la personne et la version.
        $html = $this->renderOne($data['alice'], $policyId);
        $this->assertStringContainsString('Protéger la disponibilité', $html);
        $this->assertSame(1, PolicyConsultation::countFor($policyId));
        $this->assertSame(1, countElementsInTable(PolicyConsultation::getTable(), [
            'plugin_grcmanager_policies_id' => $policyId,
            'users_id'                      => $data['alice'],
            'version'                       => '1.0',
        ]));

        // Décochée à nouveau : plus rien n'est noté ; le journal passé reste lisible.
        $this->assertTrue($data['general']->update(['id' => $policyId, 'log_consultations' => 0]));
        $this->renderOne($data['alice'], $policyId);
        $this->assertSame(1, PolicyConsultation::countFor($policyId));

        // Purge de la politique : journal supprimé (données personnelles).
        $this->assertTrue($data['general']->delete(['id' => $policyId], true));
        $this->assertSame(0, PolicyConsultation::countFor($policyId));
    }

    public function testTypeIsSavedAsPlainText(): void
    {
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'       => 'PHPUnit 1783 type',
            'status'      => PolicyLifecycle::STATUS_DRAFT,
            'policy_type' => '<b>Achats</b>',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertSame('Achats', $policy->fields['policy_type']);
        $policy->update(['id' => $id, 'policy_type' => '']);
        $this->assertNull($policy->fields['policy_type']);
        $this->assertSame(PolicyCatalogRules::GROUP_OTHER, PolicyCatalogRules::groupOf('policy', ''));
    }

    /**
     * Mesure : 200 politiques publiques avec un texte de taille réaliste, recherche plein texte et
     * rendu de la page. Le temps est écrit sur la sortie d'erreur (repris dans la PR).
     */
    public function testTwoHundredPoliciesStayFast(): void
    {
        global $DB;

        $paragraph = str_repeat('Les accès sont accordés selon le minimum nécessaire et revus deux fois par an. ', 40);
        for ($i = 1; $i <= 200; $i++) {
            $DB->insert(Policy::getTable(), [
                'title'           => 'PHPUnit 1783 perf ' . $i,
                'code'            => 'TST-1783-P' . $i,
                'version'         => '1.0',
                'status'          => PolicyLifecycle::STATUS_APPROVED,
                'approval_date'   => date('Y-m-d'),
                'description'     => $paragraph . ($i === 137 ? ' motperf1783 ' : '') . $paragraph,
                'approved_text'   => $paragraph . ($i === 137 ? ' motperf1783 ' : '') . $paragraph,
                'confidentiality' => 'public',
                'entities_id'     => 0,
                'is_recursive'    => 1,
            ]);
        }
        $usersId = $this->createTestUser('Perf', 'Catalogue1783');

        $start = hrtime(true);
        $entries = PolicyLibrary::getEntries($usersId);
        $found = PolicyLibraryRules::search($entries, 'motperf1783');
        $html = $this->render($usersId, 'motperf1783');
        $elapsed = (hrtime(true) - $start) / 1e6;

        $this->assertGreaterThanOrEqual(200, count($entries));
        $this->assertSame(['TST-1783-P137'], array_column($found, 'code'));
        $this->assertStringContainsString('<mark>motperf1783</mark>', $html);

        // Pire cas : toute la bibliothèque affichée, sans recherche.
        $start = hrtime(true);
        $all = $this->render($usersId, '');
        $elapsedAll = (hrtime(true) - $start) / 1e6;
        $this->assertGreaterThanOrEqual(200, substr_count($all, 'grc-policylibrary-entry'));

        fwrite(STDERR, sprintf(
            "\n[#1783] 200 politiques : recherche plein texte (liste, recherche, rendu) %.0f ms ; "
                . "bibliothèque entière sans recherche %.0f ms\n",
            $elapsed,
            $elapsedAll
        ));
        $this->assertLessThan(10000, $elapsed);
        $this->assertLessThan(20000, $elapsedAll);
    }
}
