<?php

/**
 * Issue #1531 : normes actives du jeu de données. Fragment inclus par tests/security/setup.php.
 *
 * Nommé 0001 pour passer avant les fragments qui lisent le menu ou les droits (1037-menu-sections,
 * 1478-droits-par-rubrique...) : sinon le premier passage les calcule sans le RGPD et le second avec.
 *
 * Une installation neuve n'active que le SMSI ; le jeu de données utilise aussi le RGPD (registre
 * des traitements, demandes, violations) : les deux normes sont actives, comme sur une installation
 * mise à jour qui utilise le registre. save() vide aussi le cache de la requête.
 */

\GlpiPlugin\Grcmanager\ActiveStandards::save([
    \GlpiPlugin\Grcmanager\Services\Standard\StandardRules::ISO27001,
    \GlpiPlugin\Grcmanager\Services\Standard\StandardRules::GDPR,
]);
