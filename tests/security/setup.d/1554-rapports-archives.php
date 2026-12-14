<?php

/**
 * Issue #1554 : rapports PDF archivés lus avec les droits de leur contenu. Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1554-rapports-archives.sh.
 *
 * - archived_gapstock : rapport du stock d'écarts archivé (entité A), joint à l'exigence 10.1 du
 *   SMSI, source « stock d'écarts » au registre des documents restreints ;
 * - archived_dossier : dossier préparatoire archivé de la revue de direction de A, qui contient
 *   les parties « risques » et « audits ».
 * - iso-smsi-sans-amelioration : droit commun du SMSI et Documents en lecture, sans le droit
 *   « Non-conformités et amélioration » ; iso-amelioration-sans-risques : droit de cette rubrique et
 *   Documents en lecture, sans le droit des risques ni des audits.
 *
 * Rien n'est créé au second passage : documents, profils et comptes sont retrouvés par leur nom.
 */

use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\ArchivedReportRightsTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SectionRights;

$archivedDocument = static function (string $name, string $file) use ($add, $a): int {
    // Fichier écrit seulement à la création du document (GLPI le déplace alors dans ses dossiers).
    if (countElementsInTable('glpi_documents', ['name' => $name, 'entities_id' => $a]) === 0) {
        file_put_contents(
            GLPI_TMP_DIR . '/' . $file,
            "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n"
        );
    }

    return $add(new Document(), [
        'name' => $name, 'entities_id' => $a, 'is_recursive' => 0,
        '_filename' => [$file], '_tag_filename' => [$file],
    ]);
};

// Première exigence 10.1 (si plusieurs lignes portent ce code, getFromDBByCrit() n'en lit aucune).
$requirement1554 = (int) ($DB->request([
    'SELECT' => ['id'],
    'FROM'   => IsmsRequirement::getTable(),
    'WHERE'  => ['code' => '10.1'],
    'ORDER'  => 'id',
    'LIMIT'  => 1,
])->current()['id'] ?? 0);
// Après la purge du jeu de données (qui retire les exigences marquées par le test XSS), aucune
// exigence 10.1 n'existe : le rapport archivé n'est alors pas recréé.
if ($requirement1554 > 0) {
    $ids['archived_gapstock'] = $archivedDocument('Stock ecarts archive securite', 'stock-ecarts-securite-1554.pdf');
    $add(new Document_Item(), [
        'documents_id' => $ids['archived_gapstock'],
        'itemtype'     => IsmsRequirement::class,
        'items_id'     => $requirement1554,
    ]);
    RestrictedDocument::registerFor($ids['archived_gapstock'], GapStockReport::class, $requirement1554);
}

$ids['archived_dossier'] = $archivedDocument('Dossier revue archive securite', 'dossier-revue-securite-1554.pdf');
$add(new Document_Item(), [
    'documents_id' => $ids['archived_dossier'],
    'itemtype'     => ManagementReview::class,
    'items_id'     => (int) $ids['mreview'],
]);
RestrictedDocument::registerFor($ids['archived_dossier'], ManagementReview::class, (int) $ids['mreview']);
$DB->updateOrInsert(
    ArchivedReportRightsTables::PARTS,
    ['parts' => json_encode(['audits', 'risks'])],
    ['documents_id' => $ids['archived_dossier']]
);

$noSection1554 = [
    SectionRights::AUDIT                 => 0,
    SectionRights::SUPPLIER              => 0,
    SectionRights::RISK                  => 0,
    SectionRights::PEOPLE                => 0,
    SectionRights::POLICY                => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
    'document'                           => READ,
];
$ids['user_isms_no_improvement'] = $userId('iso-smsi-sans-amelioration', $a, $profileId(
    'Securite ISO - SMSI sans amelioration',
    [Installer::RIGHT_NAME => READ, SectionRights::IMPROVEMENT => 0] + $noSection1554
));
$ids['user_improvement_no_risk'] = $userId('iso-amelioration-sans-risques', $a, $profileId(
    'Securite ISO - amelioration sans risques',
    [Installer::RIGHT_NAME => 0, SectionRights::IMPROVEMENT => READ] + $noSection1554
));
