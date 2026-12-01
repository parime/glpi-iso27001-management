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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use CronTask;
use NotificationEvent;
use Session;

/**
 * Issue #1196 : courriel quand le plan de traitement d'un risque est terminé sans atteindre le
 * risque cible (suite de l'issue #1182, ISO/IEC 27001 clauses 6.1.3 et 9.1).
 *
 * La tâche automatique « treatmenttarget » reprend exactement la règle de la fiche, de l'onglet
 * Revues et de la carte du tableau de bord (RiskEffectiveness::alertingRiskIdsWhere()) sur toutes
 * les entités, et déclenche l'événement EVENT du risque (notification modifiable « GRC Manager -
 * Plan completed, target not reached »). Destinataires et droit de lecture de chacun :
 * NotificationTargetRisk.
 *
 * Un seul envoi par plan terminé : la date d'envoi est gardée sur le risque (colonne FIELD) et
 * effacée dès que le risque ne remplit plus la règle (action ajoutée ou rouverte, cible atteinte,
 * cible retirée), pour qu'un plan de nouveau terminé sans effet suffisant prévienne encore. Rien
 * d'autre n'est modifié sur le risque.
 */
class RiskTargetAlert extends CommonGLPI
{
    public const EVENT = 'treatment_target_not_reached';
    public const CRON_NAME = 'treatmenttarget';

    /** Date du courriel envoyé pour le plan terminé en cours, vide sinon. */
    public const FIELD = 'date_target_alert';

    public static function getTypeName($nb = 0)
    {
        return __('Plan completed, target not reached', 'grcmanager');
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? [
                'description' => __(
                    'Warns by email when a risk treatment plan is completed without reaching the target risk',
                    'grcmanager'
                ),
            ]
            : [];
    }

    public static function cronTreatmenttarget(CronTask $task): int
    {
        $sent = self::run();
        $task->addVolume($sent);

        return $sent > 0 ? 1 : 0;
    }

    /**
     * Envoie le courriel des risques qui viennent de remplir la règle et efface la mémoire de ceux
     * qui ne la remplissent plus.
     *
     * @return int nombre de risques notifiés
     */
    public static function run(): int
    {
        global $DB;

        $table = Risk::getTable();
        if (!$DB->fieldExists($table, self::FIELD)) {
            return 0;
        }
        $alerting = RiskEffectiveness::alertingRiskIdsWhere([]);

        $cleared = [['NOT' => [self::FIELD => null]]];
        if ($alerting !== []) {
            $cleared[] = ['NOT' => ['id' => $alerting]];
        }
        $DB->update($table, [self::FIELD => null], $cleared);

        if ($alerting === []) {
            return 0;
        }
        $sent = 0;
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => $table,
                'WHERE'  => ['id' => $alerting, self::FIELD => null],
            ]) as $row
        ) {
            $risk = new Risk();
            if (!$risk->getFromDB((int) $row['id']) || !NotificationEvent::raiseEvent(self::EVENT, $risk)) {
                continue;
            }
            $DB->update(
                $table,
                [self::FIELD => Session::getCurrentTime() ?: date('Y-m-d H:i:s')],
                ['id' => (int) $row['id']]
            );
            $sent++;
        }

        return $sent;
    }
}
