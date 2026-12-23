<?php

/**
 * Issue #1506 (lot 2) : situation d'urgence environnementale piégée (nom, scénario, conséquences,
 * moyens, actions, personnes à alerter, retour d'expérience) de l'entité A. Fragment inclus par
 * tests/security/setup.php xss, vérifié par xss-check.d/1506-urgences-environnementales.sh.
 */

$update('environmentalemergencies', [
    'name'             => mb_substr($canary, 0, 255),
    'scenario'         => $canary,
    'consequences'     => $canary,
    'response_means'   => $canary,
    'response_actions' => $canary,
    'alert_contacts'   => $canary,
    'lessons_learned'  => $canary,
], (int) $ids['environmental_emergency_A']);
