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

namespace GlpiPlugin\Grcmanager\Services\Oscal;

/**
 * Issue #884 : documents OSCAL (Open Security Controls Assessment Language, NIST) construits à partir
 * de données déjà lues et traduites. Logique pure, sans GLPI.
 *
 * Références (OSCAL 1.2.3, dernière version publiée par le NIST) :
 * - modèles : https://pages.nist.gov/OSCAL/resources/concepts/layer/
 * - référence JSON du catalogue : https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/catalog/json-reference/
 * - profil : https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/profile/json-reference/
 * - plan de sécurité du système (SSP) :
 *   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/system-security-plan/json-reference/
 * - résultats d'évaluation : https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/assessment-results/json-reference/
 * - schémas JSON officiels : https://github.com/usnistgov/OSCAL/releases/tag/v1.2.3 (copie dans
 *   resources/oscal/v1.2.3, contre laquelle les tests valident chaque document).
 *
 * Contraintes des schémas respectées ici :
 * - identifiants (`id`, `control-id`, `target-id`) : jetons NCName, `^(\p{L}|_)(\p{L}|\p{N}|[.\-_])*$` ;
 * - UUID de version 4 ;
 * - chaînes « StringDatatype » (valeurs des propriétés, nom du système, version) : non vides, sans
 *   retour à la ligne ni espace au début ou à la fin ;
 * - dates avec fuseau horaire (`2026-12-08T10:00:00Z`).
 *
 * Aucun texte de norme n'est exporté : seulement les codes et les intitulés que le plugin affiche déjà.
 */
final class OscalBuilder
{
    public const OSCAL_VERSION = '1.2.3';

    /** Espace de noms des propriétés propres au plugin (les noms sans `ns` sont ceux d'OSCAL). */
    public const NS = 'https://github.com/parime/glpi-iso27001-management/ns/oscal';

    /** Clé du référentiel dont les mesures sont celles de la SoA (identifiants sans préfixe). */
    public const ANNEX_A = 'iso27001';

    public const MODEL_CATALOG = 'catalog';
    public const MODEL_PROFILE = 'profile';
    public const MODEL_SSP = 'system-security-plan';
    public const MODEL_ASSESSMENT_RESULTS = 'assessment-results';
    /** Issue #1448 : table de correspondance (Control Mapping Model), lue à l'import seulement. */
    public const MODEL_MAPPING = 'mapping-collection';

    public const MODELS = [
        self::MODEL_CATALOG, self::MODEL_PROFILE, self::MODEL_SSP, self::MODEL_ASSESSMENT_RESULTS,
    ];

    /** Méthodes de test du plugin => méthodes d'observation OSCAL (EXAMINE, INTERVIEW, TEST). */
    private const METHODS = [
        'inspection' => 'EXAMINE',
        'sampling'   => 'EXAMINE',
        'technical'  => 'TEST',
        'interview'  => 'INTERVIEW',
    ];

    /** UUID aléatoire de version 4 (RFC 4122). */
    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Jeton OSCAL (NCName) tiré d'un code : minuscules, caractères interdits remplacés par un tiret,
     * préfixé par « _ » s'il ne commence pas par une lettre. « A.5.1 » donne « a.5.1 », « CIS 1 »
     * donne « cis-1 ».
     */
    public static function token(string $value): string
    {
        $token = (string) preg_replace('/[^\p{L}\p{N}._-]+/u', '-', mb_strtolower(trim($value)));
        $token = trim($token, '-');
        if (preg_match('/^(\p{L}|_)/u', $token) !== 1) {
            $token = '_' . $token;
        }

        return $token;
    }

    /** Identifiant OSCAL d'une mesure : sans préfixe pour l'Annexe A, préfixé par le référentiel sinon. */
    public static function controlId(string $framework, string $code): string
    {
        return $framework === self::ANNEX_A ? self::token($code) : self::token($framework . '-' . $code);
    }

    /** Identifiant de l'objectif d'évaluation d'une mesure (cible des constats). */
    public static function objectiveId(string $controlId): string
    {
        return $controlId . '_obj';
    }

