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

namespace GlpiPlugin\Grcmanager\Services\SupplierPosture;

use GlpiPlugin\Grcmanager\Services\MailDomain\MailDomainRules;

/**
 * Issue #875 : règles pures de la posture externe passive d'un fournisseur. Aucun appel réseau ici,
 * aucune dépendance à GLPI : les libellés sont donnés par la classe SupplierPosture.
 *
 * Sources officielles des contrôles :
 * - SPF : RFC 7208 (https://www.rfc-editor.org/rfc/rfc7208), lu par MailDomainRules::spf() (#855) ;
 * - DMARC : RFC 7489 (https://www.rfc-editor.org/rfc/rfc7489), lu par MailDomainRules::dmarc() ;
 * - CAA : RFC 8659 (https://www.rfc-editor.org/rfc/rfc8659) ;
 * - TLS : RFC 8996 (https://www.rfc-editor.org/rfc/rfc8996) retire TLS 1.0 et TLS 1.1 ;
 * - RDAP : RFC 9083 (https://www.rfc-editor.org/rfc/rfc9083), événement « expiration » de la
 *   section 4.5 ; annuaire des serveurs RDAP de l'IANA : RFC 9224
 *   (https://www.rfc-editor.org/rfc/rfc9224), fichier https://data.iana.org/rdap/dns.json.
 */
final class SupplierPostureRules
{
    public const SEVERITY_DANGER = MailDomainRules::SEVERITY_DANGER;
    public const SEVERITY_WARNING = MailDomainRules::SEVERITY_WARNING;
    public const SEVERITY_INFO = MailDomainRules::SEVERITY_INFO;

    /** Alerte avant l'échéance du domaine ou du certificat (jours). */
    public const ALERT_DAYS = 30;

    /** Protocoles retirés (RFC 8996) ou cassés. */
    public const OLD_PROTOCOLS = ['SSLv2', 'SSLv3', 'TLSv1', 'TLSv1.0', 'TLSv1.1'];

    /** Écarts possibles et leur gravité, dans l'ordre d'affichage. */
    public const FINDINGS = [
        'unresolved'            => self::SEVERITY_DANGER,
        'spf_missing'           => self::SEVERITY_DANGER,
        'spf_multiple'          => self::SEVERITY_DANGER,
        'spf_pass_all'          => self::SEVERITY_DANGER,
        'spf_neutral'           => self::SEVERITY_WARNING,
        'spf_softfail'          => self::SEVERITY_INFO,
        'dmarc_missing'         => self::SEVERITY_DANGER,
        'dmarc_invalid'         => self::SEVERITY_DANGER,
        'dmarc_none'            => self::SEVERITY_WARNING,
        'tls_untrusted'         => self::SEVERITY_DANGER,
        'tls_expired'           => self::SEVERITY_DANGER,
        'tls_old_protocol'      => self::SEVERITY_DANGER,
        'tls_expiring'          => self::SEVERITY_WARNING,
        'tls_unreachable'       => self::SEVERITY_WARNING,
        'tls_internal'          => self::SEVERITY_INFO,
        'domain_expired'        => self::SEVERITY_DANGER,
        'domain_expiring'       => self::SEVERITY_WARNING,
        'domain_expiry_unknown' => self::SEVERITY_INFO,
        'caa_missing'           => self::SEVERITY_INFO,
    ];

