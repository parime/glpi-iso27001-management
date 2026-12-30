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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

/**
 * Issue #1254 : pilote d'un outil de supervision réseau (NMS) pour le module « Supervision (NMS) ».
 *
 * Le calcul GRC (rapprochement avec les actifs GLPI, couverture, comparaison au RTO des processus,
 * incidents et tickets sur clic, indicateurs de risque, preuves des mesures) ne dépend pas de l'outil :
 * seul le pilote lit l'outil et met ses réponses au format des lignes stockées
 * (tables glpi_plugin_grcmanager_zabbix*, dont le nom est gardé pour éviter une migration).
 *
 * Règles communes à tous les pilotes :
 * - lecture SEULE : liste fermée d'appels de lecture, aucune création, modification, suppression ni
 *   acquittement envoyés à l'outil ;
 * - secret (jeton, clé d'API) jamais dans l'adresse, un message d'erreur ni un journal ;
 * - appels par Http::send() (proxy de GLPI, adresses internes seulement si l'administrateur les a
 *   autorisées, TLS vérifié) ;
 * - codes d'erreur communs (constantes ERROR_* de ZabbixClient, messages dans
 *   ZabbixMonitoring::errorMessage()).
 *
 * Issue #1281 : code (facultatif) = code du problème qui revient sur un même hôte (OpManager :
 * alarmcode) ; alarms_total (facultatif) = nombre d'alarmes lues avant la troncature à la limite du
 * pilote (0 si rien n'a été tronqué).
 *
 * Issue #945 : availability (facultatif) = disponibilité de chaque hôte mesurée par l'outil sur la
 * période (AvailabilityRules::normalizeRow() : hostid, rate en %, method icmp, agent ou tool, seconds
 * mesurées, estimated_seconds), fournie seulement par un pilote qui déclare
 * CAPABILITY_HOST_AVAILABILITY ; availability_error (facultatif) = code d'erreur de cette mesure,
 * qui n'empêche pas la lecture du reste. Sans mesure, la disponibilité d'un actif est déduite des
 * problèmes de gravité haute, et l'interface le dit.
 *
 * Issue #1969 : pending (facultatif) = hôte connu de l'outil mais pas encore contrôlé ; maintenance
 * (facultatif, hôte et problème) = maintenance en cours dans l'outil ; maintenance_from et
 * maintenance_until (facultatifs) = période de la maintenance en cours, ou de la prochaine. Rien de
 * tout cela n'est fourni par les autres pilotes : absent = non.
 *
 * @phpstan-type HostRow array{hostid: string, host: string, name: string, monitored: bool,
 *     ips: list<string>, dns: list<string>, availability: list<int>, serial: string,
 *     pending?: bool, maintenance?: bool, maintenance_from?: ?int, maintenance_until?: ?int}
 * @phpstan-type ProblemRow array{eventid: string, hostid: string, name: string, severity: int, clock: int,
 *     r_clock: ?int, is_open: bool, acknowledged: bool, capacity: string, code?: string,
 *     maintenance?: bool}
 * @phpstan-type ServiceRow array{slaid: string, sla_name: string, slo: ?float, serviceid: string,
 *     service_name: string, sli: ?float, sli_previous: ?float, downtime: int, period_from: ?int,
 *     period_to: ?int}
 * @phpstan-type AvailabilityRow array{hostid: string, rate: float, method: string, seconds: int,
 *     estimated_seconds: int}
 * @phpstan-type FetchResult array{version: string, hosts: list<HostRow>, problems: list<ProblemRow>,
 *     services: list<ServiceRow>, sla_supported: bool, truncated: bool, complete: bool, error: string,
 *     alarms_total?: int, availability?: list<AvailabilityRow>, availability_error?: string}
 */
interface MonitoringDriver
{
    /** Disponibilité des services mesurée par l'outil (SLA). */
    public const CAPABILITY_SLA = 'sla';
    /** Acquittement des problèmes lu dans l'outil. */
    public const CAPABILITY_ACKNOWLEDGEMENT = 'acknowledgement';
    /** Numéro de série des hôtes (rapprochement par le numéro de série). */
    public const CAPABILITY_SERIAL = 'serial';
    /** Heure de retour à la normale des problèmes résolus. */
    public const CAPABILITY_RECOVERY = 'recovery';
    /**
     * Issue #945 : disponibilité de chaque hôte mesurée par l'outil (Zabbix : ping ICMP ou de
     * l'agent ; un autre outil : son propre pourcentage, méthode « tool »), clé « availability » de
     * fetch(). Absente ou fausse : disponibilité déduite des problèmes de gravité haute.
     */
    public const CAPABILITY_HOST_AVAILABILITY = 'host_availability';

    /** Clé de l'outil (colonne « source » des lignes stockées) : zabbix, opmanager, librenms, prtg, centreon. */
    public function source(): string;

    /**
     * Essai de la connexion : rien n'est lu au-delà du nécessaire ni enregistré.
     *
     * @return array{version: string, error: string}
     */
    public function test(): array;

    /**
     * Lecture complète, déjà mise au format des lignes stockées. complete = false en cas d'erreur :
     * rien n'est alors remplacé par l'appelant.
     *
     * @return FetchResult
     */
    public function fetch(int $periodDays, int $now): array;

    /**
     * Ce que l'outil fournit (constantes CAPABILITY_*) : ce qui manque est masqué à l'écran ou
     * signalé. Une capacité absente du tableau vaut false.
     *
     * @return array<string, bool>
     */
    public function capabilities(): array;
}
