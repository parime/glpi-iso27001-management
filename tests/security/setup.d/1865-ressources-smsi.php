<?php

/**
 * Issue #1865 : ressources du SMSI (7.1). Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1865-ressources-smsi.sh et xss-check.d/1865-ressources-smsi.sh.
 *
 * - enveloppes de l'exercice en cours dans A (770011) et dans B (770022) ;
 * - ligne d'une mesure de A (770033) et cout reel de l'action du risque de B (770044) ;
 * - droit « Budget du SMSI » donne au seul gestionnaire de A : le lecteur de A voit la page sans montant.
 * Rejouable : les lignes existantes sont retrouvees.
 */

use GlpiPlugin\Grcmanager\Install\IsmsResourceTables;
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings;

$manager1865 = new Profile();
if ($manager1865->getFromDBByCrit(['name' => 'Securite ISO - gestionnaire A'])) {
    ProfileRight::updateProfileRights((int) $manager1865->getID(), [
        IsmsResources::BUDGET_RIGHT => READ | UPDATE,
    ]);
}
$year1865 = IsmsResourceSettings::currentYear();
$ids['resource_year'] = $year1865;
foreach (['A' => [$a, 770011], 'B' => [$b, 770022]] as $suffix1865 => [$entity1865, $budget1865]) {
    $ids['resource_budget_' . $suffix1865] = $insertOnce(IsmsResourceTables::BUDGETS, [
        'entities_id' => $entity1865, 'fiscal_year' => $year1865,
    ]);
    $DB->update(
        IsmsResourceTables::BUDGETS,
        // date_mod : comme après un enregistrement à l'écran, sinon le lecteur ne voit pas l'enveloppe.
        [
            'budget' => $budget1865, 'internal_fte' => 1.5, 'comment' => 'Accord ' . $budget1865,
            'date_mod' => date('Y-m-d H:i:s'),
        ],
        ['id' => $ids['resource_budget_' . $suffix1865]]
    );
}
$ids['resource_control'] = $insertOnce(IsmsResourceTables::RESOURCES, [
    'itemtype' => \GlpiPlugin\Grcmanager\Control::class, 'items_id' => (int) $ids['control'],
    'entities_id' => $a, 'fiscal_year' => $year1865,
]);
$DB->update(IsmsResourceTables::RESOURCES, ['planned_cost' => 770033], ['id' => $ids['resource_control']]);
$ids['resource_action_B'] = $insertOnce(IsmsResourceTables::RESOURCES, [
    'itemtype' => \GlpiPlugin\Grcmanager\RiskTreatmentAction::class, 'items_id' => (int) $ids['action_B'],
    'entities_id' => $b,
]);
$DB->update(
    IsmsResourceTables::RESOURCES,
    ['actual_cost' => 770044, 'fiscal_year' => $year1865],
    ['id' => $ids['resource_action_B']]
);
