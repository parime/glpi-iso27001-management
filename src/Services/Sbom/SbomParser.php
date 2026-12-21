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

namespace GlpiPlugin\Grcmanager\Services\Sbom;

use GlpiPlugin\Grcmanager\Services\Access\AdAuditReports;

/**
 * Issue #869 : lecture sûre d'une nomenclature logicielle (SBOM) en JSON, CycloneDX ou SPDX 2.x,
 * et d'un document VEX (CycloneDX VEX ou OpenVEX).
 *
 * Issue #1443 : nomenclatures et VEX reçus des fournisseurs. S'y ajoutent :
 * - CycloneDX en XML (https://cyclonedx.org/docs/1.6/xml/, schéma bom-1.6.xsd), ramené à la forme
 *   JSON (https://cyclonedx.org/docs/1.6/json/) puis lu par le même code ;
 * - CSAF 2.0, profil VEX (https://docs.oasis-open.org/csaf/csaf/v2.0/os/csaf-v2.0-os.html,
 *   section 4.5 ; arbre des produits 3.2.2, statut des produits 3.2.3.9, drapeaux 3.2.3.5,
 *   menaces 3.2.3.14, scores 3.2.3.13) ;
 * - le produit décrit par le document (CycloneDX metadata.component, paquet SPDX 2.3 désigné par
 *   documentDescribes ou DESCRIBES, https://spdx.github.io/spdx-spec/v2.3/), pour le rapprocher
 *   des logiciels du parc ;
 * - pour OpenVEX (https://github.com/openvex/spec/blob/main/OPENVEX-SPEC.md) et CSAF, la version
 *   du produit visé quand le document la donne.
 *
 * XML lu sans aucune entité ni DTD : un document qui déclare un DOCTYPE est refusé avant analyse,
 * libxml ne charge rien du réseau (LIBXML_NONET) et ne substitue aucune entité.
 *
 * Lecture sûre :
 * - taille limitée (MAX_BYTES), refusée avant tout décodage ;
 * - profondeur du JSON bornée (MAX_DEPTH, refus de json_decode au-delà) ;
 * - nombre de composants et de vulnérabilités borné (MAX_COMPONENTS, MAX_VULNERABILITIES) : au-delà,
 *   le fichier est refusé plutôt que lu en partie (une nomenclature incomplète ne prouve rien) ;
 * - seuls quelques champs texte sont gardés, coupés à la longueur de leur colonne et nettoyés des
 *   balises et des caractères de contrôle ; aucune adresse du fichier n'est suivie.
 */
final class SbomParser
{
    public const FORMAT_CYCLONEDX = 'cyclonedx';

    public const FORMAT_SPDX = 'spdx';

    public const FORMAT_OPENVEX = 'openvex';

    public const FORMAT_CSAF = 'csaf';

    /**
     * Espace de noms des nomenclatures CycloneDX en XML (« cyclonedx.org/schema/bom/ » suivi de la
     * version, 1.0 à 1.6, derrière le schéma d'URI de la spécification). Simple identifiant XML :
     * aucune adresse n'est ouverte.
     */
    private const CYCLONEDX_XML_NAMESPACE = '#^[a-z]+://cyclonedx\.org/schema/bom/(\d+\.\d+)$#';

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_DEPTH = 64;

    public const MAX_COMPONENTS = 10000;

    public const MAX_VULNERABILITIES = 5000;

    public const ERROR_EMPTY = 'empty';

    public const ERROR_TOO_LARGE = 'too_large';

    public const ERROR_INVALID = 'invalid';

    public const ERROR_NOT_SBOM = 'not_sbom';

    public const ERROR_NOT_VEX = 'not_vex';

    public const ERROR_TOO_MANY = 'too_many';

    /** Identifiant de vulnérabilité gardé (CVE, GHSA, OSV...). */
    private const VULNERABILITY_ID = '/^[A-Za-z][A-Za-z0-9]{1,15}-[A-Za-z0-9][A-Za-z0-9._:-]{2,46}$/';

    /**
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    public static function emptyResult(): array
    {
        return [
            'error' => '', 'format' => '', 'spec_version' => '', 'name' => '', 'date' => '',
            'product' => self::emptyProduct(), 'components' => [], 'vulnerabilities' => [],
        ];
    }

    /**
     * Produit décrit par le document (issue #1443) : nom, version, purl, CPE et fournisseur.
     *
     * @return array<string, string>
     */
    public static function emptyProduct(): array
    {
        return ['name' => '', 'version' => '', 'purl' => '', 'cpe' => '', 'supplier' => ''];
    }

