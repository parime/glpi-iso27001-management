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

namespace GlpiPlugin\Grcmanager\Services\PrivacyRegister;

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Export\OdsWriter;
use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterLayout;
use GlpiPlugin\Grcmanager\Services\Privacy\ProcessingActivityRules as Rules;
use GlpiPlugin\Grcmanager\TransferAssessment;
use Html;
use Session;
use Supplier;

/**
 * Issue #1494 : export du registre des traitements au format du modèle de la CNIL (classeur ODS,
 * le format du fichier de la CNIL) : feuille « Liste des traitements », une fiche par traitement,
 * puis une feuille qui cite le modèle suivi.
 *
 * Mêmes règles que les autres exports du registre : fiches des entités de la session, hors
 * corbeille ; un élément lié que la personne ne peut pas lire n'est pas nommé. Les droits sont
 * contrôlés par la page d'export.
 */
final class CnilRegisterExport
{
    /**
     * Libellés des lignes et colonnes du modèle, traduits (en français, ceux de la CNIL).
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [
            'list.controller'      => __(
                'Contact details of the head of the organisation (controller, or its representative outside the EU)',
                'grcmanager'
            ),
            'list.representative'  => __('Contact details of the representative', 'grcmanager'),
            'list.dpo'             => __('Contact details of the data protection officer (DPO)', 'grcmanager'),
            'list.identification'  => __('Identification of the processing', 'grcmanager'),
            'list.purpose'         => __('Purpose of the processing', 'grcmanager'),
            'list.sensitive'       => __('Sensitive data?', 'grcmanager'),
            'list.name'            => __('Name of the processing', 'grcmanager'),
            'list.created'         => __('Date the record was created', 'grcmanager'),
            'list.updated'         => __('Last update of the record', 'grcmanager'),
            'list.yes_no'          => __('Yes/no', 'grcmanager'),
            'f.lastname'           => __('Last name:', 'grcmanager'),
            'f.firstname'          => __('First name:', 'grcmanager'),
            'f.dpo_company'        => __('Company (if external DPO):', 'grcmanager'),
            'f.address'            => __('Address:', 'grcmanager'),
            'f.postcode'           => __('Postcode:', 'grcmanager'),
            'f.town'               => __('Town:', 'grcmanager'),
            'f.phone'              => __('Phone:', 'grcmanager'),
            'f.email'              => __('E-mail address:', 'grcmanager'),
            'col.name'             => __('Name', 'grcmanager'),
            'col.address'          => __('Address', 'grcmanager'),
            'col.postcode'         => __('Postcode', 'grcmanager'),
            'col.town'             => __('Town', 'grcmanager'),
            'col.country'          => __('Country', 'grcmanager'),
            'col.phone'            => __('Phone', 'grcmanager'),
            'col.email'            => __('E-mail address', 'grcmanager'),
            'ref'                  => __('No. / REF', 'grcmanager'),
            'yes'                  => __('Yes'),
            'no'                   => __('No'),
            'description'          => __('Description', 'grcmanager'),
            'details'              => __('Further details', 'grcmanager'),
            'sheet.title'          => __('Record of the processing activity', 'grcmanager'),
            'sheet.description'    => __('Description of the processing', 'grcmanager'),
            'sheet.created'        => __('Date the processing was created', 'grcmanager'),
            'sheet.updated'        => __('Update of the processing', 'grcmanager'),
            'sheet.actors'         => __('Actors', 'grcmanager'),
            'sheet.controller'     => __('Controller', 'grcmanager'),
            'sheet.dpo'            => __('Data protection officer', 'grcmanager'),
            'sheet.dpo_company'    => __('Company of the DPO (if external)', 'grcmanager'),
            'sheet.representative' => __('Representative', 'grcmanager'),
            'sheet.joint_controllers' => __('Joint controller(s)', 'grcmanager'),
            'sheet.purposes'       => __('Purpose(s)', 'grcmanager'),
            'sheet.main_purpose'   => __('Main purpose', 'grcmanager'),
            'sheet.sub_purpose'    => __('Sub-purpose %d', 'grcmanager'),
            'sheet.categories'     => __('Categories of personal data concerned', 'grcmanager'),
            'sheet.sensitive'      => __('Sensitive data', 'grcmanager'),
            'sheet.retention'      => __('Retention period', 'grcmanager'),
            'sheet.subjects'       => __('Categories of data subjects', 'grcmanager'),
            'sheet.subject_n'      => __('Category of data subjects %d', 'grcmanager'),
            'sheet.recipients'     => __('Recipients', 'grcmanager'),
            'sheet.recipient_type' => __('Type of recipient', 'grcmanager'),
            'sheet.recipient_n'    => __('Recipient %d', 'grcmanager'),
            'sheet.security'       => __('Security measures', 'grcmanager'),
            'sheet.security_n'     => __('Security measure %d', 'grcmanager'),
            'sheet.transfers'      => __('Transfers outside the EU', 'grcmanager'),
            'sheet.transfer_recipient' => __('Recipient', 'grcmanager'),
            'sheet.safeguards'     => __('Type of safeguards', 'grcmanager'),
            'sheet.documentation'  => __('Links to the documentation', 'grcmanager'),
            'sheet.transfer_n'     => __('Recipient organisation %d', 'grcmanager'),
            'safeguard.adequacy'   => __('Adequate country', 'grcmanager'),
            'safeguard.scc'        => __('Standard contractual clauses (SCC)', 'grcmanager'),
            'safeguard.bcr'        => __('Binding corporate rules (BCR)', 'grcmanager'),
            'safeguard.derogation' => __('Derogations (art. 49)', 'grcmanager'),
            'safeguard.other'      => __('Other', 'grcmanager'),
            'data.identity'        => __('Civil status, identity, identification data, images', 'grcmanager'),
            'data.personal_life'   => __('Personal life (lifestyle, family situation, etc.)', 'grcmanager'),
            'data.financial'       => __(
                'Economic and financial information (income, financial situation, tax situation, etc.)',
                'grcmanager'
            ),
            'data.connection'      => __('Connection data (IP address, logs, etc.)', 'grcmanager'),
            'data.location'        => __('Location data (travel, GPS data, GSM, etc.)', 'grcmanager'),
            'data.national_id'     => __('Social security number (NIR)', 'grcmanager'),
            'data.racial_ethnic'   => __('Data revealing racial or ethnic origin', 'grcmanager'),
            'data.political'       => __('Data revealing political opinions', 'grcmanager'),
            'data.religious'       => __('Data revealing religious or philosophical beliefs', 'grcmanager'),
            'data.trade_union'     => __('Data revealing trade union membership', 'grcmanager'),
            'data.genetic'         => __('Genetic data', 'grcmanager'),
            'data.biometric'       => __(
                'Biometric data for the purpose of uniquely identifying a natural person',
                'grcmanager'
            ),
            'data.health'          => __('Data concerning health', 'grcmanager'),
            'data.sex_life'        => __("Data concerning a person's sex life or sexual orientation", 'grcmanager'),
            'data.criminal'        => __('Data relating to criminal convictions or offences', 'grcmanager'),
        ];
        // Catégories sans équivalent dans le modèle : libellé de la fiche GRC.
        foreach (ProcessingActivity::getDataCategories() as $key => $label) {
            $labels['data.' . $key] ??= $label;
        }

        return $labels;
    }

    /**
     * Fiches du registre visibles par la personne, au format attendu par CnilRegisterLayout.
     *
     * @return list<array<string, mixed>>
     */
    public static function records(): array
    {
        global $DB;

        $table = ProcessingActivity::getTable();
        $subjects = ProcessingActivity::getDataSubjects();
        $records = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => ["$table.is_deleted" => 0] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER' => ['reference', 'name'],
            ]) as $row
        ) {
            $id = (int) $row['id'];
            $sensitive = Rules::decodeList($row['sensitive_data'], Rules::SENSITIVE_DATA);
            $categories = Rules::decodeList($row['data_categories'], Rules::DATA_CATEGORIES);
            // Modèle de la CNIL : le numéro de sécurité sociale est une catégorie de données.
            if (in_array('national_id', $sensitive, true)) {
                $categories[] = 'national_id';
            }
            $security = CnilRegisterLayout::lines((string) $row['security_measures']);
            foreach (ProcessingActivity::getVisibleLinks($id)['visible'] as $link) {
                if ($link['itemtype'] === Control::class) {
                    $security[] = $link['name'];
                }
            }
            $records[] = [
                'id'                     => $id,
                'entities_id'            => (int) $row['entities_id'],
                'name'                   => (string) $row['name'],
                'reference'              => trim((string) $row['reference']) ?: (string) $id,
                'created'                => self::date($row['date_creation']),
                'updated'                => self::date($row['date_mod']),
                'role'                   => (string) $row['role'],
                'controller_name'        => (string) $row['controller_name'],
                'purpose'                => (string) $row['purpose'],
                'sub_purposes'           => CnilRegisterLayout::lines((string) ($row['sub_purposes'] ?? '')),
                'categories'             => $categories,
                'sensitive'              => array_values(array_diff($sensitive, ['national_id'])),
                'subjects'               => array_map(
                    static fn (string $key): string => $subjects[$key] ?? $key,
                    Rules::decodeList($row['data_subjects'], Rules::DATA_SUBJECTS)
                ),
                'data_details'           => (string) $row['data_details'],
                'retention'              => RetentionRule::retentionText((string) $row['retention_period'], $id),
                'recipients'             => CnilRegisterLayout::lines((string) $row['recipients']),
                'security'               => $security,
                'transfers'              => (int) $row['transfers_outside_eu'] === 1,
                'transfer_recipient'     => implode(', ', self::transferRecipients($id)),
                'transfer_countries'     => (string) $row['transfer_countries'],
                'safeguard'              => (string) $row['transfer_safeguards'],
                'transfer_documentation' => (string) ($row['transfer_documentation'] ?? ''),
            ];
        }

        return $records;
    }

    /**
     * Fournisseurs destinataires des évaluations de transfert du traitement, si la personne peut
     * lire les fournisseurs.
     *
     * @return list<string>
     */
    private static function transferRecipients(int $activityId): array
    {
        global $DB;

        if (!Supplier::canView()) {
            return [];
        }
        $names = [];
        foreach (
            $DB->request([
                'SELECT' => ['suppliers_id'],
                'FROM'   => TransferAssessment::getTable(),
                'WHERE'  => ['plugin_grcmanager_processingactivities_id' => $activityId, 'suppliers_id' => ['>', 0]],
            ]) as $row
        ) {
            $supplier = new Supplier();
            if ($supplier->can((int) $row['suppliers_id'], READ)) {
                $names[] = (string) $supplier->fields['name'];
            }
        }

        return array_values(array_unique($names));
    }

    private static function date(mixed $value): string
    {
        return is_string($value) && $value !== '' ? (string) Html::convDate($value) : '';
    }

    /**
     * Classeur complet : liste (acteurs de l'entité active), une fiche par traitement (acteurs de
     * son entité), feuille de référence du modèle.
     */
    public static function workbook(): OdsWriter
    {
        $labels = self::labels();
        $records = self::records();
        $writer = new OdsWriter(__('Record of processing activities', 'grcmanager'));
        $activeActors = RegisterActorsStore::effective(Session::getActiveEntity());
        $writer->addSheet(
            __('List of processing activities', 'grcmanager'),
            CnilRegisterLayout::listSheet($activeActors, $records, $labels),
            CnilRegisterLayout::LIST_TITLE_ROWS
        );
        $actorsByEntity = [];
        foreach ($records as $record) {
            $entityId = (int) $record['entities_id'];
            $actorsByEntity[$entityId] ??= RegisterActorsStore::effective($entityId);
            $sheet = CnilRegisterLayout::recordSheet($record, $actorsByEntity[$entityId], $labels);
            $writer->addSheet($record['reference'] . ' ' . $record['name'], $sheet['rows'], $sheet['titles']);
        }
        $writer->addSheet(__('About this file', 'grcmanager'), self::aboutRows());

        return $writer;
    }

    /**
     * Feuille de référence : modèle suivi (version, date, lien officiel) et date de l'export.
     *
     * @return list<list<string|null>>
     */
    public static function aboutRows(): array
    {
        return [
            [sprintf(
                __('Layout of the simplified record template of the CNIL (file %1$s of %2$s)', 'grcmanager'),
                basename(CnilRegisterLayout::MODEL_FILE_URL),
                Html::convDate(CnilRegisterLayout::MODEL_DATE)
            )],
            [CnilRegisterLayout::MODEL_PAGE_URL],
            [sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime(date('Y-m-d H:i:s')))],
        ];
    }
}
