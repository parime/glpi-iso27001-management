<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Services\Mcp;

/**
 * Issue #1433 : ressources MCP en lecture seule, adossées aux outils (même contenu, mêmes droits,
 * mêmes entités) pour les clients qui lisent les ressources plutôt que d'appeler des outils.
 *
 * Établi d'après https://modelcontextprotocol.io/specification/2026-07-28/server/resources :
 * - schéma d'URI propre « grcmanager:// », conforme au RFC 3986 (« Custom URI schemes MUST be in
 *   accordance with RFC3986 ») ;
 * - modèles d'URI au sens du RFC 6570 (niveau 1 : une variable {id}) ;
 * - contenu texte en application/json (TextResourceContents : uri, mimeType, text) ;
 * - une ressource n'est listée que si l'outil qui la sert est visible de l'appelant (domaine exposé
 *   et droits) ; une ressource inconnue, invisible ou introuvable renvoie null (le serveur répond
 *   « Resource not found ») : « Servers MUST NOT return an empty contents array for a
 *   non-existent resource ».
 *
 * Une liste n'en renvoie que la première page (50 fiches au plus) : la suite se lit avec l'outil
 * correspondant et son curseur.
 */
final class McpToolResources implements McpResourceProvider
{
    public const SCHEME = 'grcmanager://';
    public const MIME = 'application/json';
    private const MAX_URI = 200;

    /**
     * Ressources fixes : URI => [outil, arguments, nom, titre, description].
     *
     * @var array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string, 4: string}>
     */
    private const FIXED = [
        'grcmanager://audits/programme' => [
            'grc_audit_programme', [], 'audit-programme', 'Audit programme',
            'Multi-year internal audit programme of the current certification cycle.',
        ],
        'grcmanager://audits/open-findings' => [
            'grc_list_findings', ['open' => true, 'limit' => 50], 'open-findings', 'Open audit findings',
            'Findings whose corrective action is not carried out yet (first 50, newest first).',
        ],
        'grcmanager://suppliers' => [
            'grc_list_suppliers', ['limit' => 50], 'suppliers', 'Followed suppliers',
            'Suppliers of the supplier risk register with criticality, assessment and review date (first 50).',
        ],
        'grcmanager://continuity/business-impact' => [
            'grc_list_business_processes', ['limit' => 50], 'business-impact', 'Business impact analyses',
            'Business processes with their MTPD, RTO, RPO and last recovery test (first 50).',
        ],
        'grcmanager://continuity/plans' => [
            'grc_list_continuity_plans', ['limit' => 50], 'continuity-plans', 'Continuity plans',
            'Continuity and recovery plans with approval, review, last test and gaps (first 50).',
        ],
    ];

    /**
     * Modèles : modèle d'URI => [outil, nom, titre, description].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    private const TEMPLATES = [
        'grcmanager://audits/{id}' => [
            'grc_get_audit', 'audit', 'Audit', 'One audit with its findings and corrective actions.',
        ],
        'grcmanager://suppliers/{id}' => [
            'grc_get_supplier', 'supplier', 'Supplier',
            'Security follow-up of one supplier (GLPI supplier id): risks, assessments, external posture.',
        ],
        'grcmanager://continuity/business-impact/{id}' => [
            'grc_get_business_process', 'business-process', 'Business impact analysis',
            'Business impact analysis of one business process with its recovery tests.',
        ],
        'grcmanager://continuity/plans/{id}' => [
            'grc_get_continuity_plan', 'continuity-plan', 'Continuity plan',
            'One continuity or recovery plan with its tests and exercises.',
        ],
    ];

    /** @var list<string>|null */
    private ?array $available = null;

    public function __construct(private readonly McpToolProvider $tools)
    {
    }

    public function resources(): array
    {
        $resources = [];
        foreach (self::FIXED as $uri => [$tool, , $name, $title, $description]) {
            if ($this->available($tool)) {
                $resources[] = [
                    'uri'         => $uri,
                    'name'        => $name,
                    'title'       => $title,
                    'description' => $description,
                    'mimeType'    => self::MIME,
                ];
            }
        }

        return $resources;
    }

    public function resourceTemplates(): array
    {
        $templates = [];
        foreach (self::TEMPLATES as $uriTemplate => [$tool, $name, $title, $description]) {
            if ($this->available($tool)) {
                $templates[] = [
                    'uriTemplate' => $uriTemplate,
                    'name'        => $name,
                    'title'       => $title,
                    'description' => $description,
                    'mimeType'    => self::MIME,
                ];
            }
        }

        return $templates;
    }

    public function read(string $uri): ?array
    {
        [$tool, $arguments] = self::resolve($uri) ?? ['', []];
        if ($tool === '' || !$this->available($tool)) {
            return null;
        }
        try {
            $result = $this->tools->call($tool, $arguments);
        } catch (McpToolError) {
            return null;
        }

        return [
            'contents' => [[
                'uri'      => $uri,
                'mimeType' => self::MIME,
                'text'     => (string) json_encode($result->data, McpProtocol::JSON_FLAGS),
            ]],
            'count'    => $result->count,
        ];
    }

    /**
     * Outil et arguments qui servent une URI, ou null si l'URI ne correspond à aucune ressource.
     * Comparaison exacte (aucune normalisation : casse, encodage, barre finale refusés).
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    public static function resolve(string $uri): ?array
    {
        if (strlen($uri) > self::MAX_URI || !str_starts_with($uri, self::SCHEME)) {
            return null;
        }
        if (isset(self::FIXED[$uri])) {
            return [self::FIXED[$uri][0], self::FIXED[$uri][1]];
        }
        foreach (self::TEMPLATES as $template => [$tool]) {
            $pattern = '#^' . str_replace('\{id\}', '([1-9][0-9]{0,9})', preg_quote($template, '#')) . '$#D';
            if (preg_match($pattern, $uri, $match) === 1 && (int) $match[1] <= 2147483647) {
                return [$tool, ['id' => (int) $match[1]]];
            }
        }

        return null;
    }

    private function available(string $tool): bool
    {
        $this->available ??= array_values(array_map(
            static fn (array $definition): string => (string) $definition['name'],
            $this->tools->tools()
        ));

        return in_array($tool, $this->available, true);
    }
}
