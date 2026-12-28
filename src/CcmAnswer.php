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

use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\CcmAnswerBase;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\CcmTables;
use GlpiPlugin\Grcmanager\Services\Ccm\CcmRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Session;

/**
 * Issue #1875 : réponse d'une entité à une question du CAIQ : réponse, partage des responsabilités, mise
 * en œuvre ou justification, part du client, responsable, échéance, notes et documents.
 *
 * Même mécanique que les autres registres tenus par entité (NationalRegisterTrait) et même droit que les
 * réponses aux questionnaires des clients. La question vient du catalogue importé (CcmCatalog) ; une
 * question retirée d'une nouvelle version garde sa fiche, qui n'est plus comptée.
 */
class CcmAnswer extends CcmAnswerBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;

    public const RIGHTNAME = QuestionnaireAnswer::RIGHTNAME;

    public const ENTITIES_TABLE = CcmTables::ENTITIES;

    public static function getTable($classname = null)
    {
        return CcmTables::ANSWERS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('CAIQ answer', 'CAIQ answers', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-cloud-lock';
    }

    public static function getNameField()
    {
        return 'code';
    }

    /** Page du plugin : « ccmanswer.php », « ccmanswer.form.php »... */
    private static function pageUrl(string $suffix, bool $full): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/ccmanswer' . $suffix . '.php';
    }

    public static function getSearchURL($full = true)
    {
        return self::pageUrl('', (bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::pageUrl('.form', (bool) $full);
    }

    public static function getExportURL(): string
    {
        return self::pageUrl('.export', true);
    }

    public static function configUrl(): string
    {
        return ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
    }

    /** Sous-page de « Politiques et procédures » (CcmFeature), absente si le référentiel est désactivé. */
    public static function getMenuContent()
    {
        return self::isFrameworkEnabled() && self::canView()
            ? ['title' => self::getTypeName(2), 'page' => self::getSearchURL(false), 'icon' => self::getIcon()]
            : false;
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::CSA_CCM);
    }

    public static function canView(): bool
    {
        return self::isFrameworkEnabled() && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canUpdate(): bool
    {
        return self::isFrameworkEnabled() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /** Une fiche par question du catalogue : ni création, ni suppression depuis l'interface. */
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

    protected static function registerRules(): string
    {
        return Rules::class;
    }

    protected static function missingRegisterCodes(array $existing): array
    {
        return array_values(array_diff(CcmCatalog::codes(), $existing));
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('Explain why the question does not apply to your service.', 'grcmanager');
    }

    /**
     * Remplace la vérification des registres nationaux (applicabilité, état) : ici une réponse et un
     * partage des responsabilités.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input, array $current)
    {
        $input = Rules::clean($input, $current);
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        if (array_key_exists('due_date', $input) && in_array($input['due_date'], ['', null], true)) {
            $input['due_date'] = 'NULL';
        }
        if (Rules::needsReason($input + $current)) {
            $code = (string) ($current['code'] ?? '');
            Session::addMessageAfterRedirect(
                htmlescape(trim($code . ' ' . self::justificationRequiredMessage())),
                false,
                ERROR
            );

            return false;
        }

        return $input;
    }

    /**
     * Réponses choisies dans le tableau d'un domaine. Chaque fiche est contrôlée (droit et entité).
     *
     * @param array<mixed> $rows id de la fiche => [answer, ownership, before => [answer, ownership]]
     * @return int nombre de fiches modifiées
     */
    public static function saveTable(array $rows): int
    {
        $updated = 0;
        foreach ($rows as $id => $row) {
            $answer = new self();
            if (!is_array($row) || !is_array($row['before'] ?? null) || !$answer->can((int) $id, UPDATE)) {
                continue;
            }
            $changes = Rules::changes($row, $row['before'], $answer->fields);
            if ($changes !== [] && $answer->update(['id' => (int) $id] + $changes)) {
                $updated++;
            }
        }

        return $updated;
    }

    /** @return array<string, string> */
    public static function answerLabels(): array
    {
        return [
            Rules::ANSWER_NONE => __('To be answered', 'grcmanager'),
            Rules::ANSWER_YES  => __('Yes', 'grcmanager'),
            Rules::ANSWER_NO   => __('No', 'grcmanager'),
            Rules::ANSWER_NA   => __('Not applicable', 'grcmanager'),
        ];
    }

    /** @return array<string, string> qui met en œuvre la mesure, libellés écrits par ce projet */
    public static function ownershipLabels(): array
    {
        return [
            ''                     => __('Not specified', 'grcmanager'),
            'provider'             => __('Provider', 'grcmanager'),
            'customer'             => __('Customer', 'grcmanager'),
            'subcontractor'        => __('Subcontractor of the provider', 'grcmanager'),
            'shared_customer'      => __('Shared between provider and customer', 'grcmanager'),
            'shared_subcontractor' => __('Shared between provider and subcontractor', 'grcmanager'),
            'undetermined'         => __('Still to be determined', 'grcmanager'),
        ];
    }

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $options = [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            ['id' => 1, 'field' => 'code', 'name' => _n('Question', 'Questions', 1, 'grcmanager'),
                'datatype' => 'itemlink', 'massiveaction' => false],
            ['id' => 2, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false],
            ['id' => 5, 'field' => 'due_date', 'name' => __('Due date', 'grcmanager'), 'datatype' => 'date'],
            ['id' => 6, 'field' => 'comment', 'name' => __('Notes', 'grcmanager'), 'datatype' => 'text'],
            ['id' => 7, 'field' => 'implementation', 'datatype' => 'text', 'massiveaction' => false,
                'name' => __('Implementation or justification', 'grcmanager')],
            ['id' => 8, 'field' => 'customer_duties', 'datatype' => 'text', 'massiveaction' => false,
                'name' => __('What the customer must do', 'grcmanager')],
            ['id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all'],
            ['id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
                'datatype' => 'dropdown', 'massiveaction' => false],
        ];

        return array_map(
            static fn (array $option): array => $option['id'] === 'common' ? $option : $option + ['table' => $table],
            $options
        );
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        $code = (string) $this->fields['code'];
        $question = CcmCatalog::items()[$code] ?? null;

        TemplateRenderer::getInstance()->display('@grcmanager/ccm_answer_form.html.twig', [
            'item'         => $this,
            'params'       => $options + ['candel' => false],
            'code'         => $code,
            'question'     => $question,
            'answers'      => self::answerLabels(),
            'ownerships'   => self::ownershipLabels(),
            'register_url' => self::getSearchURL() . '?' . http_build_query([
                'entities_id' => (int) $this->fields['entities_id'], 'domain' => $question['domain'] ?? '',
            ]),
            'source'       => CcmRegister::source(),
        ]);

        return true;
    }
}
