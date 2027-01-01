<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Debug\Profile;
use GlpiPlugin\Grcmanager\DocumentAccess;
use GlpiPlugin\Grcmanager\DocumentDownload;
use GlpiPlugin\Grcmanager\DocumentOpening;
use GlpiPlugin\Grcmanager\DocumentState;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules as Rules;
use Session;
use Symfony\Component\HttpFoundation\RedirectResponse;

/** Issue #2056 : document qui est un lien web, ou dont le fichier n'est plus sur le disque. */
final class DocumentStateTest extends GrcmanagerIntegrationTestCase
{
    private const LINK = 'https://politiques.exemple.test/charte';

    /** @var array<string, mixed> */
    private array $savedSession = [];

    private string $file = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->file = 'TXT/phpunit-2056-' . bin2hex(random_bytes(4)) . '.txt';
        @mkdir(GLPI_DOC_DIR . '/TXT', 0o755, true);
        file_put_contents(GLPI_DOC_DIR . '/' . $this->file, 'Texte fictif');
    }

    protected function tearDown(): void
    {
        @unlink(GLPI_DOC_DIR . '/' . $this->file);
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /**
     * @param array<string, string> $fields
     */
    private function document(string $name, array $fields, ?Policy $policy = null): int
    {
        global $DB;

        $id = (int) (new Document())->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);
        $DB->update(Document::getTable(), $fields, ['id' => $id]);
        if ($policy !== null) {
            $DB->insert(Document_Item::getTable(), [
                'documents_id' => $id, 'itemtype' => Policy::class, 'items_id' => $policy->getID(),
                'entities_id'  => 0, 'is_recursive' => 1,
            ]);
        }

        return $id;
    }

    private function policy(int $ownerId = 0): Policy
    {
        $policy = new Policy();
        $this->assertGreaterThan(0, (int) $policy->add([
            'title' => 'PHPUnit 2056 politique', 'version' => '1.0', 'status' => 'approved',
            'approval_date' => date('Y-m-d'), 'users_id' => $ownerId, '_policy_approval' => true,
        ]));

        return $policy;
    }

    public function testStateOfADocument(): void
    {
        $this->assertSame(Rules::FILE, DocumentState::of(['filepath' => $this->file, 'link' => null]));
        $this->assertSame(Rules::FILE, DocumentState::of(['filepath' => $this->file, 'link' => self::LINK]));
        $this->assertSame(Rules::LINK, DocumentState::of(['filepath' => null, 'link' => self::LINK]));
        $this->assertSame(Rules::MISSING, DocumentState::of(['filepath' => 'TXT/absent.txt', 'link' => '']));
        $this->assertSame(Rules::MISSING, DocumentState::of(['filepath' => '', 'link' => 'javascript:alert(1)']));
        $this->assertSame(Rules::MISSING, DocumentState::of(['filepath' => 'TXT/../' . $this->file, 'link' => '']));
        $this->assertSame(Rules::MISSING, DocumentState::of(null));
    }

    public function testDocumentsServedByGlpi(): void
    {
        $file = $this->document('PHPUnit 2056 fichier', ['filepath' => $this->file]);
        $link = $this->document('PHPUnit 2056 lien', ['link' => self::LINK]);
        $missing = $this->document('PHPUnit 2056 absent', ['filepath' => 'TXT/absent-2056.txt']);

        $states = (new DocumentState())->load([$file, $link, $missing]);
        $this->assertStringContainsString('/front/document.send.php?docid=' . $file, $states->download($file)['url']);
        $this->assertSame('politiques.exemple.test', $states->download($link)['host']);
        $this->assertStringContainsString('/front/document.open.php?docid=' . $link, $states->download($link)['url']);
        $this->assertSame(['state' => Rules::MISSING, 'url' => '', 'host' => ''], $states->download($missing));
        $this->assertNull($states->download(0));
        $this->assertSame(Rules::MISSING, $states->download(PHP_INT_MAX >> 32)['state']);
    }

    public function testWithoutTheRightNothingTellsThatTheFileIsMissing(): void
    {
        $file = $this->document('PHPUnit 2056 fichier', ['filepath' => $this->file, 'users_id' => '2']);
        $missing = $this->document('PHPUnit 2056 absent', ['filepath' => 'TXT/absent-2056.txt']);
        $link = $this->document('PHPUnit 2056 lien', ['link' => self::LINK]);
        $_SESSION['glpiID'] = $this->createTestUser('Nora', 'Sansdroit2056');
        $_SESSION['glpiactiveprofile'] = ['interface' => 'helpdesk'];

        $states = (new DocumentState())->load([$file, $missing, $link]);
        foreach ([$file, $missing, $link] as $id) {
            $this->assertSame(
                ['state' => Rules::FILE, 'url' => DocumentState::coreURL(['docid' => $id]), 'host' => ''],
                $states->download($id)
            );
        }
        // L'appelant a vérifié la lecture par l'objet qui porte le document.
        $this->assertSame(Rules::MISSING, $states->download($missing, [], true)['state']);
    }

    public function testAFrozenPdfIsNeverALink(): void
    {
        $link = $this->document('PHPUnit 2056 PDF figé', ['link' => self::LINK]);
        $file = $this->document('PHPUnit 2056 PDF figé', ['filepath' => $this->file]);

        $states = new DocumentState();
        $this->assertSame(Rules::MISSING, $states->frozen($link, '/page?pdf=1')['state']);
        $this->assertSame('/page?pdf=1', $states->frozen($file, '/page?pdf=1')['url']);
        $this->assertNull($states->frozen(0, '/page?pdf=1'));
    }

    public function testTheNumberOfQueriesDoesNotDependOnTheNumberOfDocuments(): void
    {
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = $this->document('PHPUnit 2056 liste ' . $i, ['filepath' => $this->file]);
        }
        $read = static function (array $ids): void {
            $states = (new DocumentState())->load($ids);
            array_map($states->download(...), $ids);
        };

        $one = self::countQueries(static fn () => $read([$ids[0]]));
        $this->assertGreaterThan(0, $one);
        $this->assertSame($one, self::countQueries(static fn () => $read($ids)));
    }

    private static function countQueries(callable $fn): int
    {
        $mode = $_SESSION['glpi_use_mode'] ?? null;
        $_SESSION['glpi_use_mode'] = Session::DEBUG_MODE;
        try {
            $fn();
            $profile = Profile::getCurrent();
            $start = count($profile->getDebugInfo()['sql']['queries'] ?? []);
            $fn();

            return count($profile->getDebugInfo()['sql']['queries'] ?? []) - $start;
        } finally {
            $_SESSION['glpi_use_mode'] = $mode;
        }
    }

    public function testDocumentsOfAPolicyAndWhatToDo(): void
    {
        $owner = $this->createTestUser('Paula', 'Responsable2056');
        $policy = $this->policy($owner);
        $this->document('PHPUnit 2056 lien', ['link' => self::LINK], $policy);
        $missing = $this->document('PHPUnit 2056 absent', ['filepath' => 'TXT/absent-2056.txt'], $policy);
        $id = (int) $policy->getID();

        $documents = array_column(PolicyAcknowledgement::getPolicyDocuments($id), null, 'name');
        $this->assertSame(Rules::LINK, $documents['PHPUnit 2056 lien']['state']);
        $this->assertStringContainsString('policyacknowledgement.send.php', $documents['PHPUnit 2056 lien']['url']);
        $this->assertSame(Rules::MISSING, $documents['PHPUnit 2056 absent']['state']);
        $this->assertSame('', $documents['PHPUnit 2056 absent']['url']);
        $this->assertSame([$id], PolicyAcknowledgement::withMissingDocument([$id => array_values($documents)]));
        // Hors du public : refusé, que le fichier existe ou non.
        $outsider = $this->createTestUser('Oscar', 'Dehors2056');
        $this->assertFalse(PolicyAcknowledgement::canDownload($id, $missing, $outsider));

        $this->assertStringContainsString('Responsable2056', PolicyAcknowledgement::missingDocumentHelp([$id])[$id]);
        $_SESSION['glpiactiveprofile']['user'] = 0;
        $help = PolicyAcknowledgement::missingDocumentHelp([$id])[$id];
        $this->assertNotSame('', $help);
        $this->assertStringNotContainsString('Responsable2056', $help);
    }

    public function testTheManagerSeesTheMissingDocumentOnThePolicy(): void
    {
        $policy = $this->policy();
        $this->document('PHPUnit 2056 <b>absent</b>', ['filepath' => 'TXT/absent-2056.txt'], $policy);

        $html = self::form($policy);
        $this->assertStringContainsString('id="grc-policy-missing-documents"', $html);
        $this->assertStringContainsString('PHPUnit 2056 &lt;b&gt;absent&lt;/b&gt;', $html);

        $_SESSION['glpiactiveprofile'][Policy::$rightname] = READ;
        $this->assertStringNotContainsString('grc-policy-missing-documents', self::form($policy));
    }

    private static function form(Policy $policy): string
    {
        ob_start();
        $policy->showForm($policy->getID());

        return (string) ob_get_clean();
    }

    public function testTheLinkPartial(): void
    {
        $render = static fn (array $doc, array $more = []): string => TemplateRenderer::getInstance()->render(
            '@grcmanager/_document_link.html.twig',
            ['doc' => $doc, 'label' => 'Charte <i>', 'icon' => 'ti-file'] + $more
        );

        $link = $render(['state' => Rules::LINK, 'url' => '/ouvrir', 'host' => 'politiques.exemple.test']);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $link);
        $this->assertStringContainsString('politiques.exemple.test', $link);
        $this->assertStringContainsString('Charte &lt;i&gt;', $link);

        $missing = $render(['state' => Rules::MISSING, 'url' => '', 'host' => ''], ['help' => 'Aide fictive']);
        $this->assertStringNotContainsString('<a ', $missing);
        $this->assertStringContainsString('Aide fictive', $missing);

        $file = $render(['state' => Rules::FILE, 'url' => '/fichier', 'host' => ''], ['icon_only' => true]);
        $this->assertStringContainsString('href="/fichier"', $file);
        $this->assertStringNotContainsString('target=', $file);
        $this->assertStringContainsString('visually-hidden', $file);
    }

    public function testOpeningALinkSendsToItsAddressAndIsRecorded(): void
    {
        $policy = $this->policy();
        $id = $this->document('PHPUnit 2056 lien', ['link' => self::LINK]);
        $document = new Document();
        $this->assertTrue($document->getFromDB($id));

        $response = DocumentOpening::respond($document);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(self::LINK, $response->getTargetUrl());
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));

        // Journal facultatif des téléchargements : rien tant qu'il n'est pas activé.
        $before = countElementsInTable(DocumentDownload::getTable(), ['documents_id' => $id]);
        DocumentDownload::saveSettings([DocumentDownload::ENABLED_KEY => 0]);
        DocumentOpening::record($id);
        $this->assertSame($before, countElementsInTable(DocumentDownload::getTable(), ['documents_id' => $id]));
        DocumentDownload::saveSettings([DocumentDownload::ENABLED_KEY => 1]);
        DocumentOpening::record($id);
        $this->assertSame($before + 1, countElementsInTable(DocumentDownload::getTable(), ['documents_id' => $id]));

        // Document restreint : historique de sa source.
        RestrictedDocument::register($id, $policy);
        DocumentOpening::record($id);
        $this->assertCount(1, DocumentAccess::getAccesses(Policy::class, (int) $policy->getID()));
    }

    public function testTheFileItselfIsStillServed(): void
    {
        $id = $this->document('PHPUnit 2056 fichier', [
            'filepath' => $this->file, 'filename' => 'charte.txt', 'mime' => 'text/plain', 'link' => self::LINK,
        ]);
        $document = new Document();
        $this->assertTrue($document->getFromDB($id));
        $this->assertNotInstanceOf(RedirectResponse::class, DocumentOpening::respond($document));
    }
}
