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

use CommonDBTM;
use CommonGLPI;
use CronTask;
use Dropdown;
use GlpiPlugin\Grcmanager\Install\SupplierSecNumCloudTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudQualificationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Html;
use Session;
use Supplier;
use Ticket;

/**
 * Issue #1813 : qualification SecNumCloud d'un fournisseur GLPI, côté client : case « prestataire
 * qualifié SecNumCloud », date de fin de la qualification et service qualifié, sur l'onglet
 * Sécurité de la fiche Fournisseur. Affichée quand le référentiel SecNumCloud est actif (perspective
 * client comme prestataire : 19.6 d) admet un sous-traitant qualifié SecNumCloud).
 *
 * Alerte : une tâche automatique quotidienne ouvre un ticket « Qualification SecNumCloud » dans
 * l'entité du fournisseur, WARN_DAYS jours avant la fin (ou après, si elle est passée), un seul tant
 * qu'il reste ouvert. Rien d'autre n'est modifié : la personne décide (19.1 g) ouvre une résiliation
 * sans pénalité si la qualification est perdue).
 *
 * Droits : ceux des risques fournisseurs (registre sensible) ; lecture pour voir, modification pour
 * saisir ; fournisseur visible dans les entités de la session.
 */
class SupplierSecNumCloud extends CommonGLPI
{
    public const RIGHTNAME = SupplierRisk::RIGHTNAME;

    public const CRON_NAME = 'secnumcloudexpiry';

