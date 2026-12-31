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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

use DOMElement;

/**
 * Issue #2017 : vulnérabilités signalées par les scripts NSE de Nmap, lues dans la sortie XML (-oX).
 *
 * Format, d'après la documentation officielle de Nmap seulement :
 * - élément « script » (attributs id et output) d'un port ou de « hostscript », contenant des « table » et
 *   des « elem » avec un attribut « key » : https://nmap.org/book/nse-api.html (« Structured output ») et
 *   https://svn.nmap.org/nmap/docs/nmap.dtd ;
 * - scripts bâtis sur la bibliothèque « vulns » (catégorie « vuln » : ssl-poodle, smb-vuln-ms17-010...) : une
 *   table par vulnérabilité, avec title, state, ids et scores : https://nmap.org/nsedoc/lib/vulns.html, et
 *   son code publié https://svn.nmap.org/nmap/nselib/vulns.lua (make_output, STATE_MSG). La gravité
 *   (« Risk factor: HIGH ») n'est que dans le texte de l'attribut output, montré par la page de chaque script :
 *   https://nmap.org/nsedoc/scripts/smb-vuln-ms17-010.html ;
 * - script « vulners » : une table par logiciel, puis une table par entrée (id, cvss, type, is_exploit) :
 *   https://nmap.org/nsedoc/scripts/vulners.html et l'exemple « @xmloutput » de
 *   https://svn.nmap.org/nmap/scripts/vulners.nse.
 *
 * Tout autre script est ignoré. Nmap ne dit pas quels scripts ont été lancés sans rien trouver : un constat
 * absent d'une analyse suivante n'est donc jamais « corrigé » pour cette seule raison. Il l'est quand le script
 * écrit « NOT VULNERABLE » (option vulns.showall), quand vulners répond de nouveau sur le même port sans
 * citer cette CVE, ou par un contre-test (clé « cleared » du résultat).
 */
final class NmapScripts
{
    /** Début de l'identifiant de test d'un constat venu d'un script. */
    public const TEST_PREFIX = 'nse:';

    public const VULNERS = 'vulners';

    /** États de la bibliothèque « vulns » retenus => confiance. */
    private const STATES = [
        'VULNERABLE'               => PentestReports::CONFIDENCE_CONFIRMED,
        'VULNERABLE (DoS)'         => PentestReports::CONFIDENCE_CONFIRMED,
        'VULNERABLE (Exploitable)' => PentestReports::CONFIDENCE_CONFIRMED,
        'LIKELY VULNERABLE'        => PentestReports::CONFIDENCE_MEDIUM,
    ];

    private const NOT_VULNERABLE = 'NOT VULNERABLE';

    /** Réponse de vulners complète : sans score minimal demandé (vulners.mincvss). */
    private readonly bool $vulnersComplete;

    /** @param string $arguments ligne de commande de l'analyse (attribut args) */
    public function __construct(string $arguments)
    {
        $this->vulnersComplete = !str_contains($arguments, 'mincvss');
    }

    /**
     * Ajoute à $out les constats des scripts d'un port ou de l'hôte.
     *
     * @param array{host: string, hostname: string, port: string} $target
     * @param array<string, mixed>                                $out
     * @param array<string, int>                                  $index
     */
    public function read(DOMElement $parent, array $target, array &$out, array &$index): void
    {
        foreach (XmlReport::children($parent, 'script') as $script) {
            $name = ScannerReports::text($script->getAttribute('id'), 64);
            if ($name === '') {
                continue;
            }
            foreach (XmlReport::children($script, 'table') as $table) {
                if ($name === self::VULNERS) {
                    $this->vulners($table, $target, $out, $index);
                } elseif (self::elem($table, 'title') !== '' && self::elem($table, 'state') !== '') {
                    self::vulnerability($table, $name, $script->getAttribute('output'), $target, $out, $index);
                }
            }
        }
    }

    /**
     * Une vulnérabilité de la bibliothèque « vulns ».
     *
     * @param array{host: string, hostname: string, port: string} $target
     * @param array<string, mixed>                                $out
     * @param array<string, int>                                  $index
     */
    private static function vulnerability(
        DOMElement $table,
        string $script,
        string $output,
        array $target,
        array &$out,
        array &$index
    ): void {
        $title = self::elem($table, 'title');
        $state = self::elem($table, 'state');
        $key = $table->getAttribute('key');
        $testId = self::testId($script, $key !== '' ? $key : $title);
        if (!isset(self::STATES[$state])) {
            $out['skipped']++;
            if ($state === self::NOT_VULNERABLE) {
                $out['cleared'][] = ['host' => $target['host'], 'port' => $target['port'], 'test_id' => $testId];
            }

            return;
        }
        // Identifiants « CVE:CVE-2014-3566 », « BID:70574 »...
        $ids = [$key];
        $list = self::table($table, 'ids');
        foreach ($list === null ? [] : XmlReport::children($list, 'elem') as $id) {
            $ids[] = (string) preg_replace('/^CVE:/i', '', trim($id->textContent));
        }
        $score = ScannerReports::resolveScore(self::scores($table), self::riskFactor($output, $title));
        PentestReports::add($out, $index, $target + [
            'test_id'      => $testId,
            'name'         => $title,
            'family'       => $script,
            'severity'     => $score['score'],
            'score_source' => $score['source'],
            'cves'         => ScannerReports::cves($ids),
            'confidence'   => self::STATES[$state],
        ], NmapReport::SCANNER);
    }

