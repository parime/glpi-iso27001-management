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

namespace GlpiPlugin\Grcmanager;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Compat\Base\SoaVersionBase;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic;
use GlpiPlugin\Grcmanager\Services\Control\SoaReportBuilder;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Traits\IsmsScopedTrait;
use Html;
use NotificationEvent;
use Session;

/**
 * Issue #112 : version figée de la Déclaration d'Applicabilité soumise à l'approbation de la
 * direction (clause 5.1, engagement de la direction ; 6.1.3 d). Approbation native, sans
 * dépendance à assetsign (choix du mainteneur) :
 *
 * - une demande fige le rapport PDF de la SoA (SoaReportBuilder, le même que l'export) dans un
 *   Document GLPI lié à la version, avec l'empreinte SHA-256 du fichier et celle du contenu
 *   (SoaApprovalLogic::fingerprint()) ;
 * - chaque approbateur désigné approuve ou refuse depuis sa session GLPI authentifiée
 *   (front/soaapproval.php), date et commentaire conservés ; un refus suffit à refuser la version,
 *   l'accord de tous l'approuve ;
 * - une nouvelle demande rend obsolète toute version encore en attente ; toute modification
 *   ultérieure de la SoA est détectée par l'empreinte de contenu et appelle une nouvelle version.
 */
class SoaVersion extends SoaVersionBase
{
    // Issue #1531 : proposé seulement quand ISO 27001 est une norme active.
    use IsmsScopedTrait;

    public const RIGHTNAME = SectionRights::CONTROL;

    public const APPROVERS_TABLE = 'glpi_plugin_grcmanager_soaversions_users';

