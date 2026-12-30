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

use Dropdown;
use GlpiPlugin\Grcmanager\Services\Breach\BreachRules;
use GlpiPlugin\Grcmanager\Services\Breach\DataClassLabels;
use GlpiPlugin\Grcmanager\Services\Notification\IsmsRoleTargets;
use Html;
use NotificationTarget;
use Override;
use User;
use UserEmail;

/**
 * Issue #183 : « nouvelles expositions à des fuites de données », envoyée par la tâche planifiée
 * breachmonitor. Contenu minimal (registre sensible) : le nombre et le lien vers le registre, jamais
 * d'adresse, d'utilisateur ni de nom de fuite. Destinataires : le groupe RSSI de GRC Manager (cible
 * propre, hors de la plage du cœur) et, par défaut, l'administrateur GLPI. Issue #1054 : aussi le
 * groupe DPO (par défaut) et, au choix de l'administrateur, les adresses génériques du RSSI et du
 * DPO (rôles du SMSI ; le contenu minimal permet d'écrire à une adresse qui n'est pas un compte).
 *
 * Issue #1960 : second événement, adressé à la personne concernée (Services\Breach\PersonNotice) et
 * désactivé par défaut. Il donne le détail de ses expositions, donc il n'est remis qu'à elle, quels que
 * soient les destinataires ajoutés dans la notification (validateSendTo()), et son texte est chiffré dans
 * la file d'attente de GLPI.
 */
