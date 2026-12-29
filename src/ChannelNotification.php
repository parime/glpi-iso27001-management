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
use Config;
use Entity;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\QualifiedIncidentTables;
use GlpiPlugin\Grcmanager\Services\Notification\ChannelRules;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationHtml;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use Notification;
use Notification_NotificationTemplate;
use NotificationEvent;
use NotificationMailing;
use NotificationSetting;
use NotificationTemplate;
use NotificationTemplateTranslation;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #1906 : événements de GRC envoyés à l'adresse d'un canal d'équipe (Teams...), par les
 * notifications de GLPI.
 *
 * Les webhooks natifs de GLPI ne conviennent pas : la liste de leurs types d'objets est fixe
 * (Webhook::getAPIItemtypeData() de GLPI 11 et 12, sans hook de plugin) et Webhook::raise() ignore
 * tout autre type. Aucun envoi HTTP n'est réécrit ici, et aucune route d'API n'est ajoutée.
 *
 * - Rien n'est actif, ni même créé, tant qu'un administrateur n'a pas saisi l'adresse et coché des
 *   événements : la notification et son modèle, propres au canal, sont créés à ce moment-là. Les
 *   notifications existantes ne changent pas.
 * - Un canal n'a pas de compte GLPI, donc pas de droits. Le contenu est réduit pour lui quel que soit
 *   le modèle (Traits\ChannelNotificationTargetTrait) : événement, type, identifiant, état et lien, et
 *   le titre seulement si l'administrateur l'a demandé.
 * - Registres sensibles exclus : ils n'ont pas cette cible, et les objets qui en viennent sont refusés
 *   (isExcluded()).
 */