    /**
     * CVE données par vulners pour un logiciel. Les codes d'exploitation et les autres bulletins de sa
     * réponse ne sont pas des vulnérabilités de plus : ils sont passés.
     *
     * @param array{host: string, hostname: string, port: string} $target
     * @param array<string, mixed>                                $out
     * @param array<string, int>                                  $index
     */
    private function vulners(DOMElement $table, array $target, array &$out, array &$index): void
    {
        $software = ScannerReports::text($table->getAttribute('key'), 200);
        if ($this->vulnersComplete) {
            $out['cleared'][] = [
                'host' => $target['host'], 'port' => $target['port'], 'test_id' => self::testId(self::VULNERS, ''),
            ];
        }
        foreach (XmlReport::children($table, 'table') as $entry) {
            $cve = ScannerReports::cves([self::elem($entry, 'id')])[0] ?? '';
            if ($cve === '' || self::elem($entry, 'is_exploit') === 'true') {
                $out['skipped']++;
                continue;
            }
            // Version de CVSS non précisée par le script : score donné par l'outil.
            $score = ScannerReports::resolveScore(['' => ScannerReports::score(self::elem($entry, 'cvss'))]);
            PentestReports::add($out, $index, $target + [
                'test_id'      => self::testId(self::VULNERS, $cve),
                'name'         => $software === '' ? $cve : $cve . ' (' . $software . ')',
                'family'       => self::VULNERS,
                'severity'     => $score['score'],
                'score_source' => $score['source'],
                'cves'         => [$cve],
            ], NmapReport::SCANNER);
        }
    }

    private static function testId(string $script, string $id): string
    {
        return ScannerReports::text(self::TEST_PREFIX . $script . ':' . $id, 128);
    }

    /**
     * Scores de la table « scores » (« CVSSv3 », « CVSSv2 », « CVSS »), par origine.
     *
     * @return array<string, float|null>
     */
    private static function scores(DOMElement $table): array
    {
        $found = [];
        $scores = self::table($table, 'scores');
        foreach ($scores === null ? [] : XmlReport::children($scores, 'elem') as $elem) {
            $type = strtoupper($elem->getAttribute('key'));
            $source = match (true) {
                str_starts_with($type, 'CVSSV3') => ScannerReports::SCORE_CVSS3,
                str_starts_with($type, 'CVSSV2') => ScannerReports::SCORE_CVSS2,
                $type === 'CVSS'                 => '',
                default                          => null,
            };
            if ($source !== null) {
                $found[$source] ??= ScannerReports::score($elem->textContent);
            }
        }
        $ordered = [];
        foreach ([ScannerReports::SCORE_CVSS3, ScannerReports::SCORE_CVSS2, ''] as $source) {
            if (isset($found[$source])) {
                $ordered[$source] = $found[$source];
            }
        }

        return $ordered;
    }

    /**
     * Niveau de la ligne « Risk factor: HIGH » qui suit le titre de la vulnérabilité, null si absente.
     */
    private static function riskFactor(string $output, string $title): ?string
    {
        $lines = array_map(static fn (string $line): string => ScannerReports::text($line), explode("\n", $output));
        $position = array_search($title, $lines, true);
        if ($position === false) {
            return null;
        }
        $states = 0;
        foreach (array_slice($lines, $position + 1) as $line) {
            // Deuxième « State: » : vulnérabilité suivante.
            if (str_starts_with($line, 'State: ') && ++$states > 1) {
                return null;
            }
            if (preg_match('/^Risk factor: ([A-Za-z]+)/', $line, $match) === 1) {
                return PentestReports::levelFromWord($match[1]);
            }
        }

        return null;
    }

    private static function elem(DOMElement $table, string $key): string
    {
        foreach (XmlReport::children($table, 'elem') as $elem) {
            if ($elem->getAttribute('key') === $key) {
                return ScannerReports::text($elem->textContent);
            }
        }

        return '';
    }

    private static function table(DOMElement $parent, string $key): ?DOMElement
    {
        foreach (XmlReport::children($parent, 'table') as $table) {
            if ($table->getAttribute('key') === $key) {
                return $table;
            }
        }

        return null;
    }
}
