<?php

/**
 * Issue #1506 (lot 1) : aspect environnemental piégé (aspect, activité, impact, maîtrise, actions) de
 * l'entité A. Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1506-aspects-environnementaux.sh (liste et fiche).
 */

$update('environmentalaspects', [
    'name'              => mb_substr($canary, 0, 255),
    'activity'          => mb_substr($canary, 0, 255),
    'impact'            => $canary,
    'existing_controls' => $canary,
    'planned_actions'   => $canary,
], (int) $ids['environmental_aspect_A']);
