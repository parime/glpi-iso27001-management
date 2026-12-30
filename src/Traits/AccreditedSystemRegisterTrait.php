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

namespace GlpiPlugin\Grcmanager\Traits;

use Document_Item;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\AccreditedRegisterSchema;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Accreditation\SystemCatalog;
use GlpiPlugin\Grcmanager\Services\Accreditation\SystemRules;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudConfig;
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use Html;
use Session;
use Throwable;

/**
 * Issue #1882 : registre d'un texte suivi système par système (II 901, RGS), une fiche par règle du
 * texte pour chaque système suivi. La classe dit seulement quel texte (framework(), rules()), quelle
 * table et quels profils.
 *
 * - Un système est un dossier d'homologation existant (Accreditation) : rien n'est ressaisi, et la
 *   fiche porte l'entité du dossier, qu'elle suit. Lire un registre demande de pouvoir lire son dossier.
 * - Le profil du système (SystemRules) dit quelles parties du texte s'appliquent ; le changer ou arrêter
 *   le suivi ne supprime aucune saisie.
 * - Aucune conformité ni homologation n'est déduite : l'état de l'homologation est seulement affiché, et
 *   aucune fiche n'est remplie à partir de l'Annexe A ou d'un référentiel voisin.
 */
trait AccreditedSystemRegisterTrait
{
    use DocumentLogTabsTrait;
    use FrameworkGatedRegisterTrait;
    use NationalCodeRegisterTrait {
        prepareInputForUpdate as private prepareRegisterUpdate;
    }

    /** Dossier d'homologation du système. */
    public const SYSTEM_FIELD = AccreditedRegisterSchema::SYSTEM_FIELD;

    /** Clé du référentiel (FrameworkSelection), qui sert aussi au nom des gabarits et des pages. */
    abstract public static function framework(): string;

    /** @return class-string<SystemRules> profils et catalogue du texte */
    abstract public static function rules(): string;

    /** Table des systèmes suivis (Install). */
    abstract protected static function systemsTable(): string;

    /** @return array<string, string> profils proposés => libellé */
    abstract public static function profileLabels(): array;

    /** @return class-string<SystemCatalog> */
    public static function catalog(): string
    {
        return self::rules()::CATALOG;
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/'
            . self::framework() . 'requirement.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/'
            . self::framework() . 'requirement.form.php';
    }

    private static function template(string $pattern): string
    {
        return '@grcmanager/' . sprintf($pattern, self::framework());
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isModuleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(self::framework());
    }

    /** Catalogue fixe : ni création ni suppression depuis l'interface. */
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

    // ------------------------------------------------------------------ Systèmes suivis.