    public const REQUEST_EVENT = 'soa_approval_request';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_soaversions';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Approved SoA version', 'Approved SoA versions', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-signature';
    }

    // Versions créées uniquement par requestApproval() et jamais supprimées : c'est l'historique
    // des approbations que l'auditeur consulte.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        return [
            SoaApprovalLogic::VERSION_PENDING  => __('Awaiting approval', 'grcmanager'),
            SoaApprovalLogic::VERSION_APPROVED => __('Approved', 'grcmanager'),
            SoaApprovalLogic::VERSION_REJECTED => __('Rejected', 'grcmanager'),
            SoaApprovalLogic::VERSION_OBSOLETE => __('Obsolete', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getAnswerLabels(): array
    {
        return [
            SoaApprovalLogic::ANSWER_PENDING  => __('Pending', 'grcmanager'),
            SoaApprovalLogic::ANSWER_APPROVED => _x('masculine', 'Approved', 'grcmanager'),
            SoaApprovalLogic::ANSWER_REJECTED => _x('masculine', 'Rejected', 'grcmanager'),
        ];
    }

    /**
     * Issue #536 : empreinte de la SoA suivie par l'entité (par défaut l'entité active).
     */
    public static function currentFingerprint(?int $entityId = null): string
    {
        global $DB;

        $rows = iterator_to_array($DB->request([
            'FROM'  => Control::getTable(),
            'WHERE' => EntityPerimeter::controlCriteria($entityId),
        ]), false);

        // Issue #609 : codes des mesures compensatoires liées, partie du contenu de la SoA.
        $compensating = Control::compensatingCodesByControl(array_map(
            static fn (array $row): int => (int) $row['id'],
            $rows
        ));
        foreach ($rows as &$row) {
            $row['compensating_controls'] = implode(',', $compensating[(int) $row['id']] ?? []);
        }
        unset($row);

        return SoaApprovalLogic::fingerprint($rows);
    }

    /**
     * Issue #536 : versions de la SoA suivie par l'entité (par défaut l'entité active).
     *
     * @return array<string, int>
     */
    public static function entityCriteria(?int $entityId = null): array
    {
        return [self::getTable() . '.entities_id' => EntityPerimeter::soaEntity($entityId)];
    }

    /**
     * @return array<string, mixed>|null dernière version au statut donné, pour la SoA suivie par
     *     l'entité (par défaut l'entité active)
     */
    public static function latest(string $status, ?int $entityId = null): ?array
    {
        global $DB;

        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['status' => $status] + self::entityCriteria($entityId),
                'ORDER' => 'version DESC',
                'LIMIT' => 1,
            ]) as $row
        ) {
            return $row;
        }

        return null;
    }

    /**
     * @return list<array{users_id: int, name: string, status: string, date_answered: string|null, comment: string}>
     */
    public static function getApprovers(int $versionId): array
    {
        global $DB;

        $approvers = [];
        foreach (
            $DB->request([
                'FROM'  => self::APPROVERS_TABLE,
                'WHERE' => ['plugin_grcmanager_soaversions_id' => $versionId],
                'ORDER' => 'id ASC',
            ]) as $row
        ) {
            $approvers[] = [
                'users_id'      => (int) $row['users_id'],
                // Issue #618 : réponse d'un suppléant, « X pour le compte de Y » (historique, PDF,
                // notifications).
                'users_id_substitute' => (int) ($row['users_id_substitute'] ?? 0),
                'name'          => (int) ($row['users_id_substitute'] ?? 0) > 0
                    ? Delegation::onBehalfLabel((int) $row['users_id_substitute'], (int) $row['users_id'])
                    : getUserName((int) $row['users_id']),
                'status'        => (string) $row['status'],
                'date_answered' => $row['date_answered'],
                'comment'       => (string) ($row['comment'] ?? ''),
            ];
        }

        return $approvers;
    }

    /**
     * Versions en attente pour lesquelles $usersId n'a pas encore répondu.
     *
     * @return list<array<string, mixed>>
     */
    public static function pendingForUser(int $usersId): array
    {
        global $DB;

        $versions = [];
        foreach (
            $DB->request([
                'SELECT'     => ['versions.*'],
                'FROM'       => self::getTable() . ' AS versions',
                'INNER JOIN' => [
                    self::APPROVERS_TABLE . ' AS approvers' => [
                        'FKEY' => ['approvers' => 'plugin_grcmanager_soaversions_id', 'versions' => 'id'],
                    ],
                ],
                'WHERE'      => [
                    'versions.status'    => SoaApprovalLogic::VERSION_PENDING,
                    'approvers.users_id' => $usersId,
                    'approvers.status'   => SoaApprovalLogic::ANSWER_PENDING,
                ],
                'ORDER'      => 'versions.version DESC',
            ]) as $row
        ) {
            $versions[] = $row;
        }

        return $versions;
    }

    /**
     * Issue #618 : versions en attente de la réponse d'un titulaire absent que $substituteId remplace
     * pour ce type de décision, sauf celles qu'il approuve lui-même (il ne vote pas deux fois).
     * Chaque ligne porte le titulaire (on_behalf_of, on_behalf_name, absent_until).
     *
     * @return list<array<string, mixed>>
     */
    public static function pendingOnBehalf(int $substituteId): array
    {
        $versions = [];
        foreach (Delegation::holdersFor($substituteId, DelegationRules::TYPE_SOA_APPROVAL) as $holderId => $period) {
            foreach (self::pendingForUser($holderId) as $row) {
                if (self::canAnswerOnBehalf((int) $row['id'], $holderId, $substituteId)) {
                    $versions[] = $row + [
                        'on_behalf_of'   => $holderId,
                        'on_behalf_name' => getUserName($holderId),
                        'absent_until'   => (string) Html::convDateTime($period['end']),
                    ];
                }
            }
        }

        return $versions;
    }

    /**
     * Le suppléant peut-il répondre à cette version pour le compte du titulaire ? Délégation en
     * cours pour ce type, titulaire en attente, suppléant hors des approbateurs de la version.
     */
    public static function canAnswerOnBehalf(int $versionId, int $holderId, int $substituteId): bool
    {
        if (!Delegation::isSubstituteOf($substituteId, $holderId, DelegationRules::TYPE_SOA_APPROVAL)) {
            return false;
        }
        $approvers = self::getApprovers($versionId);
        $pending = array_filter(
            $approvers,
            static fn (array $approver): bool => $approver['status'] === SoaApprovalLogic::ANSWER_PENDING
        );

        return DelegationRules::canAnswerApproval(
            $substituteId,
            $holderId,
            array_map('intval', array_column($approvers, 'users_id')),
            array_map('intval', array_column($pending, 'users_id'))
        );
    }

    /**
     * Liste des approbateurs du formulaire de demande d'approbation (front/soaapproval.php).
     *
     * Issue #648 : User::dropdown ne suffixe pas le nom d'une liste multiple ; sans « [] », PHP ne
     * garde que la dernière valeur envoyée et un seul approbateur était enregistré.
     */
    public static function approverDropdown(): string
    {
        return (string) \User::dropdown([
            'name'     => 'approvers[]',
            'value'    => [],
            'multiple' => true,
            'width'    => '100%',
            'right'    => 'all',
            'display'  => false,
        ]);
    }

    /**
     * Fige la SoA actuelle et la soumet aux approbateurs.
     *
     * @param list<int> $approverIds
     * @return int ID de la nouvelle version, 0 en cas d'échec
     */
    public static function requestApproval(array $approverIds, string $comment): int
    {
        global $DB;

        // Séparation des tâches : celui qui fige et soumet la version ne peut pas l'approuver lui-même,
        // sinon l'approbation (preuve d'audit ISO 27001, clause 6.1.3 d) se réduirait à une signature
        // de sa propre main.
        $requesterId = (int) Session::getLoginUserID();
        $approverIds = array_values(array_unique(array_filter(
            array_map('intval', $approverIds),
            static fn (int $id): bool => $id > 0
        )));
        if (in_array($requesterId, $approverIds, true)) {
            $approverIds = array_values(array_diff($approverIds, [$requesterId]));
            Session::addMessageAfterRedirect(
                __('You cannot approve your own request: you have been removed from the approvers.', 'grcmanager'),
                false,
                WARNING
            );
        }
        if ($approverIds === []) {
            Session::addMessageAfterRedirect(__('Choose at least one approver.', 'grcmanager'), false, ERROR);

            return 0;
        }

        // Issue #536 : la version porte sur la SoA suivie par l'entité active ; numérotation et
        // versions en attente propres à cette SoA.
        $entityId = EntityPerimeter::soaEntity();
        if (EntityPerimeter::hasSession() && !Session::haveAccessToEntity($entityId)) {
            Session::addMessageAfterRedirect(
                __(
                    'This entity follows the SoA of a parent entity: only that entity can submit it for approval.',
                    'grcmanager'
                ),
                false,
                ERROR
            );

            return 0;
        }
        $lastVersion = (int) ($DB->request([
            'SELECT' => ['MAX' => 'version AS v'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['entities_id' => $entityId],
        ])->current()['v'] ?? 0);
        $versionNumber = $lastVersion + 1;
        $fingerprint   = self::currentFingerprint($entityId);
        $requestedBy   = (int) Session::getLoginUserID();
        $now           = date('Y-m-d H:i:s');

        // Une version encore en attente devient obsolète : elle ne décrit plus la SoA à approuver.
        $DB->update(
            self::getTable(),
            ['status' => SoaApprovalLogic::VERSION_OBSOLETE, 'date_mod' => $now],
            ['status' => SoaApprovalLogic::VERSION_PENDING, 'entities_id' => $entityId]
        );

        $version = new self();
        $id = (int) $version->add([
            'entities_id'  => $entityId,
            'is_recursive' => 1,
            'version'     => $versionNumber,
            'status'      => SoaApprovalLogic::VERSION_PENDING,
            'fingerprint' => $fingerprint,
            'users_id'    => $requestedBy,
            'comment'     => $comment,
        ]);
        if ($id <= 0) {
            return 0;
        }

        foreach ($approverIds as $approverId) {
            $DB->insert(self::APPROVERS_TABLE, [
                'plugin_grcmanager_soaversions_id' => $id,
                'users_id'                         => $approverId,
                'status'                           => SoaApprovalLogic::ANSWER_PENDING,
                'date_creation'                    => $now,
            ]);
        }

        $pdf = PdfRenderer::renderHtmlToPdf(SoaReportBuilder::renderHtml($entityId, [
            'version'      => $versionNumber,
            'requested_at' => Html::convDateTime($now),
            'requested_by' => getUserName($requestedBy),
            'fingerprint'  => $fingerprint,
            'approvers'    => array_map(static fn (int $userId): string => getUserName($userId), $approverIds),
        ]));
        $documentsId = self::attachPdf($id, $versionNumber, $pdf);

        $version->update([
            'id'           => $id,
            'documents_id' => $documentsId,
            'pdf_sha256'   => hash('sha256', $pdf),
        ]);

        NotificationEvent::raiseEvent(self::REQUEST_EVENT, $version, ['entities_id' => $entityId]);

        return $id;
    }

    /**
     * Réponse d'un approbateur désigné (seulement tant que la version est en attente).
     */
    public static function answer(
        int $versionId,
        int $usersId,
        bool $approve,
        string $comment,
        int $substituteId = 0
    ): bool {
        global $DB;

        $version = new self();
        if (!$version->getFromDB($versionId) || $version->fields['status'] !== SoaApprovalLogic::VERSION_PENDING) {
            return false;
        }
        // Issue #618 : réponse d'un suppléant pour le compte du titulaire absent $usersId.
        if ($substituteId > 0 && !self::canAnswerOnBehalf($versionId, $usersId, $substituteId)) {
            return false;
        }

        $DB->update(self::APPROVERS_TABLE, [
            'status'        => $approve ? SoaApprovalLogic::ANSWER_APPROVED : SoaApprovalLogic::ANSWER_REJECTED,
            'comment'       => $comment,
            'date_answered' => date('Y-m-d H:i:s'),
            'users_id_substitute' => max(0, $substituteId),
        ], [
            'plugin_grcmanager_soaversions_id' => $versionId,
            'users_id'                         => $usersId,
            'status'                           => SoaApprovalLogic::ANSWER_PENDING,
        ]);
        if ($DB->affectedRows() === 0) {
            return false;
        }
        if ($substituteId > 0) {
            Delegation::record(
                DelegationRules::TYPE_SOA_APPROVAL,
                self::class,
                $versionId,
                (int) $version->fields['entities_id'],
                sprintf(__('Statement of Applicability, version %d', 'grcmanager'), (int) $version->fields['version']),
                $approve ? SoaApprovalLogic::ANSWER_APPROVED : SoaApprovalLogic::ANSWER_REJECTED,
                $usersId,
                $substituteId
            );
        }

        $status = SoaApprovalLogic::versionStatus(array_column(self::getApprovers($versionId), 'status'));
        if ($status !== SoaApprovalLogic::VERSION_PENDING) {
            $version->update([
                'id'            => $versionId,
                'status'        => $status,
                'date_answered' => date('Y-m-d H:i:s'),
            ]);
        }

        return true;
    }

    private static function attachPdf(int $versionId, int $versionNumber, string $pdf): int
    {
        // Document::add() déplace le fichier depuis GLPI_TMP_DIR (même procédé qu'assetsign).
        $fileName = sprintf('soa-version-%d-%s.pdf', $versionNumber, date('Ymd-His'));
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }

        // Document::add() empile des messages techniques (« Création du répertoire PDF/8f »,
        // « Document copié avec succès ») qui n'ont pas de sens pour l'utilisateur : on les retire.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $document = new Document();
        $documentsId = (int) $document->add([
            'name'          => sprintf(__('Statement of Applicability - version %d', 'grcmanager'), $versionNumber),
            // Lisible avec le seul droit de lire la SoA (RestrictedDocument), jamais
            // avec le droit Documents des sous-entités (trouvé par le contrôle commun,
            // parime/glpi-plugin-security).
            'entities_id'   => 0,
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId > 0) {
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => self::class,
                'items_id'     => $versionId,
            ]);
            $version = new self();
            if ($version->getFromDB($versionId)) {
                RestrictedDocument::register($documentsId, $version);
            }
        }

        return $documentsId;
    }
}