    /**
     * Résultat enregistré d'une lecture : seulement des informations publiques.
     *
     * @param array{resolved: bool, mx: list<string>, txt: list<string>, dmarc: list<string>,
     *     caa: list<string>} $dns
     * @param array<string, mixed> $tls  PostureProbe::tls()
     * @param array<string, mixed> $rdap PostureProbe::rdap()
     * @return array<string, mixed>
     */
    public static function analyse(array $dns, array $tls, array $rdap): array
    {
        if (!$dns['resolved']) {
            return ['resolved' => false];
        }

        return [
            'resolved' => true,
            'mx'       => array_slice(array_values(array_map('strval', $dns['mx'])), 0, 10),
            'spf'      => MailDomainRules::spf($dns['txt']),
            'dmarc'    => MailDomainRules::dmarc($dns['dmarc']),
            'caa'      => array_slice(array_values(array_map('strval', $dns['caa'])), 0, 10),
            'tls'      => [
                'status'   => (string) ($tls['status'] ?? 'unreachable'),
                'host'     => mb_substr((string) ($tls['host'] ?? ''), 0, 253),
                'trusted'  => (bool) ($tls['trusted'] ?? false),
                'issuer'   => mb_substr((string) ($tls['issuer'] ?? ''), 0, 255),
                'expires'  => MailDomainRules::normalizeDate(substr((string) ($tls['expires'] ?? ''), 0, 10)),
                'protocol' => mb_substr((string) ($tls['protocol'] ?? ''), 0, 16),
            ],
            'rdap'     => [
                'status'  => (string) ($rdap['status'] ?? 'unavailable'),
                'expires' => MailDomainRules::normalizeDate(substr((string) ($rdap['expires'] ?? ''), 0, 10)),
            ],
        ];
    }

    /**
     * Écarts d'un résultat enregistré (null : jamais lu, aucun écart).
     *
     * @param array<string, mixed>|null $result
     * @return list<array{code: string, severity: string}>
     */
    public static function findings(?array $result, string $today): array
    {
        if ($result === null) {
            return [];
        }
        if (empty($result['resolved'])) {
            return [self::finding('unresolved')];
        }
        $codes = [];
        $spf = is_array($result['spf'] ?? null) ? $result['spf'] : [];
        $codes[] = match (true) {
            ($spf['status'] ?? '') === 'missing'  => 'spf_missing',
            ($spf['status'] ?? '') === 'multiple' => 'spf_multiple',
            ($spf['all'] ?? '') === '+all'        => 'spf_pass_all',
            in_array($spf['all'] ?? '', ['?all', 'none'], true) => 'spf_neutral',
            ($spf['all'] ?? '') === '~all'        => 'spf_softfail',
            default                               => '',
        };
        $dmarc = is_array($result['dmarc'] ?? null) ? $result['dmarc'] : [];
        $codes[] = match (true) {
            ($dmarc['status'] ?? '') === 'missing' => 'dmarc_missing',
            ($dmarc['status'] ?? '') !== 'ok'      => 'dmarc_invalid',
            ($dmarc['policy'] ?? '') === 'none'    => 'dmarc_none',
            default                                => '',
        };
        $tls = is_array($result['tls'] ?? null) ? $result['tls'] : [];
        $status = (string) ($tls['status'] ?? '');
        if ($status === 'ok') {
            $codes[] = empty($tls['trusted']) ? 'tls_untrusted' : '';
            $codes[] = match (self::expiry(is_string($tls['expires'] ?? null) ? $tls['expires'] : null, $today)) {
                MailDomainRules::EXPIRY_EXPIRED => 'tls_expired',
                MailDomainRules::EXPIRY_SOON    => 'tls_expiring',
                default                         => '',
            };
            $codes[] = in_array((string) ($tls['protocol'] ?? ''), self::OLD_PROTOCOLS, true) ? 'tls_old_protocol' : '';
        } else {
            $codes[] = match ($status) {
                'unreachable' => 'tls_unreachable',
                'internal'    => 'tls_internal',
                default       => '',
            };
        }
        $rdap = is_array($result['rdap'] ?? null) ? $result['rdap'] : [];
        $codes[] = match (self::expiry(is_string($rdap['expires'] ?? null) ? $rdap['expires'] : null, $today)) {
            MailDomainRules::EXPIRY_EXPIRED => 'domain_expired',
            MailDomainRules::EXPIRY_SOON    => 'domain_expiring',
            MailDomainRules::EXPIRY_OK      => '',
            default                         => 'domain_expiry_unknown',
        };
        $codes[] = empty($result['caa']) ? 'caa_missing' : '';

        $findings = [];
        foreach (array_keys(self::FINDINGS) as $code) {
            if (in_array($code, $codes, true)) {
                $findings[] = self::finding($code);
            }
        }

        return $findings;
    }