    /**
     * Issue #1679 : date du document (date-time RFC 3339 dans les quatre formats), ramenée à l'heure
     * UTC au format de la base ; vide si absente ou illisible. Sources :
     * - CycloneDX metadata.timestamp (https://cyclonedx.org/docs/1.6/json/#metadata_timestamp) ;
     * - SPDX 2.3 creationInfo.created
     *   (https://spdx.github.io/spdx-spec/v2.3/document-creation-information/#69-created-field) ;
     * - OpenVEX last_updated, sinon timestamp
     *   (https://github.com/openvex/spec/blob/main/OPENVEX-SPEC.md, section « Document ») ;
     * - CSAF 2.0 document.tracking.current_release_date (section 3.2.1.12.2).
     */
    public static function documentDate(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 64) {
            return '';
        }
        $value = trim($value);
        $pattern = '/^\d{4}-\d{2}-\d{2}[Tt ]\d{2}:\d{2}:\d{2}(\.\d+)?([Zz]|[+-]\d{2}:\d{2})$/';
        if (preg_match($pattern, $value) !== 1) {
            return '';
        }
        try {
            $date = new \DateTimeImmutable(str_replace(['t', 'z'], ['T', 'Z'], $value));
        } catch (\Exception) {
            return '';
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Nomenclature CycloneDX ou SPDX. Les vulnérabilités d'un fichier CycloneDX (souvent ajoutées
     * par l'outil d'analyse) et leur analyse VEX éventuelle sont lues aussi.
     *
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    public static function parseSbom(string $content): array
    {
        $data = self::decode($content);
        if (is_string($data)) {
            return ['error' => $data] + self::emptyResult();
        }
        if (self::isCycloneDx($data)) {
            return self::cycloneDx($data);
        }
        $spdx = $data['spdxVersion'] ?? null;
        if (is_string($spdx) && str_starts_with($spdx, 'SPDX-2.')) {
            return self::spdx($data);
        }

        return ['error' => self::ERROR_NOT_SBOM] + self::emptyResult();
    }

