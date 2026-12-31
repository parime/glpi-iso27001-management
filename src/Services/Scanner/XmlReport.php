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
use DOMNode;
use XMLReader;

/**
 * Issue #841 : lecture sûre d'un rapport XML, commune aux lecteurs Nessus et Qualys. Lecture en flux
 * (XMLReader), sans réseau (LIBXML_NONET), sans chargement de DTD, sans valeurs par défaut des
 * attributs ni substitution d'entités ; chaque élément utile est déplié seul.
 */
final class XmlReport
{
    /**
     * Ouvre un fichier et confie le lecteur à $read, qui rend le résultat normalisé.
     *
     * @param callable(XMLReader): array<string, mixed> $read
     * @return array<string, mixed>
     */
    public static function parseFile(string $path, callable $read): array
    {
        $reader = new XMLReader();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!@$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
                return ScannerReports::failure(ScannerReports::ERROR_UNREADABLE);
            }
            self::secure($reader);
            $result = $read($reader);
            $reader->close();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $result;
    }

    /**
     * Issue #2017 : vrai si le fichier n'est pas un document XML entier (copie interrompue). Lu en flux,
     * avec les mêmes refus que les lecteurs ; un rapport lu en partie ne doit pas passer pour complet.
     */
    public static function isBroken(string $path): bool
    {
        $reader = new XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
                return true;
            }
            self::secure($reader);
            while (@$reader->read()) {
                continue;
            }
            $reader->close();
            foreach (libxml_get_errors() as $error) {
                if ($error->level === LIBXML_ERR_FATAL) {
                    return true;
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return false;
    }

    /**
     * Lit un contenu XML en mémoire (tests), avec les mêmes refus que le fichier.
     *
     * @param callable(XMLReader): array<string, mixed> $read
     * @return array<string, mixed>
     */
    public static function parseString(string $xml, callable $read): array
    {
        if ($xml === '') {
            return ScannerReports::failure(ScannerReports::ERROR_UNREADABLE);
        }
        if (ScannerReports::refusedDoctype(substr($xml, 0, ScannerReports::HEAD_BYTES))) {
            return ScannerReports::failure(ScannerReports::ERROR_DOCTYPE);
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $reader = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
            if (!$reader instanceof XMLReader) {
                return ScannerReports::failure(ScannerReports::ERROR_INVALID);
            }
            self::secure($reader);
            $result = $read($reader);
            $reader->close();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $result;
    }

    private static function secure(XMLReader $reader): void
    {
        $reader->setParserProperty(XMLReader::LOADDTD, false);
        $reader->setParserProperty(XMLReader::DEFAULTATTRS, false);
        $reader->setParserProperty(XMLReader::VALIDATE, false);
        $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);
    }

    /**
     * Élément courant déplié, null si impossible.
     */
    public static function expand(XMLReader $reader): ?DOMElement
    {
        $node = @$reader->expand();

        return $node instanceof DOMElement ? $node : null;
    }

    public static function child(DOMNode $node, string $name): ?DOMElement
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @return list<DOMElement>
     */
    public static function children(DOMNode $node, string $name): array
    {
        $found = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                $found[] = $child;
            }
        }

        return $found;
    }

    public static function childText(DOMNode $node, string $name): string
    {
        $child = self::child($node, $name);

        return $child === null ? '' : (string) $child->textContent;
    }

    /**
     * Texte d'un élément atteint par un chemin de noms (« CVSS3_SCORE/CVSS3_BASE »).
     */
    public static function pathText(DOMNode $node, string $path): string
    {
        foreach (explode('/', $path) as $name) {
            $next = self::child($node, $name);
            if ($next === null) {
                return '';
            }
            $node = $next;
        }

        return (string) $node->textContent;
    }
}
