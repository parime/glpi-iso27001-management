<?php

/**
 * Issue #1875 : réponses CAIQ. Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1875-csa-ccm.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu avant),
 * catalogue de structure CCM aux numéros et textes inventés, un registre dans les entités A et B. Rien
 * n'est recréé au second passage.
 */

use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmCatalog;

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('csa_ccm', true);
$framework1875 = $insertOnce('glpi_plugin_grcmanager_customframeworks', [
    'name' => 'Catalogue cloud fictif 1875', 'version' => '9.9',
]);
foreach (['', '.1', '.2'] as $rank1875 => $suffix1875) {
    $insertOnce('glpi_plugin_grcmanager_customrequirements', [
        'plugin_grcmanager_customframeworks_id' => $framework1875, 'code' => 'ZZZ-01' . $suffix1875,
        'theme' => 'Domaine fictif', 'title' => 'Titre fictif', 'description' => 'Texte fictif ZZZ-01' . $suffix1875,
        'rank' => $rank1875 + 1, 'oscal_id' => 'zzz-01' . $suffix1875,
        'oscal_parent' => $suffix1875 === '' ? '' : 'zzz-01',
    ]);
}
$ids['ccm_framework'] = $framework1875;
CcmCatalog::choose($framework1875, true);
foreach (['A' => $a, 'B' => $b] as $suffix1875 => $entity1875) {
    CcmAnswer::setCategory($entity1875, 'saas');
    $answer1875 = new CcmAnswer();
    $answer1875->getFromDBByCrit(['entities_id' => $entity1875, 'code' => 'ZZZ-01.1']);
    $answer1875->update([
        'id' => $answer1875->getID(), 'answer' => 'yes', 'implementation' => 'reponse-caiq-' . $suffix1875,
    ]);
    $ids['ccm_' . $suffix1875] = (int) $answer1875->getID();
    $ids['ccm_entity_' . $suffix1875] = $entity1875;
}
