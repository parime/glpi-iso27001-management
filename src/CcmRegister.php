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
use Entity;
use GlpiPlugin\Grcmanager\Config\Block\CustomFrameworkImportBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Ccm\CcmRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;
use Html;
use Session;

/**
 * Issue #1875 : lecture du registre CCM / CAIQ d'une entité (CcmAnswer) : synthèse par domaine, export,
 * carte du tableau de bord, évaluation par référentiel, et modèle de questionnaire fournisseur.
 */
final class CcmRegister
{
    /** Registre de l'entité active, ou premier accessible ; null sans droit ni registre. */
    private static function current(): ?int
    {
        return CcmAnswer::canView()
            ? CcmAnswer::selectedRegister(CcmAnswer::availableRegisters(), null)
            : null;
    }

    /**
     * Fiches du registre, dans l'ordre du catalogue importé ; une question qui n'y est plus est écartée.
     *
     * @return array<string, array<string, mixed>> code => fiche
     */
    private static function rows(int $entityId): array
    {
        $byCode = array_column(CcmAnswer::registerRows($entityId), null, 'code');
        $rows = [];
        foreach (CcmCatalog::codes() as $code) {
            if (isset($byCode[$code])) {
                $rows[$code] = $byCode[$code];
            }
        }

        return $rows;
    }

    /**
     * Synthèse du registre, avancement de chaque domaine et questions du domaine ouvert.
     *
     * @return array<string, mixed>
     */
    public static function overview(int $entityId, string $domain): array
    {
        $today = date('Y-m-d');
        $rows = self::rows($entityId);
        $items = CcmCatalog::items();
        $byDomain = [];
        foreach ($rows as $code => $row) {
            $byDomain[$items[$code]['domain']][$code] = $row;
        }
        $open = isset($byDomain[$domain]) ? $domain : (string) array_key_first($byDomain);
        $domains = [];
        foreach ($byDomain as $key => $domainRows) {
            $domains[] = [
                'key'     => (string) $key,
                'title'   => $items[array_key_first($domainRows)]['domain_title'],
                'summary' => Rules::summary(array_values($domainRows), $today),
            ];
        }
        $documents = $rows === [] ? [] : self::documentCounts();
        $lines = [];
        foreach ($byDomain[$open] ?? [] as $code => $row) {
            $lines[] = $items[$code] + [
                'id'        => (int) $row['id'],
                'url'       => CcmAnswer::getFormURLWithID((int) $row['id']),
                'answer'    => Rules::normalizeAnswer($row['answer']),
                'ownership' => Rules::normalizeOwnership($row['ownership']),
                'owner'     => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
                'due_date'  => (string) $row['due_date'],
                'overdue'   => Rules::isOverdue($row, $today),
                'documents' => $documents[(int) $row['id']] ?? 0,
            ];
        }

        return [
            'entity'   => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'model'    => Rules::MODELS[CcmAnswer::categoryOf($entityId)] ?? '',
            'summary'  => Rules::summary(array_values($rows), $today),
            // Questions du fichier importé qui n'ont pas encore de fiche (nouvelle version importée).
            'missing'  => count($items) - count($rows),
            'domains'  => $domains,
            'open'     => $open,
            'lines'    => $lines,
            'can_edit' => $lines !== [] && (new CcmAnswer())->can($lines[0]['id'], UPDATE),
        ];
    }