final class ChannelNotification
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const EMAIL_KEY = 'channel_email';
    public const ENTITY_KEY = 'channel_entities_id';
    public const RECURSIVE_KEY = 'channel_is_recursive';
    public const TITLE_KEY = 'channel_with_title';
    /** Notifications créées pour le canal, par événement (identifiants de cette instance). */
    public const NOTIFICATIONS_KEY = 'channel_notification_ids';

    public const EVENT_INCIDENT_QUALIFIED = 'qualified';
    public const EVENT_RISK_ABOVE_APPETITE = 'above_appetite';
    public const EVENT_NONCONFORMITY_OPENED = 'nonconformity_opened';

    /**
     * Événements proposés, par clé : type d'objet et événement de la notification de GLPI.
     *
     * @return array<string, array{class-string<CommonDBTM>, string}>
     */
    public static function events(): array
    {
        return [
            'incident'      => [PluginGrcmanagerSecurityIncident::class, self::EVENT_INCIDENT_QUALIFIED],
            'risk'          => [Risk::class, self::EVENT_RISK_ABOVE_APPETITE],
            'kri'           => [RiskIndicator::class, KriAlert::EVENT_ALERT],
            'evidence'      => [Evidence::class, Evidence::EXPIRING_EVENT],
            'nonconformity' => [Nonconformity::class, self::EVENT_NONCONFORMITY_OPENED],
            'soa'           => [SoaVersion::class, SoaVersion::REQUEST_EVENT],
            'policy'        => [PolicyVersion::class, PolicyVersion::REQUEST_EVENT],
        ];
    }

    /**
     * @return array<string, string> clé d'événement => libellé
     */
    public static function labels(): array
    {
        return [
            'incident'      => __('Security incident qualified', 'grcmanager'),
            'risk'          => __('Risk above appetite', 'grcmanager'),
            'kri'           => __('Risk indicator (KRI) in alert', 'grcmanager'),
            'evidence'      => __('Evidence to renew', 'grcmanager'),
            'nonconformity' => __('Non-conformity opened', 'grcmanager'),
            'soa'           => __('SoA approval requested', 'grcmanager'),
            'policy'        => __('Policy approval requested', 'grcmanager'),
        ];
    }

    public static function isChannelEvent(string $event): bool
    {
        return in_array($event, array_column(self::events(), 1), true);
    }

    // ------------------------------------------------------------------ Réglages.

    /**
     * @return array{email: string, entities_id: int, is_recursive: bool, with_title: bool}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [
            self::EMAIL_KEY, self::ENTITY_KEY, self::RECURSIVE_KEY, self::TITLE_KEY,
        ]);
        $email = (string) ($values[self::EMAIL_KEY] ?? '');

        return [
            // Contrôlée aussi à la lecture : la valeur peut venir d'un fichier de réglages.
            'email'        => $email !== '' && NotificationMailing::isUserAddressValid($email) ? $email : '',
            'entities_id'  => max(0, (int) ($values[self::ENTITY_KEY] ?? 0)),
            'is_recursive' => (string) ($values[self::RECURSIVE_KEY] ?? '0') === '1',
            'with_title'   => (string) ($values[self::TITLE_KEY] ?? '0') === '1',
        ];
    }

    /**
     * Droit de modifier la configuration du plugin, et accès à l'entité déjà réglée : l'administrateur
     * d'une autre entité ne détourne pas le canal, et ne lit pas son adresse.
     */
    public static function canManage(): bool
    {
        if (!(bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)) {
            return false;
        }
        $settings = self::settings();

        return $settings['email'] === '' || self::canAccessScope($settings['entities_id'], $settings['is_recursive']);
    }

    private static function canAccessScope(int $entity, bool $recursive): bool
    {
        return !(new Entity())->getFromDB($entity)
            || Session::haveAccessToAllOfEntities($recursive ? self::withSubEntities($entity) : [$entity]);
    }

    /**
     * @return list<int>
     */
    private static function withSubEntities(int $entity): array
    {
        return array_values(array_map('intval', getSonsOf(Entity::getTable(), $entity)));
    }

    /**
     * Enregistre l'adresse, l'entité, le titre et les événements cochés, avec une ligne au journal
     * d'audit s'il y a un changement. Une adresse ou une entité refusée n'enregistre rien.
     *
     * @param list<string> $events clés de events() cochées
     * @return string '' si tout est enregistré, sinon « email », « entity » ou « right »
     */
    public static function save(string $email, int $entity, bool $recursive, bool $withTitle, array $events): string
    {
        if (!self::canManage()) {
            return 'right';
        }
        $email = trim($email);
        if ($email !== '' && (mb_strlen($email) > 255 || !NotificationMailing::isUserAddressValid($email))) {
            return 'email';
        }
        if (!(new Entity())->getFromDB($entity) || !self::canAccessScope($entity, $recursive)) {
            return 'entity';
        }

        $before = self::settings() + ['events' => self::activeEvents()];
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::EMAIL_KEY     => $email,
            self::ENTITY_KEY    => (string) $entity,
            self::RECURSIVE_KEY => $recursive ? '1' : '0',
            self::TITLE_KEY     => $withTitle ? '1' : '0',
        ]);
        self::activate($events);
        $after = self::settings() + ['events' => self::activeEvents()];

        $changes = [];
        foreach ($after as $key => $value) {
            if ($value !== $before[$key]) {
                $changes['channel_' . $key] = ['from' => $before[$key], 'to' => $value];
            }
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }

        return '';
    }

    // ------------------------------------------------------------------ Notifications du canal.

    /**
     * Notifications créées pour le canal et toujours présentes.
     *
     * @return array<string, Notification>
     */
    private static function notifications(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::NOTIFICATIONS_KEY]);
        $ids = json_decode((string) ($values[self::NOTIFICATIONS_KEY] ?? ''), true);
        $found = [];
        foreach (self::events() as $key => [$itemtype, $event]) {
            $notification = new Notification();
            $id = is_array($ids) ? (int) ($ids[$key] ?? 0) : 0;
            if (
                $id > 0 && $notification->getFromDB($id)
                && $notification->fields['itemtype'] === $itemtype && $notification->fields['event'] === $event
            ) {
                $found[$key] = $notification;
            }
        }

        return $found;
    }

    /**
     * @return list<string> clés des événements dont la notification du canal est active
     */
    public static function activeEvents(): array
    {
        $active = array_filter(
            self::notifications(),
            static fn (Notification $notification): bool => (bool) $notification->fields['is_active']
        );

        return array_keys($active);
    }

    /**
     * Active les notifications des événements cochés (créées au besoin) et désactive les autres.
     *
     * @param list<string> $events
     */
    private static function activate(array $events): void
    {
        $notifications = self::notifications();
        $ids = [];
        foreach (array_keys(self::events()) as $key) {
            $wanted = in_array($key, $events, true);
            $notification = $notifications[$key] ?? null;
            if ($notification === null) {
                if ($wanted) {
                    $ids[$key] = self::createNotification($key);
                }
                continue;
            }
            $ids[$key] = (int) $notification->getID();
            if ((bool) $notification->fields['is_active'] !== $wanted) {
                $notification->update(['id' => $ids[$key], 'is_active' => $wanted ? 1 : 0]);
            }
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::NOTIFICATIONS_KEY => (string) json_encode($ids)]);
    }

    private static function createNotification(string $key): int
    {
        global $DB, $CFG_GLPI;

        [$itemtype, $event] = self::events()[$key];
        $name = NotificationTemplateDefaults::NAME_PREFIX
            . sprintf(__('%1$s: %2$s'), __('Team channel', 'grcmanager'), self::labels()[$key]);
        $templateId = (int) (new NotificationTemplate())->add(['name' => $name, 'itemtype' => $itemtype]);
        foreach (array_merge([''], NotificationTemplateDefaults::LANGUAGES) as $language) {
            $DB->insert(NotificationTemplateTranslation::getTable(), [
                'notificationtemplates_id' => $templateId,
                'language'                 => $language,
            ] + self::template(MoCatalog::translator($language)));
        }
        $notificationId = (int) (new Notification())->add([
            'name'             => $name,
            'entities_id'      => 0,
            'is_recursive'     => 1,
            'itemtype'         => $itemtype,
            'event'            => $event,
            'is_active'        => 1,
            // Ni pièce jointe, ni réponse par e-mail.
            'attach_documents' => NotificationSetting::ATTACH_NO_DOCUMENT,
            'allow_response'   => 0,
        ]);
        $DB->insert(Notification_NotificationTemplate::getTable(), [
            'notifications_id'         => $notificationId,
            'mode'                     => Notification_NotificationTemplate::MODE_MAIL,
            'notificationtemplates_id' => $templateId,
        ]);
        $DB->insert('glpi_notificationtargets', [
            'notifications_id' => $notificationId,
            'type'             => Notification::USER_TYPE,
            'items_id'         => NotificationSupport::TARGET_CHANNEL,
        ]);

        return $notificationId;
    }

    /**
     * Modèle propre au canal, le même pour tous les événements, dans la langue du traducteur.
     *
     * @param callable(string): string $t
     * @return array{subject: string, content_text: string, content_html: string}
     */
    public static function template(callable $t): array
    {
        $line = static fn (string $label, string $tag): string
            => sprintf($t('%1$s: %2$s'), $t($label), '##channel.' . $tag . '##');
        $lines = [
            $line('Type', 'type'),
            $line('Identifier', 'id'),
            $line('Level or status', 'state'),
        ];
        $title = '##IFchannel.title##' . $line('Title', 'title') . '##ENDIFchannel.title##';
        $advice = $t('The details stay in GLPI: open the link and sign in to read them with your own rights.');

        return [
            'subject'      => '##channel.event## (##channel.type## ##channel.id##)',
            'content_text' => "##channel.event##\n\n" . implode("\n", $lines) . "\n" . $title . "\n\n"
                . "##channel.url##\n\n" . $advice,
            'content_html' => NotificationHtml::render([
                NotificationHtml::strong('##channel.event##'),
                NotificationHtml::lines($lines),
                NotificationHtml::lines([$title]),
                NotificationHtml::link('##channel.url##', '##channel.url##'),
                NotificationHtml::lines([$advice]),
            ]),
        ];
    }

    // ------------------------------------------------------------------ Envoi.

    /** Cet événement peut-il partir vers le canal ? */
    public static function accepts(string $event, ?object $item, int $entity): bool
    {
        if (!$item instanceof CommonDBTM || !in_array([$item::class, $event], self::events(), true)) {
            return false;
        }
        $settings = self::settings();

        return $settings['email'] !== ''
            && ChannelRules::coversEntity(
                self::entityOf($item, $entity),
                $settings['entities_id'],
                $settings['is_recursive'],
                $settings['is_recursive'] ? self::withSubEntities($settings['entities_id']) : []
            )
            && !self::isExcluded($item);
    }

    /** Une preuve n'a pas d'entité : celle de l'objet qu'elle justifie. */
    private static function entityOf(CommonDBTM $item, int $entity): int
    {
        $parent = $item instanceof Evidence ? $item->getParent() : null;

        return $parent !== null && $parent->isEntityAssign() ? (int) $parent->getEntityID() : $entity;
    }

    /**
     * Objet lié à un registre sensible (violation de données personnelles, signalement d'une alerte
     * interne), exercice, preuve dont l'objet a disparu ou est exclu, ou indicateur tiré d'une recherche
     * enregistrée (données quelconques).
     *
     * Issue #1947 : la provenance (RestrictedOrigin) compte aussi, même quand le registre ne porte plus le
     * lien, et une copie suit les exclusions de son original. Dans le doute, rien n'est envoyé.
     */
    public static function isExcluded(CommonDBTM $item): bool
    {
        if ($item instanceof PluginGrcmanagerSecurityIncident) {
            return self::isSensitiveIncident($item->fields) || self::isIncidentExcluded((int) $item->getID());
        }
        if ($item instanceof Nonconformity) {
            $incidentId = (int) ($item->fields[DataBreach::INCIDENT_FK] ?? 0);
            if ($incidentId > 0 && self::isIncidentExcluded($incidentId)) {
                return true;
            }
            foreach (RestrictedOrigin::exercisesOfNonconformity((int) $item->getID()) as $exerciseId) {
                if (self::isExerciseExcluded($exerciseId)) {
                    return true;
                }
            }

            return false;
        }
        if ($item instanceof Risk) {
            return RestrictedOrigin::isRiskFromAlert((int) $item->getID());
        }

        if ($item instanceof Evidence) {
            $parent = $item->getParent();

            return $parent === null || self::isExcluded($parent);
        }

        return $item instanceof RiskIndicator
            && ($item->fields['source'] ?? '') === RiskIndicatorSavedSearch::SOURCE;
    }

    /**
     * Exercice, ou cellule de crise d'un incident exclu ; exclu aussi si l'exercice ou son incident n'existe
     * plus. 0 (aucun exercice) : non exclu.
     */
    public static function isExerciseExcluded(int $exerciseId): bool
    {
        if ($exerciseId <= 0) {
            return false;
        }
        $exercise = new CrisisExercise();

        return !$exercise->getFromDB($exerciseId)
            || self::isIncidentExcluded((int) ($exercise->fields[DataBreach::INCIDENT_FK] ?? 0));
    }

    /** Incident exclu par lui-même ou par un original dont il est la copie ; exclu s'il n'existe plus. */
    private static function isIncidentExcluded(int $incidentId): bool
    {
        global $DB;

        $lineage = RestrictedOrigin::lineage($incidentId);
        if ($lineage === []) {
            return true;
        }
        $found = false;
        foreach (
            $DB->request([
                'SELECT' => ['id', 'personal_data_breach', 'category', 'is_exercise'],
                'FROM'   => PluginGrcmanagerSecurityIncident::getTable(),
                'WHERE'  => ['id' => $lineage],
            ]) as $row
        ) {
            if (self::isSensitiveIncident($row)) {
                return true;
            }
            $found = $found || (int) $row['id'] === $incidentId;
        }

        return !$found || RestrictedOrigin::hasSensitiveIncident($lineage);
    }

    /** @param array<string, mixed> $fields */
    private static function isSensitiveIncident(array $fields): bool
    {
        return !empty($fields['personal_data_breach'])
            || ($fields['category'] ?? '') === 'data_breach'
            || !empty($fields['is_exercise']);
    }

    /**
     * Contenu du message, dans la langue de la session (celle du modèle au moment de l'envoi).
     *
     * @param array<string, mixed> $data    balises déjà calculées par la cible de la notification
     * @param array<string, mixed> $options options de l'événement
     * @return array<string, string>
     */
    public static function content(string $event, CommonDBTM $item, array $data, array $options): array
    {
        $key = (string) array_search([$item::class, $event], self::events(), true);
        $tag = static fn (string $name): string => is_scalar($data["##$name##"] ?? null)
            ? (string) $data["##$name##"]
            : '';
        $fields = $item->fields;
        $incidentTag = strtolower(PluginGrcmanagerSecurityIncident::class);
        [$state, $title, $url] = match ($key) {
            'incident' => [
                PluginGrcmanagerSecurityIncident::getSeverities()[$fields['severity'] ?? ''] ?? '',
                (string) ($fields['name'] ?? ''),
                $tag($incidentTag . '.url'),
            ],
            'risk' => [
                RiskAppetite::getPositions()[$fields['appetite_position'] ?? ''] ?? '',
                (string) ($fields['title'] ?? ''),
                $tag('risk.url'),
            ],
            'kri' => [$tag('kri.status'), $tag('kri.name'), $tag('kri.url')],
            'evidence' => [
                sprintf(__('%1$s: %2$s'), __('Valid until', 'grcmanager'), $tag('evidence.validuntil')),
                $tag('evidence.document'),
                $tag('evidence.url'),
            ],
            'nonconformity' => [$tag('nc.severity'), $tag('nc.title'), $tag('nc.url')],
            'soa' => [SoaVersion::getStatuses()[$fields['status'] ?? ''] ?? '', '', $tag('soa.url')],
            'policy' => [
                PolicyVersion::getStatuses()[$fields['status'] ?? ''] ?? '',
                $tag('policyapproval.title'),
                $tag('policyapproval.url'),
            ],
            default => ['', '', ''],
        };

        return [
            'event' => self::labels()[$key] ?? '',
            'type'  => $item::getTypeName(1),
            'id'    => (string) $item->getID(),
            'state' => $state,
            'title' => self::mayShowTitle($item, $options) ? $title : '',
            'url'   => $url,
        ];
    }

    /**
     * Titre : jamais par défaut. Même quand il est demandé, il est retiré d'un risque tant que les
     * notifications des registres sensibles sont sans détail, et d'une non-conformité réservée aux
     * personnes qui ont accès à sa norme.
     *
     * @param array<string, mixed> $options
     */
    private static function mayShowTitle(CommonDBTM $item, array $options): bool
    {
        if (!self::settings()['with_title']) {
            return false;
        }
        if ($item instanceof Risk) {
            return !SensitiveNotification::isMinimal();
        }

        return !$item instanceof Nonconformity
            || (empty($options['standard_restricted'])
                && ItemStandard::of(Nonconformity::class, (int) $item->getID()) === []);
    }

    // ------------------------------------------------------------------ Changements d'état.

    /**
     * Incident qui vient de quitter l'état « Nouveau » : une seule fois dans sa vie, même s'il y revient.
     */
    public static function incidentSaved(PluginGrcmanagerSecurityIncident $incident, int $previousStatus): void
    {
        global $DB;

        $id = (int) $incident->getID();
        $fresh = new PluginGrcmanagerSecurityIncident();
        if (
            !$fresh->getFromDB($id)
            || !ChannelRules::isQualified($previousStatus, (int) $fresh->fields['status'])
            || countElementsInTable(QualifiedIncidentTables::TABLE, [DataBreach::INCIDENT_FK => $id]) > 0
        ) {
            return;
        }
        $DB->insert(QualifiedIncidentTables::TABLE, [
            DataBreach::INCIDENT_FK => $id,
            'date_creation'         => date('Y-m-d H:i:s'),
        ]);
        if (empty($incident->input['_disablenotif']) && !$incident->channelRestricted) {
            NotificationEvent::raiseEvent(self::EVENT_INCIDENT_QUALIFIED, $fresh);
        }
    }

    /** Risque dont la position par rapport à l'appétence vient d'être enregistrée. */
    public static function riskPositionSaved(int $riskId, string $previousPosition): void
    {
        $risk = new Risk();
        if (
            $risk->getFromDB($riskId)
            && ChannelRules::crossesAppetite(
                $previousPosition,
                (string) ($risk->fields['appetite_position'] ?? ''),
                (string) ($risk->fields['status'] ?? '')
            )
        ) {
            NotificationEvent::raiseEvent(self::EVENT_RISK_ABOVE_APPETITE, $risk);
        }
    }

    /**
     * Non-conformité créée ouverte, rouverte, ou observation requalifiée en non-conformité.
     *
     * @param array{finding_type: string, status: string}|null $previous null à la création
     */
    public static function nonconformitySaved(Nonconformity $item, ?array $previous): void
    {
        $fresh = new Nonconformity();
        if (
            $item->channelExcluded
            || !$fresh->getFromDB((int) $item->getID())
            || !ChannelRules::isOpenNonconformity(
                (string) $fresh->fields['finding_type'],
                (string) $fresh->fields['status']
            )
            || ($previous !== null
                && ChannelRules::isOpenNonconformity($previous['finding_type'], $previous['status']))
        ) {
            return;
        }
        NotificationEvent::raiseEvent(self::EVENT_NONCONFORMITY_OPENED, $fresh, [
            'standard_restricted' => $item->channelRestricted,
        ]);
    }
}