    public static function getTypeName($nb = 0)
    {
        return __('SecNumCloud qualification', 'grcmanager');
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function isEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::SECNUMCLOUD);
    }

    public static function actionUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/suppliersecnumcloud.php';
    }

    private static function supplier(int $suppliersId): ?Supplier
    {
        $supplier = new Supplier();
        if ($suppliersId <= 0 || !$supplier->can($suppliersId, READ)) {
            return null;
        }

        return $supplier;
    }

    /** @return array<string, mixed>|null */
    private static function row(int $suppliersId): ?array
    {
        global $DB;

        foreach (
            $DB->request([
                'FROM'  => SupplierSecNumCloudTables::QUALIFICATIONS,
                'WHERE' => ['suppliers_id' => $suppliersId],
                'LIMIT' => 1,
            ]) as $row
        ) {
            return $row;
        }

        return null;
    }

    /**
     * Enregistre la qualification d'un fournisseur ; renvoie un code d'erreur ('' si tout va bien) :
     * rights, not_found, date (date de fin illisible).
     */
    public static function save(int $suppliersId, bool $qualified, string $end, string $service): string
    {
        global $DB;

        if (!self::canManage() || !self::isEnabled()) {
            return 'rights';
        }
        $supplier = self::supplier($suppliersId);
        if ($supplier === null) {
            return 'not_found';
        }
        $endDate = Rules::normalizeDate($end);
        if (trim($end) !== '' && $endDate === null) {
            return 'date';
        }
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $values = [
            'is_qualified'      => $qualified ? 1 : 0,
            'qualification_end' => $qualified ? $endDate : null,
            'service'           => $qualified ? mb_substr(trim($service), 0, 255) : '',
            'entities_id'       => (int) $supplier->fields['entities_id'],
            'date_mod'          => $now,
        ];
        $row = self::row($suppliersId);
        if ($row === null) {
            $DB->insert(SupplierSecNumCloudTables::QUALIFICATIONS, $values + [
                'suppliers_id'  => $suppliersId,
                'users_id'      => (int) Session::getLoginUserID(),
                'date_creation' => $now,
            ]);
            $id = (int) $DB->insertId();
            AuditLog::record('create', self::class, $id, 0, 'success', ['supplier' => $suppliersId]);

            return '';
        }
        if ((string) ($row['qualification_end'] ?? '') !== (string) ($values['qualification_end'] ?? '')) {
            // Nouvelle date de fin : une nouvelle alerte pourra être ouverte le moment venu.
            $values['alert_tickets_id'] = 0;
        }
        $DB->update(SupplierSecNumCloudTables::QUALIFICATIONS, $values, ['id' => (int) $row['id']]);
        AuditLog::record('update', self::class, (int) $row['id'], 0, 'success', [
            'supplier'          => $suppliersId,
            'is_qualified'      => $values['is_qualified'],
            'qualification_end' => (string) ($values['qualification_end'] ?? ''),
        ]);

        return '';
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            'date'      => __('The end date of the qualification is not a valid date.', 'grcmanager'),
            'not_found' => __('Supplier not found.', 'grcmanager'),
            default     => __(
                'You are not allowed to change the SecNumCloud qualification of this supplier.',
                'grcmanager'
            ),
        };
    }

    /**
     * Données de l'encadré de l'onglet Sécurité ; null sans droit, référentiel désactivé ou
     * fournisseur invisible.
     *
     * @return array<string, mixed>|null
     */
    public static function view(int $suppliersId, ?string $today = null): ?array
    {
        global $CFG_GLPI;

        if (!self::canView() || !self::isEnabled() || self::supplier($suppliersId) === null) {
            return null;
        }
        $today ??= substr(Session::getCurrentTime() ?? date('Y-m-d H:i:s'), 0, 10);
        $row = self::row($suppliersId);
        $qualified = (bool) ($row['is_qualified'] ?? false);
        $end = Rules::normalizeDate($row['qualification_end'] ?? null);
        $state = Rules::state($qualified, $end, $today);
        $ticket = (int) ($row['alert_tickets_id'] ?? 0);

        return [
            'suppliers_id' => $suppliersId,
            'can_manage'   => self::canManage(),
            'action'       => self::actionUrl(),
            'qualified'    => $qualified,
            'end'          => (string) $end,
            'end_label'    => $end !== null ? (string) Html::convDate($end) : '',
            'days_left'    => $end !== null ? Rules::daysLeft($end, $today) : null,
            'service'      => (string) ($row['service'] ?? ''),
            'state'        => $state,
            'states'       => self::stateInfos(),
            'warn_days'    => Rules::WARN_DAYS,
            'ticket_url'   => $ticket > 0 ? Ticket::getFormURLWithID($ticket) : '',
            'source'       => SecNumCloudCatalogDefaults::SOURCE_URL,
            'referentials' => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/referentiels.php'
                . '#grcmanager-secnumcloud-body',
        ];
    }

    /**
     * Libellé, couleur et icône de chaque état.
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function stateInfos(): array
    {
        return [
            Rules::STATE_NONE     => [
                'label' => __('Not SecNumCloud qualified', 'grcmanager'),
                'color' => 'secondary',
                'icon'  => 'ti ti-cloud-off',
            ],
            Rules::STATE_NO_END   => [
                'label' => __('Qualified, end date missing', 'grcmanager'),
                'color' => 'warning',
                'icon'  => 'ti ti-calendar-question',
            ],
            Rules::STATE_VALID    => [
                'label' => __('Qualification valid', 'grcmanager'),
                'color' => 'success',
                'icon'  => 'ti ti-shield-check',
            ],
            Rules::STATE_EXPIRING => [
                'label' => __('Qualification ending soon', 'grcmanager'),
                'color' => 'warning',
                'icon'  => 'ti ti-alarm',
            ],
            Rules::STATE_EXPIRED  => [
                'label' => __('Qualification expired', 'grcmanager'),
                'color' => 'danger',
                'icon'  => 'ti ti-alert-triangle',
            ],
        ];
    }

    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __('SecNumCloud qualification of suppliers: ticket before the end date', 'grcmanager')]
            : [];
    }

    public static function cronSecnumcloudexpiry(CronTask $task): int
    {
        $quota = new TaskQuota();
        $count = self::openAlertTickets(date('Y-m-d'), $quota);
        $task->addVolume($count);

        return $quota->finish($task, $count);
    }

    /**
     * Ouvre un ticket pour chaque qualification qui finit dans WARN_DAYS jours ou moins (ou est
     * finie), sauf si son ticket d'alerte est encore ouvert. Rien si le référentiel est désactivé.
     *
     * @return int nombre de tickets ouverts
     */
    public static function openAlertTickets(string $today, ?TaskQuota $quota = null): int
    {
        global $DB;

        if (!self::isEnabled() || !$DB->tableExists(SupplierSecNumCloudTables::QUALIFICATIONS)) {
            return 0;
        }
        $count = 0;
        $quota ??= new TaskQuota();
        // Issue #2042 : tickets et fournisseurs lus ensemble, qualifications finies le plus tôt d'abord.
        $rows = iterator_to_array($DB->request([
            'FROM'  => SupplierSecNumCloudTables::QUALIFICATIONS,
            'WHERE' => [
                'is_qualified'      => 1,
                'NOT'               => ['qualification_end' => null],
                'qualification_end' => ['<=', Rules::alertLimit($today)],
            ],
            'ORDER' => ['qualification_end', 'id'],
        ]), false);
        $open = TaskQuota::openTicketIds(array_column($rows, 'alert_tickets_id'));
        $rows = array_filter($rows, static fn (array $row): bool => !isset($open[(int) $row['alert_tickets_id']]));
        $suppliers = (new LinkedItems())->load(Supplier::class, array_column($rows, 'suppliers_id'));
        foreach ($rows as $row) {
            $supplier = $suppliers->get(Supplier::class, (int) $row['suppliers_id']);
            if ($supplier === null || !$quota->take()) {
                continue;
            }
            $name = Dropdown::getDropdownName(Supplier::getTable(), (int) $row['suppliers_id']);
            $end = (string) Html::convDate((string) $row['qualification_end']);
            $input = [
                'name'        => sprintf(
                    __('SecNumCloud qualification of %1$s ends on %2$s', 'grcmanager'),
                    $name,
                    $end,
                ),
                'content'     => Fragment::ticketContent(
                    [
                        sprintf(
                            __('The SecNumCloud qualification of supplier %1$s ends on %2$s.', 'grcmanager'),
                            $name,
                            $end
                        ),
                        __(
                            'Check on the ANSSI list of qualified providers that the qualification is renewed, then '
                                . 'update its end date on the supplier. If it is lost, the service agreement allows '
                                . 'termination without penalty (SecNumCloud 19.1 g).',
                            'grcmanager'
                        ),
                    ],
                    $supplier->getLinkURL(),
                    __('Open the supplier', 'grcmanager')
                ),
                'type'        => Ticket::DEMAND_TYPE,
                'entities_id' => (int) $supplier->fields['entities_id'],
            ];
            if ((int) $row['users_id'] > 0) {
                $input['_users_id_requester'] = (int) $row['users_id'];
                $input['_users_id_assign'] = (int) $row['users_id'];
            }
            $ticketId = (int) (new Ticket())->add($input);
            if ($ticketId > 0) {
                $DB->update(
                    SupplierSecNumCloudTables::QUALIFICATIONS,
                    ['alert_tickets_id' => $ticketId],
                    ['id' => (int) $row['id']]
                );
                $count++;
            }
        }

        return $count;
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un fournisseur supprimé définitivement emporte sa qualification
     * SecNumCloud (le ticket d'alerte éventuel reste, c'est un ticket ordinaire).
     */
    public static function forgetSupplier(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Supplier || !$DB->tableExists(SupplierSecNumCloudTables::QUALIFICATIONS)) {
            return;
        }
        $DB->delete(SupplierSecNumCloudTables::QUALIFICATIONS, ['suppliers_id' => (int) $item->getID()]);
    }
}