    /** @return array<int, int> fiche => nombre de documents joints */
    private static function documentCounts(): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT'  => ['items_id'],
                'COUNT'   => 'cpt',
                'FROM'    => \Document_Item::getTable(),
                'WHERE'   => ['itemtype' => CcmAnswer::class],
                'GROUPBY' => ['items_id'],
            ]) as $row
        ) {
            $counts[(int) $row['items_id']] = (int) $row['cpt'];
        }

        return $counts;
    }

    /**
     * Carte du tableau de bord : part des questions répondues dans le registre de l'entité active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $card = ['number' => 0, 'label' => $params['label'] ?? '', 'icon' => CcmAnswer::getIcon()];
        $entityId = self::current();
        if ($entityId === null) {
            return $card;
        }
        $rate = Rules::summary(array_values(self::rows($entityId)), date('Y-m-d'))['rate'] ?? 0;

        return ['number' => (int) round($rate), 'url' => CcmAnswer::getSearchURL()] + $card;
    }

    /**
     * Questions de l'évaluation par référentiel : « oui » compte comme mis en œuvre, le reste comme un
     * écart, sauf les questions sans objet. Null sans droit, sans registre ou sans catalogue.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $entityId = self::current();
        $rows = $entityId === null ? [] : self::rows($entityId);
        if ($rows === []) {
            return null;
        }
        $items = CcmCatalog::items();
        $labels = CcmAnswer::answerLabels();
        $measures = [];
        foreach ($rows as $code => $row) {
            $answer = Rules::normalizeAnswer($row['answer']);
            $measures[] = [
                'code'                  => (string) $code,
                'id'                    => (int) $row['id'],
                'title'                 => $items[$code]['title'],
                'url'                   => CcmAnswer::getFormURLWithID((int) $row['id']),
                'status_label'          => $labels[$answer],
                'applicable'            => $answer !== Rules::ANSWER_NA,
                'implementation_status' => $answer === Rules::ANSWER_YES ? 'implemented' : 'not_started',
                'evidence'              => $evidenceOf((int) $row['id']),
            ];
        }

        return $measures;
    }

    /**
     * Export neutre, en-tête compris, à recopier dans le questionnaire officiel : numéros des questions
     * et réponses de l'organisation, jamais le texte des questions (la CSA en interdit la rediffusion).
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $csv = [[
            _n('Question', 'Questions', 1, 'grcmanager'), __('Control', 'grcmanager'), __('Answer', 'grcmanager'),
            __('Who implements the measure', 'grcmanager'), __('Implementation or justification', 'grcmanager'),
            __('What the customer must do', 'grcmanager'), __('Documents', 'grcmanager'),
            __('Service model', 'grcmanager'), __('Version of the imported file', 'grcmanager'),
        ]];
        $items = CcmCatalog::items();
        $answers = CcmAnswer::answerLabels();
        $ownerships = CcmAnswer::ownershipLabels();
        $documents = self::documentCounts();
        $model = Rules::MODELS[CcmAnswer::categoryOf($entityId)] ?? '';
        foreach (self::rows($entityId) as $code => $row) {
            $answer = Rules::normalizeAnswer($row['answer']);
            $ownership = Rules::normalizeOwnership($row['ownership']);
            $csv[] = [
                (string) $code,
                $items[$code]['control'],
                $answer === '' ? '' : $answers[$answer],
                $ownership === '' ? '' : $ownerships[$ownership],
                (string) $row['implementation'],
                (string) $row['customer_duties'],
                (string) ($documents[(int) $row['id']] ?? 0),
                $model,
                CcmCatalog::framework()['version'],
            ];
        }

        return $csv;
    }

    /**
     * Modèle de questionnaire fournisseur pour les domaines choisis : une question par numéro du CAIQ,
     * sans le texte de la CSA, que le fournisseur lit dans son propre exemplaire. Le modèle se retrouve
     * avec les autres (SupplierQuestionnaireTemplate) : envoi, réponses et score sont ceux du plugin.
     *
     * @param array<mixed> $domains
     * @return int modèle créé, 0 si aucun domaine connu n'est choisi ou si la création est refusée
     */
    public static function createSupplierTemplate(array $domains): int
    {
        $questions = Rules::questionsOf(CcmCatalog::items(), $domains);
        $template = new SupplierQuestionnaireTemplate();
        if ($questions === []) {
            return 0;
        }
        $id = (int) $template->add([
            'name'      => sprintf(
                __('Cloud provider: CAIQ (%s)', 'grcmanager'),
                implode(', ', array_unique(array_values($questions)))
            ),
            'domain'    => WeightedQuestionnaire::DOMAIN_SECURITY,
            'is_active' => 1,
            'comment'   => __(
                'Question numbers of the CAIQ of the Cloud Security Alliance, without their text: the supplier reads '
                    . 'it in its own copy of the official questionnaire.',
                'grcmanager'
            ),
        ]);
        if ($id <= 0 || !$template->getFromDB($id)) {
            return 0;
        }
        $rows = [];
        foreach ($questions as $code => $domain) {
            $rows[] = [
                'section'  => $domain,
                'question' => sprintf(__('What is your answer to question %s of the CAIQ?', 'grcmanager'), $code),
                'guidance' => __(
                    'Read the question in the official questionnaire, then explain how you meet it and what is left to '
                        . 'the customer.',
                    'grcmanager'
                ),
            ];
        }
        SupplierQuestionnaireQuestion::saveQuestions($template, [], $rows);

        return $id;
    }

    /**
     * Fichier importé et pages officielles, affichés avec tout texte de la CSA.
     *
     * @return array{name: string, version: string, licence_url: string, matrix_url: string}
     */
    public static function source(): array
    {
        $framework = CcmCatalog::framework();

        return [
            'name'        => $framework['name'],
            'version'     => $framework['version'],
            'licence_url' => Rules::LICENCE_URL,
            'matrix_url'  => Rules::MATRIX_URL,
        ];
    }

    /**
     * Carte de la page Référentiels : où en est la mise en place, et l'accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $framework = CcmCatalog::framework();

        return [
            'questions'    => count(CcmCatalog::items()),
            'domains'      => count(array_unique(array_column(CcmCatalog::items(), 'domain'))),
            'imported'     => $framework['date'] === '' ? '' : (string) Html::convDateTime($framework['date']),
            'register_url' => CcmAnswer::canView() ? CcmAnswer::getSearchURL() : '',
            'config_url'   => self::configUrl(),
            'source'       => self::source(),
        ];
    }

    /** Réglage du registre ; '' pour qui ne peut pas le modifier. */
    public static function configUrl(): string
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE) ? CcmAnswer::configUrl() : '';
    }

    /** Import du fichier OSCAL ; '' pour qui ne peut pas créer de référentiel personnalisé. */
    public static function importUrl(): string
    {
        return (bool) Session::haveRight(CustomFramework::RIGHTNAME, CREATE) ? CustomFrameworkImportBlock::url() : '';
    }
}
