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

namespace GlpiPlugin\Grcmanager\Services\Compliance;

/**
 * Issue #933 : choix du lecteur d'un fichier de résultats de conformité de configuration d'après son
 * contenu, jamais d'après son nom : XML (XCCDF ou ARF : OpenSCAP et autres outils SCAP) ou Lynis
 * (rapport lynis-report.dat ou journal lynis.log). Sans dépendance à GLPI.
 */
final class ConfigScanParser
{
    /** Fichier d'un format non reconnu. */
    public const ERROR_FORMAT = 'format';

    public const SOURCE_XCCDF = 'xccdf';
    public const SOURCE_LYNIS = 'lynis';

    /** Extensions acceptées à l'envoi et dans le dossier surveillé. */
    public const EXTENSIONS = ['xml', 'dat', 'log'];

    /** Début du fichier examiné pour reconnaître le format. */
    private const HEAD_BYTES = 4096;

    /** Taille maximale d'un fichier, tous formats confondus. */
    public static function maxBytes(): int
    {
        return max(XccdfParser::MAX_BYTES, LynisParser::MAX_BYTES);
    }

    /**
     * Format reconnu au début du contenu : source (xccdf, lynis) ou ''.
     */
    public static function detect(string $head): string
    {
        $trimmed = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);
        if (str_starts_with($trimmed, '<')) {
            return self::SOURCE_XCCDF;
        }

        return LynisParser::detect($head) !== '' ? self::SOURCE_LYNIS : '';
    }

    /**
     * Lit un fichier de résultats. Chaque résultat porte sa source (« source »).
     *
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    public static function parseFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['error' => XccdfParser::ERROR_UNREADABLE, 'reports' => [], 'truncated' => false];
        }
        $handle = fopen($path, 'rb');
        $head = $handle === false ? '' : (string) fread($handle, self::HEAD_BYTES);
        if ($handle !== false) {
            fclose($handle);
        }
        if ($head === '') {
            return ['error' => XccdfParser::ERROR_UNREADABLE, 'reports' => [], 'truncated' => false];
        }

        return match (self::detect($head)) {
            self::SOURCE_XCCDF => self::withSource(XccdfParser::parseFile($path), self::SOURCE_XCCDF),
            self::SOURCE_LYNIS => self::withSource(LynisParser::parseFile($path), self::SOURCE_LYNIS),
            default            => ['error' => self::ERROR_FORMAT, 'reports' => [], 'truncated' => false],
        };
    }

    /**
     * Extension acceptée (en minuscules), d'après un nom de fichier.
     */
    public static function acceptedName(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * @param array{error: string, reports: list<array<string, mixed>>, truncated: bool} $result
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    private static function withSource(array $result, string $source): array
    {
        foreach ($result['reports'] as &$report) {
            $report['source'] = $source;
        }
        unset($report);

        return $result;
    }
}