    /**
     * Gravité la plus forte, « success » sans écart.
     *
     * @param list<array{code: string, severity: string}> $findings
     */
    public static function worst(array $findings): string
    {
        return MailDomainRules::worst($findings);
    }

    /**
     * Statut d'une échéance (none, ok, soon, expired).
     */
    public static function expiry(?string $date, string $today): string
    {
        return MailDomainRules::expiry($date, $today, self::ALERT_DAYS)['status'];
    }

    /**
     * Nom de domaine saisi, ou tiré d'une adresse de site web ou d'une adresse e-mail (fiche
     * Fournisseur de GLPI) ; « www. » retiré. Null s'il n'en sort pas un nom de domaine valide.
     */
    public static function domainFrom(string $value): ?string
    {
        $value = strtolower(trim($value));
        if (str_contains($value, '@')) {
            $value = substr($value, (int) strrpos($value, '@') + 1);
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#', $value) === 1) {
            $value = (string) parse_url($value, PHP_URL_HOST);
        }
        $value = (string) preg_replace('#[/:?\#].*$#', '', $value);
        if (str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        return MailDomainRules::normalizeDomain($value);
    }

    /**
     * Adresse de base du serveur RDAP d'un domaine dans l'annuaire de l'IANA (RFC 9224, section 4 :
     * « services » = liste de [extensions, adresses] ; l'extension la plus longue l'emporte ; une
     * adresse https est préférée). Null si l'extension n'a pas de serveur RDAP.
     *
     * @param array<string, mixed> $bootstrap
     */
    public static function rdapBaseUrl(array $bootstrap, string $domain): ?string
    {
        $labels = explode('.', strtolower(trim($domain, '.')));
        $best = null;
        $bestLength = 0;
        foreach (is_array($bootstrap['services'] ?? null) ? $bootstrap['services'] : [] as $service) {
            if (!is_array($service) || !is_array($service[0] ?? null) || !is_array($service[1] ?? null)) {
                continue;
            }
            foreach ($service[0] as $suffix) {
                $suffix = strtolower(trim((string) $suffix, '.'));
                $length = substr_count($suffix, '.') + 1;
                if (
                    $suffix !== ''
                    && $length > $bestLength
                    && $length < count($labels)
                    && implode('.', array_slice($labels, -$length)) === $suffix
                ) {
                    $urls = array_values(array_filter(
                        array_map('strval', $service[1]),
                        static fn (string $url): bool => str_starts_with(strtolower($url), 'https://')
                    ));
                    if ($urls !== []) {
                        $best = $urls[0];
                        $bestLength = $length;
                    }
                }
            }
        }

        return $best === null ? null : rtrim($best, '/') . '/';
    }

    /**
     * Date d'expiration d'une réponse RDAP « domain » (RFC 9083, section 4.5 : événement dont
     * eventAction vaut « expiration »), au format AAAA-MM-JJ, ou null.
     *
     * @param array<string, mixed> $response
     */
    public static function rdapExpiration(array $response): ?string
    {
        foreach (is_array($response['events'] ?? null) ? $response['events'] : [] as $event) {
            if (
                is_array($event)
                && strtolower((string) ($event['eventAction'] ?? '')) === 'expiration'
                && is_string($event['eventDate'] ?? null)
            ) {
                return MailDomainRules::normalizeDate(substr($event['eventDate'], 0, 10));
            }
        }

        return null;
    }

    /**
     * Nom de l'émetteur d'un certificat analysé par openssl_x509_parse() : organisation, sinon nom
     * commun.
     *
     * @param array<string, mixed> $certificate
     */
    public static function issuer(array $certificate): string
    {
        $issuer = is_array($certificate['issuer'] ?? null) ? $certificate['issuer'] : [];
        foreach (['O', 'CN'] as $key) {
            $value = $issuer[$key] ?? '';
            if (is_array($value)) {
                $value = (string) reset($value);
            }
            if (trim((string) $value) !== '') {
                return mb_substr(trim((string) $value), 0, 255);
            }
        }

        return '';
    }

    /**
     * @return array{code: string, severity: string}
     */
    private static function finding(string $code): array
    {
        return ['code' => $code, 'severity' => self::FINDINGS[$code]];
    }
}