    /**
     * Document VEX : CycloneDX (vulnérabilités avec leur analyse) ou OpenVEX (déclarations).
     * Seules les vulnérabilités qui portent un statut sont gardées.
     *
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    public static function parseVex(string $content): array
    {
        $data = self::decode($content);
        if (is_string($data)) {
            return ['error' => $data === self::ERROR_NOT_SBOM ? self::ERROR_NOT_VEX : $data] + self::emptyResult();
        }
        if (self::isCycloneDx($data)) {
            $result = self::cycloneDx($data);
            if ($result['error'] !== '') {
                return $result;
            }
            $result['vulnerabilities'] = array_values(array_filter(
                $result['vulnerabilities'],
                static fn (array $v): bool => $v['status'] !== ''
            ));

            return $result['vulnerabilities'] === []
                ? ['error' => self::ERROR_NOT_VEX] + self::emptyResult()
                : $result;
        }
        $context = $data['@context'] ?? '';
        if (is_string($context) && str_starts_with($context, 'https://openvex.dev/ns')) {
            return self::openVex($data);
        }
        $document = is_array($data['document'] ?? null) ? $data['document'] : [];
        if (($document['category'] ?? null) === 'csaf_vex') {
            return self::csafVex($data);
        }

        return ['error' => self::ERROR_NOT_VEX] + self::emptyResult();
    }

    /**
     * @return array<mixed>|string tableau décodé, ou code d'erreur
     */
    private static function decode(string $content): array|string
    {
        if (strlen($content) > self::MAX_BYTES) {
            return self::ERROR_TOO_LARGE;
        }
        $text = AdAuditReports::toUtf8($content);
        if ($text === null) {
            return self::ERROR_INVALID;
        }
        if (trim($text) === '') {
            return self::ERROR_EMPTY;
        }
        if (str_starts_with(ltrim($text), '<')) {
            return self::cycloneDxXml($text);
        }
        try {
            $data = json_decode($text, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return self::ERROR_INVALID;
        }

        return is_array($data) && !array_is_list($data) ? $data : self::ERROR_NOT_SBOM;
    }

    /**
     * @param array<mixed> $data
     */
    private static function isCycloneDx(array $data): bool
    {
        return ($data['bomFormat'] ?? null) === 'CycloneDX';
    }

    /**
     * @param array<mixed> $data
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    private static function cycloneDx(array $data): array
    {
        $result = self::emptyResult();
        $result['format'] = self::FORMAT_CYCLONEDX;
        $result['spec_version'] = self::text($data['specVersion'] ?? '', 32);
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $root = is_array($metadata['component'] ?? null) ? $metadata['component'] : [];
        $result['name'] = self::text($root['name'] ?? '', 255);
        $result['date'] = self::documentDate($metadata['timestamp'] ?? null);
        $product = self::cycloneDxComponent($root);
        if ($product !== null) {
            $supplier = is_array($metadata['supplier'] ?? null)
                ? self::text($metadata['supplier']['name'] ?? '', 255)
                : '';
            $result['product'] = [
                'name'     => $product['name'],
                'version'  => $product['version'],
                'purl'     => $product['purl'],
                'cpe'      => $product['cpe'],
                'supplier' => $product['supplier'] !== '' ? $product['supplier'] : $supplier,
            ];
        }

        // Composants imbriqués (components dans components) : parcours en largeur, borné.
        $queue = is_array($data['components'] ?? null) ? array_values($data['components']) : [];
        $components = [];
        $seen = 0;
        while ($queue !== []) {
            $item = array_shift($queue);
            if (++$seen > self::MAX_COMPONENTS) {
                return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
            }
            if (!is_array($item)) {
                continue;
            }
            $component = self::cycloneDxComponent($item);
            if ($component !== null) {
                $components[] = $component;
            }
            if (is_array($item['components'] ?? null)) {
                array_push($queue, ...array_values($item['components']));
            }
        }
        $result['components'] = $components;

        $vulnerabilities = is_array($data['vulnerabilities'] ?? null) ? $data['vulnerabilities'] : [];
        if (count($vulnerabilities) > self::MAX_VULNERABILITIES) {
            return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
        }
        foreach ($vulnerabilities as $vulnerability) {
            $parsed = is_array($vulnerability) ? self::cycloneDxVulnerability($vulnerability) : null;
            if ($parsed !== null) {
                $result['vulnerabilities'][] = $parsed;
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $item
     * @return array<string, string>|null
     */
    private static function cycloneDxComponent(array $item): ?array
    {
        $name = self::text($item['name'] ?? '', 255);
        if ($name === '') {
            return null;
        }
        $group = self::text($item['group'] ?? '', 255);
        $supplier = is_array($item['supplier'] ?? null) ? ($item['supplier']['name'] ?? '') : '';

        return [
            'bom_ref'  => self::text($item['bom-ref'] ?? '', 255),
            'name'     => $group !== '' ? self::text($group . '/' . $name, 255) : $name,
            'version'  => self::text($item['version'] ?? '', 100),
            'type'     => self::text($item['type'] ?? '', 32),
            'purl'     => self::text($item['purl'] ?? '', 512),
            'cpe'      => self::text($item['cpe'] ?? '', 512),
            'supplier' => self::text($supplier !== '' ? $supplier : ($item['publisher'] ?? ''), 255),
            'licenses' => self::cycloneDxLicenses($item['licenses'] ?? null),
        ];
    }

    /**
     * @param array<mixed> $vulnerability
     * @return array<string, mixed>|null
     */
    private static function cycloneDxVulnerability(array $vulnerability): ?array
    {
        $id = self::vulnerabilityId($vulnerability['id'] ?? '');
        if ($id === '') {
            return null;
        }
        $refs = [];
        foreach (is_array($vulnerability['affects'] ?? null) ? $vulnerability['affects'] : [] as $affect) {
            $ref = is_array($affect) ? self::text($affect['ref'] ?? '', 512) : '';
            // Référence vers une autre nomenclature : urn:cdx:<série>/<version>#<bom-ref>.
            $hash = strrpos($ref, '#');
            if ($hash !== false && str_starts_with($ref, 'urn:cdx:')) {
                $ref = substr($ref, $hash + 1);
            }
            if ($ref !== '') {
                $refs[] = $ref;
            }
        }
        $score = null;
        foreach (is_array($vulnerability['ratings'] ?? null) ? $vulnerability['ratings'] : [] as $rating) {
            $value = is_array($rating) ? ($rating['score'] ?? null) : null;
            if (is_int($value) || is_float($value)) {
                $score = max($score ?? 0.0, min(10.0, max(0.0, (float) $value)));
            }
        }
        $analysis = is_array($vulnerability['analysis'] ?? null) ? $vulnerability['analysis'] : [];

        return [
            'id'            => $id,
            'components'    => array_values(array_unique($refs)),
            'cvss'          => $score,
            'status'        => VexRules::fromCycloneDxState(self::text($analysis['state'] ?? '', 32)),
            'justification' => VexRules::fromCycloneDxJustification(self::text($analysis['justification'] ?? '', 64)),
            'detail'        => self::text($analysis['detail'] ?? '', 2000),
            'version'       => '',
        ];
    }

    private static function cycloneDxLicenses(mixed $licenses): string
    {
        $names = [];
        foreach (is_array($licenses) ? $licenses : [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $license = is_array($entry['license'] ?? null) ? $entry['license'] : [];
            $name = self::text($entry['expression'] ?? ($license['id'] ?? ($license['name'] ?? '')), 255);
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return self::text(implode(', ', array_unique($names)), 255);
    }

    /**
     * @param array<mixed> $data
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    private static function spdx(array $data): array
    {
        $result = self::emptyResult();
        $result['format'] = self::FORMAT_SPDX;
        $result['spec_version'] = self::text(substr((string) $data['spdxVersion'], 5), 32);
        $result['name'] = self::text($data['name'] ?? '', 255);
        $creation = is_array($data['creationInfo'] ?? null) ? $data['creationInfo'] : [];
        $result['date'] = self::documentDate($creation['created'] ?? null);

        // Le paquet décrit par le document est le produit lui-même, pas l'un de ses composants.
        $described = is_array($data['documentDescribes'] ?? null) ? $data['documentDescribes'] : [];
        foreach (is_array($data['relationships'] ?? null) ? $data['relationships'] : [] as $rel) {
            if (
                is_array($rel) && ($rel['relationshipType'] ?? '') === 'DESCRIBES'
                && ($rel['spdxElementId'] ?? '') === 'SPDXRef-DOCUMENT'
            ) {
                $described[] = $rel['relatedSpdxElement'] ?? '';
            }
        }
        $packages = is_array($data['packages'] ?? null) ? $data['packages'] : [];
        if (count($packages) > self::MAX_COMPONENTS + count($described)) {
            return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
        }
        foreach ($packages as $package) {
            if (!is_array($package)) {
                continue;
            }
            if (in_array($package['SPDXID'] ?? '', $described, true)) {
                $product = $result['product']['name'] === '' ? self::spdxComponent($package) : null;
                if ($product !== null) {
                    $result['product'] = array_intersect_key($product, self::emptyProduct());
                }
                continue;
            }
            $component = self::spdxComponent($package);
            if ($component !== null) {
                $result['components'][] = $component;
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $package
     * @return array<string, string>|null
     */
    private static function spdxComponent(array $package): ?array
    {
        $name = self::text($package['name'] ?? '', 255);
        if ($name === '') {
            return null;
        }
        $purl = '';
        $cpe = '';
        foreach (is_array($package['externalRefs'] ?? null) ? $package['externalRefs'] : [] as $ref) {
            $type = is_array($ref) ? self::text($ref['referenceType'] ?? '', 32) : '';
            $locator = is_array($ref) ? self::text($ref['referenceLocator'] ?? '', 512) : '';
            if ($type === 'purl' && $purl === '') {
                $purl = $locator;
            } elseif (str_starts_with($type, 'cpe2') && $cpe === '') {
                $cpe = $locator;
            }
        }
        $license = self::spdxValue($package['licenseConcluded'] ?? '');
        $supplier = preg_replace('/^(Organization|Person|Tool):\s*/', '', self::spdxValue($package['supplier'] ?? ''));

        return [
            'bom_ref'  => self::text($package['SPDXID'] ?? '', 255),
            'name'     => $name,
            'version'  => self::text(self::spdxValue($package['versionInfo'] ?? ''), 100),
            'type'     => self::text(strtolower(self::spdxValue($package['primaryPackagePurpose'] ?? '')), 32),
            'purl'     => $purl,
            'cpe'      => $cpe,
            'supplier' => self::text($supplier ?? '', 255),
            'licenses' => self::text(
                $license !== '' ? $license : self::spdxValue($package['licenseDeclared'] ?? ''),
                255
            ),
        ];
    }

    /** Valeur SPDX, vide pour NOASSERTION et NONE. */
    private static function spdxValue(mixed $value): string
    {
        $text = self::text($value, 512);

        return in_array($text, ['NOASSERTION', 'NONE'], true) ? '' : $text;
    }

    /**
     * @param array<mixed> $data
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    private static function openVex(array $data): array
    {
        $result = self::emptyResult();
        $result['format'] = self::FORMAT_OPENVEX;
        $result['spec_version'] = self::text($data['version'] ?? '', 32);
        $result['name'] = self::text($data['@id'] ?? '', 255);
        // Date de la dernière révision du document si elle est donnée, sinon celle de sa création.
        $result['date'] = self::documentDate($data['last_updated'] ?? $data['timestamp'] ?? null);
        $statements = is_array($data['statements'] ?? null) ? $data['statements'] : [];
        if (count($statements) > self::MAX_VULNERABILITIES) {
            return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
        }
        foreach ($statements as $statement) {
            $parsed = is_array($statement) ? self::openVexStatement($statement) : null;
            if ($parsed !== null) {
                $result['vulnerabilities'][] = $parsed;
            }
        }

        return $result['vulnerabilities'] === [] ? ['error' => self::ERROR_NOT_VEX] + self::emptyResult() : $result;
    }

    /**
     * @param array<mixed> $statement
     * @return array<string, mixed>|null
     */
    private static function openVexStatement(array $statement): ?array
    {
        $vulnerability = $statement['vulnerability'] ?? '';
        $id = self::vulnerabilityId(
            is_array($vulnerability) ? ($vulnerability['name'] ?? ($vulnerability['@id'] ?? '')) : $vulnerability
        );
        $status = VexRules::fromOpenVexStatus(self::text($statement['status'] ?? '', 32));
        if ($id === '' || $status === '') {
            return null;
        }
        $refs = [];
        $version = '';
        foreach (is_array($statement['products'] ?? null) ? $statement['products'] : [] as $product) {
            // Issue #1443 : version du produit visé, lue dans son purl (« @id » ou identifiers.purl).
            $identifiers = is_array($product) && is_array($product['identifiers'] ?? null)
                ? $product['identifiers']
                : [];
            $purl = self::text($identifiers['purl'] ?? (is_array($product) ? ($product['@id'] ?? '') : $product), 512);
            $version = $version !== '' ? $version : self::purlVersion($purl);
            $subs = is_array($product) && is_array($product['subcomponents'] ?? null) ? $product['subcomponents'] : [];
            foreach ($subs as $sub) {
                $ref = self::text(is_array($sub) ? ($sub['@id'] ?? '') : $sub, 512);
                if ($ref !== '') {
                    $refs[] = $ref;
                }
            }
        }
        $detail = '';
        foreach (['impact_statement', 'action_statement', 'status_notes'] as $key) {
            $detail = $detail !== '' ? $detail : self::text($statement[$key] ?? '', 2000);
        }

        return [
            'id'            => $id,
            'components'    => array_values(array_unique($refs)),
            'cvss'          => null,
            'status'        => $status,
            'justification' => VexRules::justification(self::text($statement['justification'] ?? '', 64)),
            'detail'        => $detail,
            'version'       => $version,
        ];
    }

    // ------------------------------------------------------------------ CSAF 2.0, profil VEX (#1443).

    /**
     * Document CSAF 2.0 de catégorie csaf_vex : chaque vulnérabilité (cve ou ids) donne une entrée
     * par statut et par produit visé (product_status : fixed et first_fixed, known_affected,
     * known_not_affected, under_investigation ; les autres listes ne portent pas de statut VEX).
     * Un produit défini par une relation (default_component_of...) désigne le composant
     * product_reference ; un produit de l'arbre vaut pour le produit entier, avec sa version
     * (branche product_version ou purl) quand elle est donnée. Justification : drapeau (flags) ;
     * explication : menace de catégorie impact (threats) ; score : cvss_v3.baseScore.
     *
     * @param array<mixed> $data
     * @return array{error: string, format: string, spec_version: string, name: string, date: string,
     *     product: array<string, string>, components: list<array<string, string>>,
     *     vulnerabilities: list<array<string, mixed>>}
     */
    private static function csafVex(array $data): array
    {
        $result = self::emptyResult();
        $document = (array) $data['document'];
        $result['format'] = self::FORMAT_CSAF;
        $result['spec_version'] = self::text($document['csaf_version'] ?? '', 32);
        $tracking = is_array($document['tracking'] ?? null) ? $document['tracking'] : [];
        $title = self::text($document['title'] ?? '', 255);
        $result['name'] = $title !== '' ? $title : self::text($tracking['id'] ?? '', 255);
        $result['date'] = self::documentDate($tracking['current_release_date'] ?? null);

        $tree = is_array($data['product_tree'] ?? null) ? $data['product_tree'] : [];
        $products = [];
        $seen = 0;
        if (!self::csafBranches($tree['branches'] ?? null, '', $products, $seen, 0)) {
            return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
        }
        foreach (is_array($tree['full_product_names'] ?? null) ? $tree['full_product_names'] : [] as $full) {
            if (++$seen > self::MAX_COMPONENTS) {
                return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
            }
            self::csafProduct($full, '', $products);
        }
        // Composant d'un produit : la relation renvoie au produit qu'elle désigne (product_reference).
        foreach (is_array($tree['relationships'] ?? null) ? $tree['relationships'] : [] as $relation) {
            if (++$seen > self::MAX_COMPONENTS) {
                return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
            }
            if (!is_array($relation) || !is_array($relation['full_product_name'] ?? null)) {
                continue;
            }
            $id = self::text($relation['full_product_name']['product_id'] ?? '', 255);
            $component = $products[self::text($relation['product_reference'] ?? '', 255)] ?? null;
            $parent = $products[self::text($relation['relates_to_product_reference'] ?? '', 255)] ?? null;
            if ($id !== '' && $component !== null) {
                $products[$id] = [
                    'component' => $component['key'],
                    'key'       => $component['key'],
                    'version'   => $parent['version'] ?? '',
                ];
            }
        }
        $groups = [];
        foreach (is_array($tree['product_groups'] ?? null) ? $tree['product_groups'] : [] as $group) {
            $groupId = is_array($group) ? self::text($group['group_id'] ?? '', 255) : '';
            if ($groupId !== '') {
                $groups[$groupId] = self::textList($group['product_ids'] ?? null, 255);
            }
        }

        $vulnerabilities = is_array($data['vulnerabilities'] ?? null) ? $data['vulnerabilities'] : [];
        if (count($vulnerabilities) > self::MAX_VULNERABILITIES) {
            return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
        }
        foreach ($vulnerabilities as $vulnerability) {
            if (!is_array($vulnerability)) {
                continue;
            }
            foreach (self::csafVulnerability($vulnerability, $products, $groups) as $entry) {
                $result['vulnerabilities'][] = $entry;
                if (count($result['vulnerabilities']) > self::MAX_VULNERABILITIES) {
                    return ['error' => self::ERROR_TOO_MANY] + self::emptyResult();
                }
            }
        }

        return $result['vulnerabilities'] === [] ? ['error' => self::ERROR_NOT_VEX] + self::emptyResult() : $result;
    }

    /**
     * Branches de l'arbre des produits (3.2.2.1), parcourues en profondeur bornée ; la version est
     * celle de la branche product_version la plus proche.
     *
     * @param array<string, array{component: string, key: string, version: string}> $products
     */
    private static function csafBranches(
        mixed $branches,
        string $version,
        array &$products,
        int &$seen,
        int $depth
    ): bool {
        if (!is_array($branches) || $depth > 30) {
            return true;
        }
        foreach ($branches as $branch) {
            if (++$seen > self::MAX_COMPONENTS) {
                return false;
            }
            if (!is_array($branch)) {
                continue;
            }
            $branchVersion = ($branch['category'] ?? '') === 'product_version'
                ? self::text($branch['name'] ?? '', 100)
                : $version;
            if (is_array($branch['product'] ?? null)) {
                self::csafProduct($branch['product'], $branchVersion, $products);
            }
            if (!self::csafBranches($branch['branches'] ?? null, $branchVersion, $products, $seen, $depth + 1)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Produit nommé (full_product_name_t) : clé de rapprochement purl, puis CPE, puis nom.
     *
     * @param array<string, array{component: string, key: string, version: string}> $products
     */
    private static function csafProduct(mixed $full, string $version, array &$products): void
    {
        if (!is_array($full)) {
            return;
        }
        $id = self::text($full['product_id'] ?? '', 255);
        if ($id === '') {
            return;
        }
        $helper = is_array($full['product_identification_helper'] ?? null)
            ? $full['product_identification_helper']
            : [];
        $purl = self::text($helper['purl'] ?? '', 512);
        $cpe = self::text($helper['cpe'] ?? '', 512);
        $name = self::text($full['name'] ?? '', 255);
        $products[$id] = [
            'component' => '',
            'key'       => $purl !== '' ? $purl : ($cpe !== '' ? $cpe : $name),
            'version'   => $version !== '' ? $version : self::purlVersion($purl),
        ];
    }

    /**
     * @param array<mixed> $vulnerability
     * @param array<string, array{component: string, key: string, version: string}> $products
     * @param array<string, list<string>> $groups
     * @return list<array<string, mixed>>
     */
    private static function csafVulnerability(array $vulnerability, array $products, array $groups): array
    {
        $id = self::vulnerabilityId($vulnerability['cve'] ?? '');
        foreach (is_array($vulnerability['ids'] ?? null) ? $vulnerability['ids'] : [] as $other) {
            $id = $id !== '' ? $id : self::vulnerabilityId(is_array($other) ? ($other['text'] ?? '') : '');
        }
        if ($id === '') {
            return [];
        }
        $expand = static function (mixed $item) use ($groups): array {
            $ids = is_array($item) ? self::textList($item['product_ids'] ?? null, 255) : [];
            foreach (is_array($item) ? self::textList($item['group_ids'] ?? null, 255) : [] as $group) {
                array_push($ids, ...($groups[$group] ?? []));
            }

            return $ids;
        };
        $justifications = [];
        foreach (is_array($vulnerability['flags'] ?? null) ? $vulnerability['flags'] : [] as $flag) {
            $label = VexRules::justification(is_array($flag) ? self::text($flag['label'] ?? '', 64) : '');
            foreach ($label !== '' ? $expand($flag) : [] as $productId) {
                $justifications[$productId] ??= $label;
            }
        }
        $details = [];
        foreach (is_array($vulnerability['threats'] ?? null) ? $vulnerability['threats'] : [] as $threat) {
            if (!is_array($threat) || ($threat['category'] ?? '') !== 'impact') {
                continue;
            }
            $text = self::text($threat['details'] ?? '', 2000);
            foreach ($text !== '' ? $expand($threat) : [] as $productId) {
                $details[$productId] ??= $text;
            }
        }
        $scores = [];
        foreach (is_array($vulnerability['scores'] ?? null) ? $vulnerability['scores'] : [] as $score) {
            $cvss = is_array($score) && is_array($score['cvss_v3'] ?? null)
                ? ($score['cvss_v3']['baseScore'] ?? null)
                : null;
            if (!is_int($cvss) && !is_float($cvss)) {
                continue;
            }
            foreach (self::textList($score['products'] ?? null, 255) as $productId) {
                $scores[$productId] = max($scores[$productId] ?? 0.0, min(10.0, max(0.0, (float) $cvss)));
            }
        }
        $statuses = [
            'fixed'               => VexRules::STATUS_FIXED,
            'first_fixed'         => VexRules::STATUS_FIXED,
            'known_affected'      => VexRules::STATUS_AFFECTED,
            'known_not_affected'  => VexRules::STATUS_NOT_AFFECTED,
            'under_investigation' => VexRules::STATUS_UNDER_INVESTIGATION,
        ];
        $productStatus = is_array($vulnerability['product_status'] ?? null) ? $vulnerability['product_status'] : [];
        $entries = [];
        foreach ($statuses as $list => $status) {
            foreach (self::textList($productStatus[$list] ?? null, 255) as $productId) {
                $product = $products[$productId] ?? null;
                if ($product === null) {
                    continue;
                }
                $key = $id . "\0" . $product['component'] . "\0" . $product['version'];
                $entries[$key] ??= [
                    'id'            => $id,
                    'components'    => $product['component'] !== '' ? [$product['component']] : [],
                    'cvss'          => $scores[$productId] ?? null,
                    'status'        => $status,
                    'justification' => $justifications[$productId] ?? '',
                    'detail'        => $details[$productId] ?? '',
                    'version'       => $product['version'],
                ];
            }
        }

        return array_values($entries);
    }

    /**
     * @return list<string> chaînes non vides d'une liste JSON
     */
    private static function textList(mixed $values, int $max): array
    {
        $out = [];
        foreach (is_array($values) ? $values : [] as $value) {
            $text = self::text($value, $max);
            if ($text !== '') {
                $out[] = $text;
            }
        }

        return $out;
    }

    /** Version d'un purl (pkg:type/namespace/name@version?qualifiers#subpath), vide sans version. */
    public static function purlVersion(string $purl): string
    {
        if (!str_starts_with($purl, 'pkg:')) {
            return '';
        }
        $path = substr($purl, 0, strcspn($purl, '?#'));
        $at = strrpos($path, '@');

        return $at === false ? '' : self::text(rawurldecode(substr($path, $at + 1)), 100);
    }

    // ------------------------------------------------------------------ CycloneDX en XML (#1443).

    /**
     * Nomenclature CycloneDX en XML, ramenée à la forme JSON (mêmes noms de champs) pour être lue
     * par cycloneDx(). Aucun DOCTYPE accepté (ni entité, ni DTD), aucun accès réseau.
     *
     * @return array<mixed>|string tableau au format JSON, ou code d'erreur
     */
    private static function cycloneDxXml(string $text): array|string
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $text) === 1) {
            return self::ERROR_INVALID;
        }
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadXML($text, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $dom->documentElement : null;
        if ($root === null || $dom->doctype !== null) {
            return self::ERROR_INVALID;
        }
        $namespace = (string) $root->namespaceURI;
        if ($root->localName !== 'bom' || preg_match(self::CYCLONEDX_XML_NAMESPACE, $namespace, $match) !== 1) {
            return self::ERROR_NOT_SBOM;
        }
        $data = [
            'bomFormat'   => 'CycloneDX',
            'specVersion' => $match[1],
        ];
        $metadata = self::xmlChild($root, 'metadata');
        $component = $metadata !== null ? self::xmlChild($metadata, 'component') : null;
        if ($metadata !== null) {
            $data['metadata'] = [];
            if ($component !== null) {
                $data['metadata']['component'] = self::xmlComponent($component);
            }
            $timestamp = self::xmlText($metadata, 'timestamp');
            if ($timestamp !== '') {
                $data['metadata']['timestamp'] = $timestamp;
            }
            $supplier = self::xmlChild($metadata, 'supplier');
            if ($supplier !== null) {
                $data['metadata']['supplier'] = ['name' => self::xmlText($supplier, 'name')];
            }
        }
        $components = self::xmlChild($root, 'components');
        $count = 0;
        if ($components !== null) {
            $data['components'] = self::xmlComponents($components, 0, $count);
            if ($count > self::MAX_COMPONENTS) {
                return self::ERROR_TOO_MANY;
            }
        }
        $vulnerabilities = self::xmlChild($root, 'vulnerabilities');
        if ($vulnerabilities !== null) {
            $data['vulnerabilities'] = [];
            foreach (self::xmlChildren($vulnerabilities, 'vulnerability') as $vulnerability) {
                if (count($data['vulnerabilities']) >= self::MAX_VULNERABILITIES) {
                    return self::ERROR_TOO_MANY;
                }
                $data['vulnerabilities'][] = self::xmlVulnerability($vulnerability);
            }
        }

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function xmlComponents(\DOMElement $parent, int $depth, int &$count): array
    {
        $out = [];
        foreach (self::xmlChildren($parent, 'component') as $component) {
            if (++$count > self::MAX_COMPONENTS) {
                return $out;
            }
            $item = self::xmlComponent($component);
            $nested = self::xmlChild($component, 'components');
            if ($nested !== null && $depth < self::MAX_DEPTH) {
                $item['components'] = self::xmlComponents($nested, $depth + 1, $count);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function xmlComponent(\DOMElement $component): array
    {
        $item = [
            'bom-ref'   => $component->getAttribute('bom-ref'),
            'type'      => $component->getAttribute('type'),
            'group'     => self::xmlText($component, 'group'),
            'name'      => self::xmlText($component, 'name'),
            'version'   => self::xmlText($component, 'version'),
            'purl'      => self::xmlText($component, 'purl'),
            'cpe'       => self::xmlText($component, 'cpe'),
            'publisher' => self::xmlText($component, 'publisher'),
        ];
        $supplier = self::xmlChild($component, 'supplier');
        if ($supplier !== null) {
            $item['supplier'] = ['name' => self::xmlText($supplier, 'name')];
        }
        $licenses = self::xmlChild($component, 'licenses');
        if ($licenses !== null) {
            $item['licenses'] = [];
            foreach ($licenses->childNodes as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                if ($node->localName === 'expression') {
                    $item['licenses'][] = ['expression' => trim($node->textContent)];
                } elseif ($node->localName === 'license') {
                    $item['licenses'][] = ['license' => [
                        'id' => self::xmlText($node, 'id'), 'name' => self::xmlText($node, 'name'),
                    ]];
                }
            }
            // Le champ vide d'une licence ne doit pas masquer l'autre (id ou nom).
            foreach ($item['licenses'] as &$entry) {
                if (isset($entry['license'])) {
                    $entry['license'] = array_filter($entry['license'], static fn (string $v): bool => $v !== '');
                }
            }
            unset($entry);
        }
        return $item;
    }

    /**
     * @return array<string, mixed>
     */
    private static function xmlVulnerability(\DOMElement $vulnerability): array
    {
        $item = ['id' => self::xmlText($vulnerability, 'id'), 'ratings' => [], 'affects' => []];
        $ratings = self::xmlChild($vulnerability, 'ratings');
        foreach ($ratings !== null ? self::xmlChildren($ratings, 'rating') : [] as $rating) {
            $score = self::xmlText($rating, 'score');
            if (is_numeric($score)) {
                $item['ratings'][] = ['score' => (float) $score];
            }
        }
        $analysis = self::xmlChild($vulnerability, 'analysis');
        if ($analysis !== null) {
            $item['analysis'] = [
                'state'         => self::xmlText($analysis, 'state'),
                'justification' => self::xmlText($analysis, 'justification'),
                'detail'        => self::xmlText($analysis, 'detail'),
            ];
        }
        $affects = self::xmlChild($vulnerability, 'affects');
        foreach ($affects !== null ? self::xmlChildren($affects, 'target') : [] as $target) {
            $item['affects'][] = ['ref' => self::xmlText($target, 'ref')];
        }

        return $item;
    }

    private static function xmlChild(\DOMElement $parent, string $name): ?\DOMElement
    {
        return self::xmlChildren($parent, $name)[0] ?? null;
    }

    /**
     * @return list<\DOMElement>
     */
    private static function xmlChildren(\DOMElement $parent, string $name): array
    {
        $out = [];
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->localName === $name) {
                $out[] = $node;
            }
        }

        return $out;
    }

    private static function xmlText(\DOMElement $parent, string $name): string
    {
        $child = self::xmlChild($parent, $name);

        return $child !== null ? trim($child->textContent) : '';
    }

    /** Identifiant de vulnérabilité valide (CVE en majuscules), vide sinon. */
    public static function vulnerabilityId(mixed $value): string
    {
        $id = self::text($value, 64);
        if (preg_match(self::VULNERABILITY_ID, $id) !== 1) {
            return '';
        }

        return str_starts_with(strtoupper($id), 'CVE-') ? strtoupper($id) : $id;
    }

    /** Texte sans balises ni caractères de contrôle, coupé à la longueur de la colonne. */
    public static function text(mixed $value, int $max): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags((string) $value)) ?? '';

        return mb_substr(trim($text), 0, $max);
    }
}
