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

use Config;
use CronTask;
use GlpiPlugin\Grcmanager\Compat\Base\LicenseExpiryAlertBase;
use GlpiPlugin\Grcmanager\Install\LicenseExpiryAlertTables;
use GlpiPlugin\Grcmanager\Services\License\LicenseExpiryRules as Rules;
use GlpiPlugin\Grcmanager\Services\License\LicenseInventory;
use NotificationEvent;
use Session;

/**
 * Issue #2007 : prévient avant l'échéance d'une licence logicielle utilisée et pas encore renouvelée
 * (mesure A.5.32), par la notification modifiable « GRC Manager - Software licenses about to expire ».
 * Même constat que la page des licences logicielles (« Licence bientôt échue ») et même horizon.
 * Aucune licence, aucun ticket n'est créé ni modifié.
 *
 * - Une alerte par entité des licences : GLPI choisit les destinataires de la notification dans cette
 *   entité, et chacun doit y lire les registres sensibles du plugin, les logiciels et les licences
 *   (NotificationTargetLicenseExpiryAlert::validateSendTo()).
 * - Une licence est signalée une fois par date d'échéance (table de cette classe).
 *
 * Activation : interrupteur dans la configuration du plugin (onglet Parc), qui suit l'action
 * automatique « licenseexpiry » (désactivée par défaut).
 *
 * @phpstan-import-type Entry from Rules
 */
class LicenseExpiryAlert extends LicenseExpiryAlertBase
{
    public const RIGHTNAME = ParkVulnerability::RIGHTNAME;

    public const EVENT = 'license_expiring';
    public const CRON_NAME = 'licenseexpiry';

    public const CONFIG_KEY = 'license_expiry_alert_enabled';

    /** Durée de conservation des alertes (jours), au-delà de l'horizon le plus long (365 jours). */
    private const KEPT_DAYS = 730;

    public static function getTable($classname = null)
    {
        return LicenseExpiryAlertTables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('License expiration alert', 'License expiration alerts', $nb, 'grcmanager');
    }

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues(LicenseInventory::CONFIG_CONTEXT, [self::CONFIG_KEY]);

        return (string) ($values[self::CONFIG_KEY] ?? '0') === '1';
    }

    /**
     * Enregistre l'interrupteur ; l'action automatique le suit.
     *
     * @return bool true si la valeur a changé
     */
    public static function setEnabled(bool $enabled): bool
    {
        $changed = self::isEnabled() !== $enabled;
        Config::setConfigurationValues(LicenseInventory::CONFIG_CONTEXT, [self::CONFIG_KEY => $enabled ? '1' : '0']);
        $task = self::cronTask();
        $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
        if ($task !== null && ((int) $task->fields['state'] === CronTask::STATE_DISABLE) === $enabled) {
            $task->update(['id' => $task->getID(), 'state' => $state]);
        }

        return $changed;
    }

    public static function cronTask(): ?CronTask
    {
        $task = new CronTask();

        return $task->getFromDBByCrit(['itemtype' => self::class, 'name' => self::CRON_NAME]) ? $task : null;
    }

    /**
     * Licences signalées dans l'alerte.
     *
     * @return list<Entry>
     */
    public function licences(): array
    {
        return Rules::decode((string) ($this->fields['licences'] ?? ''));
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? [
                'description' => __(
                    'Warns before a software license in use expires with no renewal recorded',
                    'grcmanager'
                ),
            ]
            : [];
    }

    public static function cronLicenseexpiry(CronTask $task): int
    {
        if (!self::isEnabled()) {
            return 0;
        }
        $alerted = self::runAlerts();
        $task->addVolume($alerted);
        $task->log(sprintf(__('%d expiring license(s) reported.', 'grcmanager'), $alerted));

        return $alerted > 0 ? 1 : 0;
    }

    /**
     * Signale les licences qui arrivent à échéance et qui ne l'ont pas encore été pour cette date.
     *
     * @return int nombre de licences signalées
     */
    public static function runAlerts(?string $now = null): int
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return 0;
        }
        $now ??= Session::getCurrentTime() ?: date('Y-m-d H:i:s');
        $findings = SoftwareLicenseCompliance::expiringEverywhere(substr($now, 0, 10));
        $alerted = 0;
        foreach (Rules::plan($findings, self::alertedKeys()) as $entity => $entries) {
            $alert = new self();
            $id = (int) $alert->add([
                'entities_id'   => $entity,
                'licences'      => json_encode($entries),
                'is_sent'       => 0,
                'date_creation' => $now,
            ]);
            if ($id <= 0 || !$alert->getFromDB($id)) {
                continue;
            }
            $raised = NotificationEvent::raiseEvent(self::EVENT, $alert);
            $DB->update(self::getTable(), ['is_sent' => (int) $raised], ['id' => $id]);
            $alerted += count($entries);
        }
        $limit = date('Y-m-d H:i:s', (int) strtotime($now) - self::KEPT_DAYS * DAY_TIMESTAMP);
        $DB->delete(self::getTable(), ['date_creation' => ['<', $limit]]);

        return $alerted;
    }

    /**
     * @return array<string, true>
     */
    private static function alertedKeys(): array
    {
        global $DB;

        $keys = [];
        foreach ($DB->request(['SELECT' => ['licences'], 'FROM' => self::getTable()]) as $row) {
            foreach (Rules::decode((string) $row['licences']) as $entry) {
                $keys[Rules::key($entry['id'], $entry['expire'])] = true;
            }
        }

        return $keys;
    }
}