    /**
     * Chaîne d'une ligne (StringDatatype) : espaces et retours à la ligne réduits à une espace ;
     * $fallback si le texte est vide.
     */
    public static function line(?string $value, string $fallback = '-'): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $line === '' ? $fallback : $line;
    }

    /** Date et heure UTC au format OSCAL. */
    public static function dateTime(int $timestamp): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }

    /**
     * Date du plugin (AAAA-MM-JJ) au format OSCAL, minuit dans le fuseau de $timezone, exprimé en UTC.
     * Null pour une date vide ou illisible.
     */
    public static function fromDate(?string $date, string $timezone = 'UTC'): ?string
    {
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }
        try {
            $moment = new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone($timezone));
        } catch (\Exception) {
            return null;
        }

        return self::dateTime($moment->getTimestamp());
    }

    /**
     * Métadonnées communes (titre, date de modification, version du document, version d'OSCAL).
     *
     * @return array<string, mixed>
     */
    public static function metadata(string $title, string $version, string $lastModified, string $remarks = ''): array
    {
        $metadata = [
            'title'         => self::line($title),
            'last-modified' => $lastModified,
            'version'       => self::line($version),
            'oscal-version' => self::OSCAL_VERSION,
        ];
        if (trim($remarks) !== '') {
            $metadata['remarks'] = $remarks;
        }

        return $metadata;
    }

    /**
     * Propriété propre au plugin ; null si la valeur est vide.
     *
     * @return array{name: string, ns: string, value: string}|null
     */
    private static function prop(string $name, ?string $value): ?array
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : ['name' => $name, 'ns' => self::NS, 'value' => $value];
    }

    /**
     * @param list<array<string, string>|null> $props
     * @param array<string, mixed>              $node
     * @return array<string, mixed>
     */
    private static function withProps(array $node, array $props): array
    {
        $props = array_values(array_filter($props));
        if ($props !== []) {
            $node['props'] = $props;
        }

        return $node;
    }

    /**
     * Ressource d'annexe (back-matter) : titre, description et lien relatif facultatif.
     *
     * @return array<string, mixed>
     */
    public static function resource(string $uuid, string $title, string $description, string $href = ''): array
    {
        $resource = ['uuid' => $uuid, 'title' => self::line($title), 'description' => $description];
        if ($href !== '') {
            $resource['rlinks'] = [['href' => $href, 'media-type' => 'application/json']];
        }

        return $resource;
    }

    /**
     * Catalogue : un groupe par référentiel (l'Annexe A découpée par thème), une mesure par code.
     *
     * @param array<string, mixed> $metadata
     * @param list<array{key: string, title: string,
     *     groups?: list<array{key: string, title: string, controls: list<array<string, mixed>>}>,
     *     controls?: list<array<string, mixed>>}> $frameworks mesures : code, title, annex_a (codes de
     *     l'Annexe A reliés), objective (vrai : objectif d'évaluation, cible des constats)
     * @return array<string, mixed>
     */
    public static function catalog(array $metadata, array $frameworks): array
    {
        $seen = [];
        $annexA = [];
        foreach ($frameworks as $framework) {
            if ($framework['key'] !== self::ANNEX_A) {
                continue;
            }
            foreach (self::allControls($framework) as $control) {
                $annexA[self::controlId(self::ANNEX_A, (string) $control['code'])] = true;
            }
        }
        $groups = [];
        foreach ($frameworks as $framework) {
            $group = [
                'id'    => self::unique(self::token($framework['key']), $seen),
                'title' => self::line($framework['title']),
            ];
            $subgroups = [];
            foreach ($framework['groups'] ?? [] as $sub) {
                $controls = self::catalogControls($framework['key'], $sub['controls'], $annexA, $seen);
                if ($controls === []) {
                    continue;
                }
                $subgroups[] = [
                    'id'       => self::unique(self::token($framework['key'] . '-' . $sub['key']), $seen),
                    'title'    => self::line($sub['title']),
                    'controls' => $controls,
                ];
            }
            if ($subgroups !== []) {
                $group['groups'] = $subgroups;
            }
            $controls = self::catalogControls($framework['key'], $framework['controls'] ?? [], $annexA, $seen);
            if ($controls !== []) {
                $group['controls'] = $controls;
            }
            if ($subgroups === [] && $controls === []) {
                continue;
            }
            $groups[] = $group;
        }

        $catalog = ['uuid' => self::uuid(), 'metadata' => $metadata];
        if ($groups !== []) {
            $catalog['groups'] = $groups;
        }

        return ['catalog' => $catalog];
    }

    /**
     * @param array{groups?: list<array{controls: list<array<string, mixed>>}>,
     *     controls?: list<array<string, mixed>>} $framework
     * @return list<array<string, mixed>>
     */
    private static function allControls(array $framework): array
    {
        $controls = $framework['controls'] ?? [];
        foreach ($framework['groups'] ?? [] as $sub) {
            array_push($controls, ...$sub['controls']);
        }

        return $controls;
    }

    /**
     * @param list<array<string, mixed>> $controls
     * @param array<string, true>        $annexA identifiants des mesures de l'Annexe A du catalogue
     * @param array<string, true>        $seen   identifiants déjà pris dans le document
     * @return list<array<string, mixed>>
     */
    private static function catalogControls(string $framework, array $controls, array $annexA, array &$seen): array
    {
        $out = [];
        foreach ($controls as $control) {
            $code = self::line((string) ($control['code'] ?? ''), '');
            if ($code === '') {
                continue;
            }
            $id = self::unique(self::controlId($framework, $code), $seen);
            $node = [
                'id'    => $id,
                'title' => self::line((string) ($control['title'] ?? ''), $code),
                // « label » : propriété OSCAL du libellé affiché de la mesure.
                'props' => [['name' => 'label', 'value' => $code]],
            ];
            $links = [];
            foreach ((array) ($control['annex_a'] ?? []) as $annexACode) {
                $target = self::controlId(self::ANNEX_A, (string) $annexACode);
                if ($framework !== self::ANNEX_A && isset($annexA[$target])) {
                    $links[$target] = ['href' => '#' . $target, 'rel' => 'related'];
                }
            }
            if ($links !== []) {
                $node['links'] = array_values($links);
            }
            if (!empty($control['objective'])) {
                $node['parts'] = [[
                    'id'   => self::unique(self::objectiveId($id), $seen),
                    'name' => 'assessment-objective',
                ]];
            }
            $out[] = $node;
        }

        return $out;
    }

    /**
     * @param array<string, true> $seen
     */
    private static function unique(string $id, array &$seen): string
    {
        $candidate = $id;
        for ($n = 2; isset($seen[$candidate]); $n++) {
            $candidate = $id . '-' . $n;
        }
        $seen[$candidate] = true;

        return $candidate;
    }

    /**
     * Profil : les mesures de l'Annexe A retenues dans la SoA (applicables, entièrement ou en partie),
     * sélectionnées dans le catalogue décrit par $catalog (ressource d'annexe).
     *
     * @param array<string, mixed> $metadata
     * @param list<string>         $codes   codes des mesures retenues
     * @param array<string, mixed> $catalog ressource d'annexe du catalogue (resource())
     * @return array<string, mixed>|null null sans aucune mesure retenue : depuis OSCAL 1.2, un import
     *     doit inclure des mesures (include-all ou include-controls), et include-all prendrait aussi
     *     les autres référentiels du catalogue
     */
    public static function profile(array $metadata, array $codes, array $catalog): ?array
    {
        $import = ['href' => '#' . $catalog['uuid']];
        $ids = array_values(array_unique(array_map(
            static fn (string $code): string => self::controlId(self::ANNEX_A, $code),
            $codes
        )));
        if ($ids === []) {
            return null;
        }
        $import['include-controls'] = [['with-ids' => $ids]];

        return ['profile' => [
            'uuid'        => self::uuid(),
            'metadata'    => $metadata,
            'imports'     => [$import],
            'merge'       => ['as-is' => true],
            'back-matter' => ['resources' => [$catalog]],
        ]];
    }

    /**
     * État de mise en œuvre OSCAL d'une mesure de la SoA : exclue => not-applicable ; sinon selon
     * l'état du plugin (non démarrée => planned, en cours => partial, mise en œuvre ou vérifiée =>
     * implemented).
     */
    public static function implementationState(string $applicability, string $status): string
    {
        if ($applicability === 'no') {
            return 'not-applicable';
        }

        return match ($status) {
            'implemented', 'verified' => 'implemented',
            'in_progress'             => 'partial',
            default                   => 'planned',
        };
    }

    /**
     * Plan de sécurité du système (SSP) : la déclaration d'applicabilité. Le système est le périmètre
     * du SMSI de l'entité ; chaque mesure de l'Annexe A y a une exigence mise en œuvre.
     *
     * @param array<string, mixed> $metadata
     * @param array{id: string, name: string, description: string, boundary: string,
     *     information_title: string, information_description: string, user_title: string,
     *     component_description: string, implementation_description: string} $system
     * @param list<array{code: string, applicability: string, implementation_status: string,
     *     description: string, status_remarks: string, remarks: string, selection_reasons: list<string>,
     *     exclusion_category: string, residual_risk: string, compensating: list<string>}> $controls
     * @param array<string, mixed> $profile ressource d'annexe du profil (resource())
     * @param list<array<string, mixed>> $resources autres ressources d'annexe (catalogue)
     * @return array<string, mixed>
     */
    public static function systemSecurityPlan(
        array $metadata,
        array $system,
        array $controls,
        array $profile,
        array $resources = []
    ): array {
        $componentUuid = self::uuid();
        $requirements = [];
        foreach ($controls as $control) {
            $status = [
                'state' => self::implementationState($control['applicability'], $control['implementation_status']),
            ];
            if (trim($control['status_remarks']) !== '') {
                $status['remarks'] = $control['status_remarks'];
            }
            $props = [
                self::prop('applicability', $control['applicability']),
                self::prop('implementation-status', $control['implementation_status']),
                self::prop('exclusion-category', $control['exclusion_category']),
                self::prop('residual-risk', $control['residual_risk']),
            ];
            foreach ($control['selection_reasons'] as $reason) {
                $props[] = self::prop('selection-reason', $reason);
            }
            foreach ($control['compensating'] as $code) {
                $props[] = self::prop('compensating-control', self::controlId(self::ANNEX_A, $code));
            }
            $requirement = self::withProps([
                'uuid'       => self::uuid(),
                'control-id' => self::controlId(self::ANNEX_A, $control['code']),
            ], $props);
            $requirement['by-components'] = [[
                'component-uuid'        => $componentUuid,
                'uuid'                  => self::uuid(),
                'description'           => $control['description'],
                'implementation-status' => $status,
            ]];
            if (trim($control['remarks']) !== '') {
                $requirement['remarks'] = $control['remarks'];
            }
            $requirements[] = $requirement;
        }

        return ['system-security-plan' => [
            'uuid'                   => self::uuid(),
            'metadata'               => $metadata,
            'import-profile'         => ['href' => '#' . $profile['uuid']],
            'system-characteristics' => [
                'system-ids'             => [['id' => self::line($system['id'])]],
                'system-name'            => self::line($system['name']),
                'description'            => $system['description'],
                'system-information'     => ['information-types' => [[
                    'uuid'        => self::uuid(),
                    'title'       => self::line($system['information_title']),
                    'description' => $system['information_description'],
                ]]],
                'status'                 => ['state' => 'operational'],
                'authorization-boundary' => ['description' => $system['boundary']],
            ],
            'system-implementation'  => [
                'users'      => [['uuid' => self::uuid(), 'title' => self::line($system['user_title'])]],
                'components' => [[
                    'uuid'        => $componentUuid,
                    'type'        => 'this-system',
                    'title'       => self::line($system['name']),
                    'description' => $system['component_description'],
                    'status'      => ['state' => 'operational'],
                ]],
            ],
            'control-implementation' => [
                'description'              => $system['implementation_description'],
                'implemented-requirements' => $requirements,
            ],
            'back-matter'            => ['resources' => array_merge([$profile], $resources)],
        ]];
    }

    /** Méthode d'observation OSCAL d'une méthode de test du plugin (UNKNOWN si inconnue). */
    public static function observationMethod(string $method): string
    {
        return self::METHODS[$method] ?? 'UNKNOWN';
    }

    /**
     * État d'un constat d'après le résultat du test : efficace => satisfied (pass) ; inefficace =>
     * not-satisfied (fail) ; partiellement efficace => not-satisfied (other).
     *
     * @return array{state: string, reason: string}
     */
    public static function findingStatus(string $result): array
    {
        return match ($result) {
            'effective'   => ['state' => 'satisfied', 'reason' => 'pass'],
            'ineffective' => ['state' => 'not-satisfied', 'reason' => 'fail'],
            default       => ['state' => 'not-satisfied', 'reason' => 'other'],
        };
    }

    /**
     * Résultats d'évaluation : une observation par test d'efficacité, un constat par mesure testée
     * (d'après son dernier test), relié à toutes les observations de la mesure.
     *
     * @param array<string, mixed> $metadata
     * @param array{title: string, description: string, start: string, empty: string} $result
     * @param list<array{code: string, title: string, date: string, method: string, result: string,
     *     review_status: string, description: string, observation_title: string, finding_title: string,
     *     finding_description: string, expires: string|null}> $tests dates OSCAL (fromDate()),
     *     du plus ancien au plus récent
     * @param array<string, mixed> $plan ressource d'annexe décrivant le plan de test (resource())
     * @return array<string, mixed>
     */
    public static function assessmentResults(array $metadata, array $result, array $tests, array $plan): array
    {
        $observations = [];
        $byControl = [];
        $start = null;
        $end = null;
        foreach ($tests as $test) {
            $uuid = self::uuid();
            $observation = self::withProps([
                'uuid'        => $uuid,
                'title'       => self::line($test['observation_title']),
                'description' => $test['description'],
            ], [
                self::prop('control-test-method', $test['method']),
                self::prop('control-test-result', $test['result']),
                self::prop('review-status', $test['review_status']),
            ]);
            $observation['methods'] = [self::observationMethod($test['method'])];
            $observation['types'] = ['control-objective'];
            $observation['collected'] = $test['date'];
            if ($test['expires'] !== null && $test['expires'] > $test['date']) {
                $observation['expires'] = $test['expires'];
            }
            $observations[] = $observation;
            $byControl[$test['code']]['observations'][] = $uuid;
            // Tests du plus ancien au plus récent : le dernier lu est le plus récent.
            $byControl[$test['code']]['latest'] = $test;
            $start = $start === null || $test['date'] < $start ? $test['date'] : $start;
            $end = $end === null || $test['date'] > $end ? $test['date'] : $end;
        }

        $findings = [];
        $selected = [];
        foreach ($byControl as $code => $entry) {
            $controlId = self::controlId(self::ANNEX_A, (string) $code);
            $selected[] = ['control-id' => $controlId];
            $latest = $entry['latest'];
            $findings[] = [
                'uuid'                 => self::uuid(),
                'title'                => self::line($latest['finding_title']),
                'description'          => $latest['finding_description'],
                'target'               => [
                    'type'      => 'objective-id',
                    'target-id' => self::objectiveId($controlId),
                    'status'    => self::findingStatus($latest['result']),
                ],
                'related-observations' => array_map(
                    static fn (string $uuid): array => ['observation-uuid' => $uuid],
                    $entry['observations']
                ),
            ];
        }

        $node = [
            'uuid'              => self::uuid(),
            'title'             => self::line($result['title']),
            'description'       => $result['description'],
            'start'             => $start ?? $result['start'],
        ];
        if ($end !== null && $end > $node['start']) {
            $node['end'] = $end;
        }
        $node['reviewed-controls'] = [
            'control-selections' => [$selected !== []
                ? ['include-controls' => $selected]
                // Aucun test : tout le périmètre évalué, sans observation (OSCAL 1.2 exige include-all
                // ou include-controls).
                : ['description' => $result['empty'], 'include-all' => new \stdClass()]],
        ];
        if ($observations !== []) {
            $node['observations'] = $observations;
            $node['findings'] = $findings;
        }

        return ['assessment-results' => [
            'uuid'        => self::uuid(),
            'metadata'    => $metadata,
            'import-ap'   => ['href' => '#' . $plan['uuid']],
            'results'     => [$node],
            'back-matter' => ['resources' => [$plan]],
        ]];
    }

    /**
     * JSON lisible, UTF-8 non échappé ; « < » et « > » échappés (<) pour qu'aucun navigateur ne
     * puisse interpréter un texte saisi comme du HTML.
     *
     * @param array<string, mixed> $document
     */
    public static function encode(array $document): string
    {
        return (string) json_encode(
            $document,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
                | JSON_THROW_ON_ERROR
        );
    }

    /** Nom du fichier téléchargé : oscal-<modèle>-<date>.json. */
    public static function filename(string $model, string $date): string
    {
        return 'oscal-' . $model . '-' . $date . '.json';
    }
}