    /**
     * Systèmes suivis dont la personne peut lire le dossier d'homologation, par nom.
     *
     * @return array<int, array{id: int, name: string, url: string, profile: string, profile_label: string,
     *     state: array<string, string>}>
     */
    public static function systems(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $profiles = [];
        foreach ($DB->request(['FROM' => self::systemsTable()]) as $row) {
            $profile = self::rules()::normalizeProfile($row['profile']);
            if ($profile !== '') {
                $profiles[(int) $row[self::SYSTEM_FIELD]] = $profile;
            }
        }
        $systems = [];
        foreach ($profiles === [] ? [] : Accreditation::dossiers(['id' => array_keys($profiles)]) as $dossier) {
            $id = (int) $dossier['id'];
            $systems[$id] = [
                'id'            => $id,
                'name'          => (string) $dossier['name'],
                'url'           => Accreditation::getFormURLWithID($id),
                'profile'       => $profiles[$id],
                'profile_label' => self::profileLabels()[$profiles[$id]],
                'state'         => Accreditation::stateBadge(Accreditation::stateOf($dossier)),
            ];
        }
        uasort($systems, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $systems;
    }

    /**
     * Dossiers d'homologation que la personne peut lire et qui ne sont pas encore suivis.
     *
     * @return array<int, string>
     */
    public static function candidates(): array
    {
        return array_diff_key(array_column(Accreditation::dossiers(), 'name', 'id'), self::systems());
    }

    /**
     * Système ouvert : celui demandé s'il est accessible, sinon le premier ; null sans aucun système.
     *
     * @param array<int, array<string, mixed>> $systems voir systems()
     */
    public static function selectedSystem(array $systems, mixed $requested): ?int
    {
        return is_numeric($requested) && isset($systems[(int) $requested])
            ? (int) $requested : array_key_first($systems);
    }

    /**
     * Règle le profil d'un système ('' arrête le suivi) et crée les fiches qui lui manquent. L'appelant
     * a vérifié le droit de modifier le dossier d'homologation.
     *
     * @return int nombre de fiches créées
     */
    public static function setProfile(Accreditation $dossier, string $profile): int
    {
        global $DB;

        $profile = self::rules()::normalizeProfile($profile);
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $DB->updateOrInsert(
            self::systemsTable(),
            ['profile' => $profile, 'date_mod' => $now],
            [self::SYSTEM_FIELD => (int) $dossier->getID()]
        );

        return $profile === '' ? 0 : self::seed((int) $dossier->getID());
    }

    /**
     * Profil choisi à l'écran : droit de modifier le dossier d'homologation contrôlé (GLPI refuse la
     * page sinon), changement journalisé et message affiché.
     *
     * @param array<string, mixed> $input champs `system` et `profile`
     * @return int identifiant du dossier
     */
    public static function chooseProfile(array $input): int
    {
        $dossier = new Accreditation();
        $dossier->check((int) ($input['system'] ?? 0), UPDATE);
        $id = (int) $dossier->getID();
        $profile = self::rules()::normalizeProfile($input['profile'] ?? '');
        $created = self::setProfile($dossier, $profile);
        AuditLog::record('config_change', Accreditation::class, $id, 0, 'success', [
            'changes' => [self::framework() . '_profile' => $profile],
        ]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Profile saved; %d rule record(s) created.', 'grcmanager'),
            $created
        )));

