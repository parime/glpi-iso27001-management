<?php

/**
 * Issue #1905 : deux feuilles de travail renseignées dans un audit de l'entité A dont glpi est l'auditeur
 * (pas « Audit securite » : glpi y est inscrit comme audité, et un audité ne valide aucune feuille).
 * La première est préparée par glpi, qui ne peut pas la valider ; la seconde par le gestionnaire de A.
 * Les profils limités à A ne sont pas dans l'équipe. Remises « à relire » à chaque exécution.
 * Fragment inclus par tests/security/setup.php.
 */

$ids['audit_1905'] = $add(
    new \GlpiPlugin\Grcmanager\Audit(),
    ['title' => 'Audit feuilles securite', 'users_id' => 2, 'entities_id' => $a]
);
foreach (['own' => 2, 'other' => $manager] as $key1905 => $preparer1905) {
    $ids['worksheet_1905_' . $key1905] = $insertOnce(\GlpiPlugin\Grcmanager\AuditChecklist::TABLE, [
        'plugin_grcmanager_audits_id' => $ids['audit_1905'], 'ref_type' => 'free', 'code' => 'S-1905-' . $key1905,
        'label' => 'Feuille securite ' . $key1905, 'question' => 'Question feuille securite',
        'result' => 'compliant', 'rank' => 1905, 'users_id_preparer' => $preparer1905,
        'date_creation' => date('Y-m-d H:i:s'),
    ]);
    $DB->update(
        \GlpiPlugin\Grcmanager\AuditChecklist::TABLE,
        ['users_id_reviewer' => 0, 'date_review' => null],
        ['id' => $ids['worksheet_1905_' . $key1905]]
    );
}