class NotificationTargetBreachExposure extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    use IsmsRoleTargets;

    public const TARGET_CISO_GROUP = 1830;
    /** Issue #1960 : personne concernée par les expositions du message. */
    public const TARGET_PERSON = 1960;
    // Issue #1054 : cibles des rôles du SMSI (communes, voir IsmsRoleTargets), déclarées ici aussi
    // pour le contrôle des cibles de la classe (SecurityReviewTest, contrôles dans un vrai GLPI).
    public const TARGET_CISO_EMAIL = IsmsRoles::TARGET_CISO_EMAIL;
    public const TARGET_DPO_GROUP = IsmsRoles::TARGET_DPO_GROUP;
    public const TARGET_DPO_EMAIL = IsmsRoles::TARGET_DPO_EMAIL;

    #[Override]
    public function getEvents()
    {
        return [
            BreachExposure::NEW_EXPOSURES_EVENT => __('New data breach exposures', 'grcmanager'),
            BreachExposure::PERSON_EVENT => __('Data breach: message to the person concerned', 'grcmanager'),
        ];
    }

    /** Personne à qui le message en cours est destiné (0 pour l'événement du RSSI). */
    private function personId(): int
    {
        return (int) ($this->options['person_users_id'] ?? 0);
    }

    /** Le détail des expositions d'une personne n'est pas lisible dans la file d'attente. */
    #[Override]
    public function canNotificationContentBeDisclosed(string $event): bool
    {
        return $event !== BreachExposure::PERSON_EVENT && parent::canNotificationContentBeDisclosed($event);
    }

    /** Message à la personne concernée : elle seule, même si elle l'a elle-même déclenché. */
    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if ($event !== BreachExposure::PERSON_EVENT) {
            return parent::validateSendTo($event, $infos, $notify_me, $emitter);
        }
        $usersId = (int) ($infos['users_id'] ?? 0);

        return $usersId > 0
            && $usersId === $this->personId()
            && parent::validateSendTo($event, $infos, true, $emitter);
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        if ($event === BreachExposure::PERSON_EVENT) {
            $this->addTarget(self::TARGET_PERSON, __('Person concerned by the exposure', 'grcmanager'));

            return;
        }
        $this->addTarget(self::TARGET_CISO_GROUP, \GlpiPlugin\Grcmanager\CisoGroupWording::notificationTarget());
        $this->addIsmsRoleTargets(true);
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        if ($this->raiseevent === BreachExposure::PERSON_EVENT) {
            if ((int) ($data['items_id'] ?? 0) === self::TARGET_PERSON) {
                $this->addPerson($this->personId());
            }

            return;
        }
        $groupsId = AuditTeam::getCisoGroupId();
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_CISO_GROUP && $groupsId > 0) {
            $this->addForGroup(0, $groupsId);
        }
        $this->addIsmsRoleRecipients((array) $data);
    }

    private function addPerson(int $usersId): void
    {
        $user = new User();
        $email = $usersId > 0 ? (string) UserEmail::getDefaultForUser($usersId) : '';
        if ($email === '' || !$user->getFromDB($usersId)) {
            return;
        }
        $this->addToRecipientsList([
            'language' => $user->fields['language'] ?: ($GLOBALS['CFG_GLPI']['language'] ?? 'en_GB'),
            'name'     => $user->getFriendlyName(),
            'email'    => $email,
            'users_id' => $usersId,
        ]);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events = $this->getAllEvents();
        $this->data['##breachexposure.action##'] = $events[$event] ?? '';
        if ($event === BreachExposure::PERSON_EVENT) {
            $this->addPersonData((array) ($options['exposures'] ?? []));
        } else {
            $this->data['##breachexposure.count##'] = (string) (int) ($options['new_count'] ?? 0);
            $this->data['##breachexposure.unreached##'] = (string) ($options['unreached_count'] ?? '');
            $this->data['##breachexposure.url##'] = $this->formatURL(
                $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
                BreachExposure::class
            );
        }

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    /**
     * Expositions de la personne, dans la langue du destinataire (GLPI la charge avant cet appel). Une
     * ligne d'une autre personne est écartée.
     *
     * @param array<mixed> $exposures lignes du registre
     */
    private function addPersonData(array $exposures): void
    {
        $passwords = false;
        $lines = [];
        foreach ($exposures as $row) {
            if ($this->personId() <= 0 || (int) $row['users_id'] !== $this->personId()) {
                continue;
            }
            $classes = BreachExposure::dataClasses((string) $row['data_classes']);
            $exposed = BreachRules::exposesPasswords($classes);
            $passwords = $passwords || $exposed;
            $lines[] = [
                '##exposure.breach##'    => (string) ($row['breach_title'] ?: $row['breach_name']),
                '##exposure.site##'      => (string) $row['breach_domain'],
                '##exposure.date##'      => empty($row['breach_date']) ? '' : (string) Html::convDate(
                    substr((string) $row['breach_date'], 0, 10)
                ),
                '##exposure.data##'      => implode(', ', DataClassLabels::translate($classes)),
                '##exposure.passwords##' => (string) Dropdown::getYesNo($exposed ? 1 : 0),
            ];
        }
        // Une ligne par exposition pour la boucle ##FOREACHexposures## de GLPI, qui accepte une liste de
        // tableaux ici, contrairement au type déclaré de la propriété.
        // @phpstan-ignore assign.propertyType
        $this->data['exposures'] = $lines;
        $user = new User();
        $this->data['##breachexposure.user##'] = $user->getFromDB($this->personId())
            ? (string) $user->getFriendlyName() : '';
        $this->data['##breachexposure.count##'] = (string) count($lines);
        $this->data['##breachexposure.passwords##'] = (string) Dropdown::getYesNo($passwords ? 1 : 0);
        $this->data['##breachexposure.subject##'] = $passwords
            ? __('Passwords to change: your work address appears in a data breach', 'grcmanager')
            : __('Stay alert: your work address appears in a data breach', 'grcmanager');
        $this->data['##breachexposure.intro##'] = sprintf(
            __('Hello %s,', 'grcmanager'),
            $this->data['##breachexposure.user##']
        ) . "\n\n" . __(
            'Your work email address appears in data stolen from one or more external services. This does not '
                . 'mean that you made a mistake.',
            'grcmanager'
        );
        $this->data['##breachexposure.advice##'] = self::advice($passwords);
    }

    /** Consignes à la personne : changer ses mots de passe s'ils sont exposés, rester vigilante sinon. */
    private static function advice(bool $passwords): string
    {
        $specific = $passwords ? [
            __('Passwords are part of the exposed data. What to do now:', 'grcmanager'),
            '1. ' . __(
                'Change your password on each service listed above, typing the address of the site yourself.',
                'grcmanager'
            ),
            '2. ' . __(
                'Change it wherever you used the same password or a similar one, starting with your work account.',
                'grcmanager'
            ),
            '3. ' . __(
                'Choose a different password for each account, and turn on multi-factor authentication wherever it '
                    . 'is offered.',
                'grcmanager'
            ),
        ] : [
            __(
                'No password is reported in the exposed data. The other information can still be used to make '
                    . 'fraudulent messages and calls look genuine.',
                'grcmanager'
            ),
        ];

        return implode("\n", [
            ...$specific,
            '',
            __(
                'Be wary of unexpected messages and calls, even from someone who knows accurate details about you.',
                'grcmanager'
            ),
            __(
                'Never give a password or a validation code to anyone, including in reply to this message.',
                'grcmanager'
            ),
            __(
                'Report anything suspicious to your IT department, without opening links or attachments.',
                'grcmanager'
            ),
        ]);
    }

    #[Override]
    public function getTags()
    {
        $manager = [BreachExposure::NEW_EXPOSURES_EVENT];
        $person = [BreachExposure::PERSON_EVENT];
        $tags = [
            'breachexposure.action'    => [_n('Event', 'Events', 1), NotificationTarget::TAG_FOR_ALL_EVENTS],
            'breachexposure.count'     => [__('New exposures', 'grcmanager'), NotificationTarget::TAG_FOR_ALL_EVENTS],
            'breachexposure.url'       => [__('URL'), $manager],
            'breachexposure.unreached' => [
                __('Exposures whose user could not be notified (empty if this message is not enabled)', 'grcmanager'),
                $manager,
            ],
            'breachexposure.user'      => [User::getTypeName(1), $person],
            'breachexposure.passwords' => [__('Passwords exposed (Yes or No)', 'grcmanager'), $person],
            'breachexposure.subject'   => [__('Subject', 'grcmanager'), $person],
            'breachexposure.intro'     => [__('Introduction of the message', 'grcmanager'), $person],
            'breachexposure.advice'    => [
                __('What the person should do (depends on whether passwords are exposed)', 'grcmanager'),
                $person,
            ],
            'exposure.breach'          => [__('Breach', 'grcmanager'), $person],
            'exposure.site'            => [__('Breached site', 'grcmanager'), $person],
            'exposure.date'            => [__('Breach date', 'grcmanager'), $person],
            'exposure.data'            => [__('Exposed data', 'grcmanager'), $person],
            'exposure.passwords'       => [__('Passwords exposed (Yes or No)', 'grcmanager'), $person],
        ];
        foreach ($tags as $tag => [$label, $events]) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true, 'events' => $events]);
        }
        $this->addTagToList([
            'tag'     => 'exposures',
            'label'   => BreachExposure::getTypeName(2),
            'value'   => false,
            'foreach' => true,
            'events'  => $person,
        ]);
        asort($this->tag_descriptions);
    }
}
