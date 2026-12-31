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

use Notification;
use NotificationTarget;
use Override;
use Session;

/**
 * Issue #774, lot 3 : écarts de compétence sans formation planifiée (CompetenceGapAlert::runAlerts()),
 * envoyés au responsable de la préparation à la certification et, au choix, au groupe RSSI ou au
 * responsable hiérarchique de chaque personne (cible proposée, jamais cochée par défaut).
 *
 * L'alerte cite des personnes de plusieurs entités : chaque destinataire reçoit son propre contenu,
 * limité aux écarts qu'il peut lire (CompetenceGapAlert::visibleGaps(), issue #1557), quelle que soit
 * la cible. validateSendTo() écarte celui qui n'a rien à lire. Un responsable hiérarchique qui n'est
 * destinataire qu'à ce titre ne reçoit que les écarts de ses collaborateurs.
 */
class NotificationTargetCompetenceGapAlert extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_CISO_GROUP = 1836;
    public const TARGET_SUPERVISOR = 1837;

    /** @var array<int, true> destinataires au seul titre de responsable hiérarchique */
    private array $supervisorsOnly = [];

    #[Override]
    public function getEvents()
    {
        return [
            CompetenceGapAlert::EVENT => __('Competence gaps without planned training', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(Notification::ITEM_USER, __('Owner of the certification readiness', 'grcmanager'));
        $this->addTarget(self::TARGET_CISO_GROUP, \GlpiPlugin\Grcmanager\CisoGroupWording::notificationTarget());
        $this->addTarget(self::TARGET_SUPERVISOR, __('Line manager of the person', 'grcmanager'));
    }

    /**
     * L'alerte est enregistrée dans l'entité racine et couvre toutes les entités : un destinataire
     * habilité seulement dans une sous-entité doit être retenu (son contenu est limité à ce qu'il lit).
     */
    #[Override]
    protected function isTargetItemRecursive(): bool
    {
        return true;
    }

    /** Un contenu par destinataire : GLPI garde un modèle rempli par valeur de ces informations. */
    #[Override]
    public function addAdditionnalUserInfo(array $data)
    {
        return ['users_id' => (int) ($data['users_id'] ?? 0)];
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $groupsId = AuditTeam::getCisoGroupId();
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_CISO_GROUP && $groupsId > 0) {
            $this->addForGroup(0, $groupsId);
        }
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_SUPERVISOR && $this->obj instanceof CompetenceGapAlert) {
            $this->addSupervisors($this->obj, (int) ($data['notifications_id'] ?? 0), $options);
        }
    }

    /**
     * Responsables hiérarchiques des personnes en écart. GLPI envoie dès la première cible qui retient
     * une personne : celles que les autres cibles de la notification retiennent aussi sont cherchées
     * d'abord, pour qu'elles reçoivent toute leur part et pas seulement celle de leurs collaborateurs.
     *
     * @param array<string, mixed> $options
     */
    private function addSupervisors(CompetenceGapAlert $alert, int $notificationsId, $options): void
    {
        global $DB;

        $others = clone $this;
        $others->clearAddressesList();
        if ($notificationsId > 0) {
            foreach (
                $DB->request([
                    'FROM'  => NotificationTarget::getTable(),
                    'WHERE' => [
                        'notifications_id' => $notificationsId,
                        'NOT'              => [
                            'items_id' => self::TARGET_SUPERVISOR,
                            'type'     => Notification::USER_TYPE,
                        ],
                    ],
                ]) as $target
            ) {
                $others->addForTarget($target, $options);
            }
        }
        $full = array_map('intval', array_column($others->getTargets(), 'users_id'));
        $supervisors = CompetenceGapAlert::supervisors(array_column($alert->gaps(), 'person'));
        foreach (array_unique($supervisors) as $usersId) {
            if (!in_array($usersId, $full, true)) {
                $this->supervisorsOnly[$usersId] = true;
            }
            $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        // Issue #1557 : seulement les écarts lisibles, donc rien à qui n'en lit aucun.
        $usersId = (int) ($infos['users_id'] ?? 0);
        if (
            !$this->obj instanceof CompetenceGapAlert
            || $this->obj->visibleGaps($usersId, isset($this->supervisorsOnly[$usersId])) === []
        ) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $events = $this->getAllEvents();
        /** @var CompetenceGapAlert $alert */
        $alert = $this->obj;
        // Sans destinataire (aperçu du modèle) : la part de la personne connectée.
        $usersId = (int) ($options['additionnaloption']['users_id'] ?? 0) ?: (int) Session::getLoginUserID(false);
        $reportsOnly = isset($this->supervisorsOnly[$usersId]);
        $gaps = $alert->visibleGaps($usersId, $reportsOnly);
        $competenceIds = array_values(array_unique(array_column($gaps, 'competence_id')));
        $competences = Competence::labelsFor($competenceIds);
        $titles = $alert->visibleTrainings($usersId, $gaps);
        $levels = IsmsFunction::levelLabels();

        $lines = [];
        foreach (array_slice($gaps, 0, CompetenceGapAlert::MAX_LISTED) as $gap) {
            $proposed = array_values(array_filter(array_map(
                static fn (int $id): string => $titles[$id] ?? '',
                $gap['trainings']
            )));
            $name = (string) getUserName($gap['person']);
            $competence = $competences[$gap['competence_id']] ?? '';
            $level = $levels[$gap['level']] ?? '';
            $lines[] = $proposed !== []
                ? sprintf(
                    __('- %1$s: %2$s, expected level %3$s (training to plan: %4$s)', 'grcmanager'),
                    $name,
                    $competence,
                    $level,
                    implode(', ', $proposed)
                )
                : sprintf(
                    __(
                        '- %1$s: %2$s, expected level %3$s (no training gives it yet: link one, or declare a proof)',
                        'grcmanager'
                    ),
                    $name,
                    $competence,
                    $level
                );
        }
        $more = count($gaps) - count($lines);
        if ($more > 0) {
            $lines[] = sprintf(__('Other gaps not listed here: %d', 'grcmanager'), $more);
        }

        $this->data['##competencegaps.action##'] = $events[$event] ?? '';
        $this->data['##competencegaps.gaps##']   = implode("\n", $lines);
        $this->data['##competencegaps.count##']  = (string) count($gaps);
        $this->data['##competencegaps.total##']  = (string) $alert->visibleTotal($usersId, $reportsOnly);
        $this->data['##competencegaps.url##']    = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . '/plugins/grcmanager/front/ismsfunction.php';

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'competencegaps.action' => _n('Event', 'Events', 1),
            'competencegaps.gaps'   => __('New gaps without planned training', 'grcmanager'),
            'competencegaps.count'  => __('Number of new gaps', 'grcmanager'),
            'competencegaps.total'  => __('Number of gaps without planned training', 'grcmanager'),
            'competencegaps.url'    => __('URL'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
