<?php

/**
 * Issue #874 : page de confiance. Fragment inclus par tests/security/setup.php (jeu de données).
 *
 * Nommé 0874 pour passer avant 1037-menu-sections : la page est activée ici (désactivée par
 * défaut), ce qui ajoute l'onglet « Page de confiance » à la rubrique « Organisation du SMSI ». Au
 * premier passage comme quand le jeu de données est relancé, le menu est le même.
 *
 * - dans A : un certificat public publié, un document réservé publié, un élément non publié ;
 * - dans B : un document réservé publié (jamais ouvert par un lien de A) ;
 * - liens d'accès recréés à chaque passage (préfixe portal_token_, hors comparaison) : actif, expiré
 *   et révoqué pour A, actif pour B, et un lien réservé au test de limitation de débit. Les ajouts
 *   faits par la matrice d'accès (« ... matrice securite ») sont retirés.
 */

\Config::setConfigurationValues('plugin:grcmanager', [
    'trust_center_enabled' => 1, 'trust_center_title' => 'Page de confiance securite',
]);
$trustItems = 'glpi_plugin_grcmanager_trustcenteritems';
$trustTokens = 'glpi_plugin_grcmanager_trustcentertokens';
$DB->delete($trustItems, ['name' => ['LIKE', '%matrice securite%']]);
$oldTokens = array_column(iterator_to_array($DB->request([
    'SELECT' => ['id'], 'FROM' => $trustTokens, 'WHERE' => ['name' => ['LIKE', '%securite%']],
]), false), 'id');
if ($oldTokens !== []) {
    $DB->delete('glpi_plugin_grcmanager_trustcenteraccesses', ['plugin_grcmanager_trustcentertokens_id' => $oldTokens]);
    $DB->delete($trustTokens, ['id' => $oldTokens]);
}
$DB->delete('glpi_plugin_grcmanager_supplierportalthrottles', ['id' => ['>', 0]]);

$trustItem = static function (array $row) use ($insertOnce, $trustItems): int {
    return $insertOnce($trustItems, $row + [
        'description' => 'Texte public fictif', 'public_key' => bin2hex(random_bytes(16)),
        'date_creation' => date('Y-m-d H:i:s'),
    ]);
};
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $documentName = 'Rapport de test d intrusion securite ' . $suffix;
    $file = 'test-intrusion-securite-' . $suffix . '.pdf';
    // Fichier écrit seulement à la création du document (GLPI le déplace alors dans ses dossiers).
    if (countElementsInTable('glpi_documents', ['name' => $documentName, 'entities_id' => $entity]) === 0) {
        file_put_contents(
            GLPI_TMP_DIR . '/' . $file,
            "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n"
        );
    }
    $ids['trust_document_' . $suffix] = $add(new Document(), [
        'name' => $documentName, 'entities_id' => $entity, 'is_recursive' => 0,
        '_filename' => [$file], '_tag_filename' => [$file],
    ]);
    $ids['trust_reserved_' . $suffix] = $trustItem([
        'name' => 'Document reserve securite ' . $suffix, 'entities_id' => $entity, 'kind' => 'document',
        'documents_id' => $ids['trust_document_' . $suffix], 'audience' => 'nda', 'is_published' => 1,
    ]);
    $DB->update($trustItems, ['is_published' => 1, 'audience' => 'nda'], ['id' => $ids['trust_reserved_' . $suffix]]);
    $ids['trust_key_' . $suffix] = (string) $DB->request([
        'SELECT' => ['public_key'], 'FROM' => $trustItems, 'WHERE' => ['id' => $ids['trust_reserved_' . $suffix]],
    ])->current()['public_key'];
}
$ids['trust_public_A'] = $trustItem([
    'name' => 'Certificat public securite A', 'entities_id' => $a, 'kind' => 'certificate',
    'issuer' => 'Organisme fictif', 'audience' => 'public', 'is_published' => 1,
]);
$ids['trust_draft_A'] = $trustItem([
    'name' => 'Element non publie securite A', 'entities_id' => $a, 'kind' => 'certificate',
    'audience' => 'public', 'is_published' => 0,
]);
$DB->update($trustItems, ['is_published' => 1, 'audience' => 'public'], ['id' => $ids['trust_public_A']]);
$DB->update($trustItems, ['is_published' => 0, 'audience' => 'public'], ['id' => $ids['trust_draft_A']]);

$trustToken = static function (int $entity, string $name): string {
    $token = new \GlpiPlugin\Grcmanager\TrustCenterToken();
    $token->add(['entities_id' => $entity, 'name' => $name, 'nda_reference' => 'NDA fictif', 'days' => 7]);

    return (string) (\GlpiPlugin\Grcmanager\TrustCenterToken::pullCreated()['token'] ?? '');
};
$ids['portal_token_trust_A'] = $trustToken($a, 'Client fictif securite A');
$ids['portal_token_trust_B'] = $trustToken($b, 'Client fictif securite B');
$ids['portal_token_trust_rate'] = $trustToken($a, 'Client debit securite A');
$ids['portal_token_trust_expired'] = $trustToken($a, 'Client expire securite A');
$DB->update($trustTokens, ['date_expiration' => date('Y-m-d H:i:s', strtotime('-1 hour'))], [
    'token_hash' => hash('sha256', $ids['portal_token_trust_expired']),
]);
$ids['portal_token_trust_revoked'] = $trustToken($a, 'Client revoque securite A');
$revokedRow = \GlpiPlugin\Grcmanager\TrustCenterToken::findByToken($ids['portal_token_trust_revoked']);
(new \GlpiPlugin\Grcmanager\TrustCenterToken())->update(['id' => (int) $revokedRow['id'], 'is_revoked' => 1]);
// Lien de B pour la matrice (révocation refusée au gestionnaire de A) : identifiant stable d'un
// passage à l'autre seulement par son nom ; exposé sous le préfixe hors comparaison.
$ids['portal_token_trust_B_id'] = (int) (\GlpiPlugin\Grcmanager\TrustCenterToken::findByToken(
    $ids['portal_token_trust_B']
)['id'] ?? 0);