        return $id;
    }

    /**
     * Crée les fiches absentes du système, pour tout le texte : changer de profil ne perd rien.
     *
     * @return int nombre de fiches créées
     */
    public static function seed(int $accreditationId): int
    {
        global $DB;

        $dossier = new Accreditation();
        if (!$dossier->getFromDB($accreditationId)) {
            return 0;
        }
        $existing = [];
        $criteria = ['FROM' => self::getTable(), 'WHERE' => [self::SYSTEM_FIELD => $accreditationId]];
        foreach ($DB->request($criteria) as $row) {
            $existing[] = (string) $row['code'];
        }
        // Une seule écriture sur le disque pour tout le registre : jusqu'à 196 fiches d'un coup.
        $created = 0;
        $DB->beginTransaction();
        try {
            foreach (self::missingRegisterCodes($existing) as $code) {
                $input = [self::SYSTEM_FIELD => $accreditationId, 'code' => $code, '_no_history' => true];
                $created += (new self())->add($input) ? 1 : 0;
            }
            $DB->commit();
        } catch (Throwable $error) {
            $DB->rollBack();
            throw $error;
        }

        return $created;
    }

    /** Dossier déplacé d'entité : ses fiches le suivent (appelé par Accreditation). */
    public static function followDossier(Accreditation $dossier): void
    {
        global $DB;

        $DB->update(
            self::getTable(),
            [
                'entities_id'  => (int) $dossier->fields['entities_id'],
                'is_recursive' => (int) $dossier->fields['is_recursive'],
            ],
            [self::SYSTEM_FIELD => (int) $dossier->getID()]
        );
    }

    /** Dossier supprimé : ses fiches et leur suivi partent avec lui (appelé par Accreditation). */
    public static function forgetDossier(int $accreditationId): void
    {
        global $DB;

        (new self())->deleteByCriteria([self::SYSTEM_FIELD => $accreditationId], true, false);
        $DB->delete(self::systemsTable(), [self::SYSTEM_FIELD => $accreditationId]);
    }

    // ------------------------------------------------------------------ Saisie.

    protected static function missingRegisterCodes(array $existing): array
    {
        return array_values(array_diff(array_keys(self::catalog()::rules()), $existing));
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('A justification is required whenever a rule is not fully applicable.', 'grcmanager');
    }

    public function prepareInputForAdd($input)
    {
        $dossier = new Accreditation();
        $code = (string) ($input['code'] ?? '');
        $known = isset(self::catalog()::rules()[$code]);
        if (!$known || !$dossier->getFromDB((int) ($input[self::SYSTEM_FIELD] ?? 0))) {
            return false;
        }
        $input['entities_id'] = (int) $dossier->fields['entities_id'];
        $input['is_recursive'] = (int) $dossier->fields['is_recursive'];

        return $this->normalizeInput($input, []);
    }

    public function prepareInputForUpdate($input)
    {
        unset($input[self::SYSTEM_FIELD]);

        return $this->prepareRegisterUpdate($input);
    }

    /**
     * États choisis dans le tableau. Chaque fiche est contrôlée (droit de modifier et entité). `$before`
     * porte ce que la page affichait : une ligne non touchée n'écrase pas la saisie d'une autre personne.
     *
     * @param array<mixed> $statuses id de la fiche => état
     * @param array<mixed> $before id de la fiche => état affiché
     * @return int nombre de fiches modifiées
     */
    public static function saveStatuses(array $statuses, array $before): int
    {
        $updated = 0;
        foreach ($statuses as $id => $status) {
            $shown = $before[$id] ?? null;
            if ($shown === null || $status === $shown || !in_array($status, AcnRules::STATUSES, true)) {
                continue;
            }
            $item = new self();
            if ($item->can((int) $id, UPDATE) && $status !== $item->fields['implementation_status']) {
                $updated += $item->update(['id' => (int) $id, 'implementation_status' => $status]) ? 1 : 0;
            }
        }

        return $updated;
    }

    // ------------------------------------------------------------------ Registre, synthèse et exports.

    /**
     * Fiches applicables d'un système de systems().
     *
     * @param array{id: int, profile: string} $system
     * @return list<array<string, mixed>>
     */
    public static function rows(array $system): array
    {
        global $DB;

        return self::rules()::inProfile(
            $DB->request(['FROM' => self::getTable(), 'WHERE' => [self::SYSTEM_FIELD => $system['id']]]),
            $system['profile']
        );
    }

    /**
     * Registre d'un système : synthèse générale, par thème, et lignes.
     *
     * @param array{id: int, name: string, url: string, profile: string, profile_label: string,
     *     state: array<string, string>} $system
     * @return array<string, mixed>
     */
    public static function dashboard(array $system): array
    {
        $today = date('Y-m-d');
        $rows = self::rows($system);
        $documents = array_count_values(array_column(self::documentLinks(), 'items_id'));
        $byTheme = [];
        foreach ($rows as $row) {
            $byTheme[self::catalog()::themeOf((string) $row['code'])][] = $row;
        }
        $themes = [];
        foreach ($byTheme as $theme => $themeRows) {
            $lines = [];
            foreach ($themeRows as $row) {
                $lines[] = ['documents' => $documents[(int) $row['id']] ?? 0] + self::line($row);
            }
            $themes[] = [
                'key'     => $theme,
                'name'    => self::catalog()::themeTitle($theme),
                'summary' => self::rules()::summary($themeRows, $today),
                'lines'   => $lines,
            ];
        }

        return [
            'system'   => $system,
            'summary'  => self::rules()::summary($rows, $today),
            'themes'   => $themes,
            'can_edit' => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
        ];
    }

    /**
     * Variables de la page du registre (gabarit <référentiel>_register.html.twig).
     *
     * @param mixed $requested système demandé dans l'adresse
     * @return array<string, mixed>
     */
    public static function pageVariables(mixed $requested): array
    {
        global $CFG_GLPI;

        $systems = self::systems();
        $systemId = self::selectedSystem($systems, $requested);

        return [
            'register_key'      => self::framework(),
            'register_icon'     => self::getIcon(),
            'systems'           => $systems,
            'candidates'        => self::candidates(),
            // Dossier choisi dans le formulaire : celui demandé (lien du dossier d'homologation), sinon aucun.
            'chosen'            => is_numeric($requested) ? (int) $requested : 0,
            'system_id'         => $systemId,
            'dashboard'         => $systemId !== null ? self::dashboard($systems[$systemId]) : null,
            'profiles'          => self::profileLabels(),
            'statuses'          => Control::getImplementationStatuses(),
            'can_update'        => self::canUpdate(),
            'register_url'      => self::getSearchURL(),
            'form_url'          => self::getFormURL(),
            'export_url'        => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/' . self::framework()
                . 'requirement.export.php',
            'accreditation_url' => Accreditation::getSearchURL(),
            'assessment_url'    => FrameworkAssessment::getSearchURL() . '?framework=' . self::framework(),
            'csrf_token'        => Csrf::token(),
        ] + self::catalog()::sources();
    }

    /** Affiche la page du registre. L'appelant a contrôlé le droit de lire et l'en-tête. */
    public static function showRegister(mixed $requested): void
    {
        TemplateRenderer::getInstance()->display(
            self::template('%s_register.html.twig'),
            self::pageVariables($requested)
        );
    }

    /**
     * Export d'un système accessible ; null s'il ne l'est pas (jamais remplacé par un autre) ou si le
     * référentiel est désactivé.
     *
     * @return array{type: string, filename: string, content: string}|null
     */
    public static function export(mixed $requested, mixed $format): ?array
    {
        $system = is_numeric($requested) ? self::systems()[(int) $requested] ?? null : null;
        if ($system === null) {
            return null;
        }
        $dashboard = self::dashboard($system);
        $pdf = $format === 'pdf';

        return [
            'type'     => $pdf ? 'application/pdf' : 'text/csv; charset=UTF-8',
            'filename' => sprintf(
                '%s-%d-%s.%s',
                self::framework(),
                $system['id'],
                date('Y-m-d'),
                $pdf ? 'pdf' : 'csv'
            ),
            'content'  => $pdf ? PdfRenderer::renderHtmlToPdf(self::reportHtml($dashboard)) : self::csv($dashboard),
        ];
    }

    /** @param array<string, mixed> $dashboard voir dashboard() */
    private static function csv(array $dashboard): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
        foreach (self::csvRows($dashboard) as $line) {
            fputcsv($out, Csv::neutralizeRow($line), ';', '"', '\\');
        }
        rewind($out);
        $content = (string) stream_get_contents($out);
        fclose($out);

        return $content;
    }

    /** @return list<array<string, mixed>> */
    private static function documentLinks(): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'SELECT' => ['items_id'],
            'FROM'   => Document_Item::getTable(),
            'WHERE'  => ['itemtype' => self::class],
        ]), false);
    }

    /**
     * @param array<string, mixed> $row fiche normalisée (SystemRules::inProfile())
     * @return array<string, mixed>
     */
    private static function line(array $row): array
    {
        $code = (string) $row['code'];
        $usersId = (int) $row['users_id'];

        return [
            'id'                  => (int) $row['id'],
            'url'                 => self::getFormURLWithID((int) $row['id']),
            'code'                => $code,
            'title'               => self::catalog()::title($code),
            'applicable'          => AcnRules::isApplicable($row),
            'applicability'       => (string) $row['applicability'],
            'applicability_label' => Control::getApplicabilities()[$row['applicability']],
            'justification'       => (string) ($row['justification'] ?? ''),
            'status'              => (string) $row['implementation_status'],
            'status_label'        => Control::getImplementationStatuses()[$row['implementation_status']],
            'owner'               => $usersId > 0 ? (string) getUserName($usersId) : '',
            'due_date'            => (string) ($row['due_date'] ?? ''),
            'overdue'             => AcnRules::isOverdue($row, date('Y-m-d')),
            'comment'             => (string) ($row['comment'] ?? ''),
        ];
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre des règles applicables, tous systèmes accessibles
     * confondus. Vide sans droit ou référentiel désactivé (systems()).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $rows = array_merge([], ...array_map(self::rows(...), array_values(self::systems())));

        return [
            'number' => (int) round(self::rules()::summary($rows, date('Y-m-d'))['rate'] ?? 0),
            'label'  => $params['label'] ?? '',
            'icon'   => self::getIcon(),
        ] + ($rows === [] ? [] : ['url' => self::getSearchURL()]);
    }

    /**
     * Cadre d'une mesure de l'Annexe A : règles reliées de chaque système accessible, et leur état.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $codes = self::catalog()::rulesForControl($annexACode);
        $systems = [];
        foreach ($codes === [] ? [] : self::systems() as $system) {
            $rows = array_filter(
                self::rows($system),
                static fn (array $row): bool => in_array($row['code'], $codes, true)
            );
            if ($rows !== []) {
                $systems[] = ['name' => $system['name'], 'lines' => array_map(self::line(...), array_values($rows))];
            }
        }

        return $systems === [] ? null : ['systems' => $systems, 'url' => self::getSearchURL()];
    }

    /**
     * Mesures de l'évaluation par référentiel : une par couple (système, règle). Null sans système.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $measures = [];
        foreach (self::systems() as $system) {
            foreach (self::rows($system) as $row) {
                $line = self::line($row);
                $measures[] = [
                    'title'                 => $system['name'] . ' - ' . $line['title'],
                    'implementation_status' => $line['status'],
                    'evidence'              => $evidenceOf($line['id']),
                ] + array_intersect_key($line, array_flip(['id', 'code', 'url', 'status_label', 'applicable']));
            }
        }

        return $measures === [] ? null : $measures;
    }

    /**
     * Carte de la page Référentiels : règles par thème et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $themes = [];
        foreach (array_keys(self::catalog()::rules()) as $code) {
            $theme = self::catalog()::themeOf($code);
            $themes[$theme]['name'] = self::catalog()::themeTitle($theme);
            $themes[$theme]['rules'][] = [
                'code'    => $code,
                'title'   => self::catalog()::title($code),
                'annex_a' => self::catalog()::annexAFor($code),
            ];
        }

        return ['themes' => $themes, 'register_url' => self::getSearchURL()] + self::catalog()::sources();
    }

    /**
     * Lien vers le registre depuis le dossier d'homologation d'un système ; null quand le
     * référentiel est désactivé ou le droit absent.
     *
     * @return array{url: string, followed: bool}|null
     */
    public static function linkFor(int $accreditationId): ?array
    {
        return self::canView() ? [
            'url'      => self::getSearchURL() . '?system=' . $accreditationId,
            'followed' => isset(self::systems()[$accreditationId]),
        ] : null;
    }

    /**
     * Lignes de l'export CSV, en-tête compris.
     *
     * @param array<string, mixed> $dashboard voir dashboard()
     * @return list<list<string>>
     */
    public static function csvRows(array $dashboard): array
    {
        $lines = [[
            __('System', 'grcmanager'), __('Rule', 'grcmanager'), __('Theme', 'grcmanager'),
            __('Title', 'grcmanager'), __('Applicability', 'grcmanager'), __('Justification', 'grcmanager'),
            __('Implementation status', 'grcmanager'), __('Owner', 'grcmanager'), __('Due date', 'grcmanager'),
            __('Notes', 'grcmanager'), __('Documents', 'grcmanager'), 'ISO 27001',
        ]];
        foreach ($dashboard['themes'] as $theme) {
            foreach ($theme['lines'] as $line) {
                $lines[] = [
                    $dashboard['system']['name'], $line['code'], $theme['name'], $line['title'],
                    $line['applicability_label'], $line['justification'], $line['status_label'], $line['owner'],
                    $line['due_date'], $line['comment'], (string) $line['documents'],
                    implode(', ', self::catalog()::annexAFor($line['code'])),
                ];
            }
        }

        return $lines;
    }

    /**
     * État des règles en PDF (HTML pour PdfRenderer).
     *
     * @param array<string, mixed> $dashboard voir dashboard()
     */
    public static function reportHtml(array $dashboard): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/accredited_report.html.twig', $dashboard + [
            'register_key'       => self::framework(),
            'report_title'       => sprintf(__('Status of the rules of %s', 'grcmanager'), self::catalog()::LAW),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => $dashboard['system']['name'],
        ] + self::catalog()::sources());
    }

    // ------------------------------------------------------------------ Fiche.

    protected static function codeSearchLabel(): string
    {
        return __('Rule', 'grcmanager');
    }

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $own = static fn (int $id, string $field, string $name, string $datatype): array => [
            'id' => $id, 'table' => $table, 'field' => $field, 'name' => $name, 'datatype' => $datatype,
            'massiveaction' => false,
        ];

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            $own(1, 'code', self::codeSearchLabel(), 'itemlink'),
            $own(2, 'id', __('ID'), 'number'),
            $own(3, 'justification', __('Justification', 'grcmanager'), 'text'),
            [
                'id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            ],
            $own(5, 'due_date', __('Due date', 'grcmanager'), 'date'),
            $own(6, 'comment', __('Notes', 'grcmanager'), 'text'),
            $own(7, 'date_mod', __('Last update', 'grcmanager'), 'datetime'),
            [
                'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
                'datatype' => 'dropdown', 'massiveaction' => false,
            ],
        ];
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $systemId = (int) ($this->fields[self::SYSTEM_FIELD] ?? 0);
        $system = self::systems()[$systemId] ?? null;

        // Mesures de l'Annexe A liées (indicatif), dans la SoA suivie par l'entité.
        $annexA = [];
        if (FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) && Control::canView()) {
            $controlIds = EntityPerimeter::controlIdsByCode((int) ($this->fields['entities_id'] ?? 0));
            foreach (self::catalog()::annexAFor($code) as $control) {
                $annexA[] = [
                    'code'  => $control,
                    'title' => Control::getControlTitle($control),
                    'url'   => isset($controlIds[$control]) ? Control::getFormURLWithID($controlIds[$control]) : '',
                ];
            }
        }
        $neighbours = [];
        foreach (self::catalog()::neighbours($code, SecNumCloudConfig::perspective()) as $key => $references) {
            if ($references !== [] && FrameworkConfig::isEnabled($key)) {
                $neighbours[FrameworkSelection::FRAMEWORKS[$key]] = $references;
            }
        }

        TemplateRenderer::getInstance()->display(self::template('%s_requirement_form.html.twig'), [
            'register_key'    => self::framework(),
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => self::catalog()::title($code),
            'theme'           => self::catalog()::themeTitle(self::catalog()::themeOf($code)),
            'objective'       => self::catalog()::objective($code),
            'system'          => $system,
            'in_scope'        => $system !== null
                && in_array($code, self::rules()::codes($system['profile']), true),
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'annex_a'         => $annexA,
            'neighbours'      => $neighbours,
            'register_url'    => self::getSearchURL() . '?system=' . $systemId,
        ] + self::catalog()::sources());

        return true;
    }
}
