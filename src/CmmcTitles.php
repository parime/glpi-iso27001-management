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

namespace GlpiPlugin\Grcmanager;

/**
 * Issue #1885 : objet de chaque exigence CMMC, résumé avec les mots du projet (jamais le texte officiel),
 * et nom des familles communes au NIST SP 800-53 et au CMMC. Numéros et sources : CmmcCatalog.
 */
final class CmmcTitles
{
    /** PE.L1-b.1.ix regroupe trois exigences du SP 800-171 (3.10.3 à 3.10.5). */
    private const GROUPED = 'PE.L1-b.1.ix';

    public static function title(string $code, string $source): string
    {
        return $code === self::GROUPED
            ? __('Escort visitors, log physical access and manage keys and badges', 'grcmanager')
            : (self::requirements()[$source] ?? '');
    }

    /** @return array<string, string> famille du SP 800-53 (domaine CMMC) => nom */
    public static function families(): array
    {
        return [
            'ac' => __('Access control', 'grcmanager'),
            'at' => __('Awareness and training', 'grcmanager'),
            'au' => __('Audit logs and accountability', 'grcmanager'),
            'ca' => __('Security assessment and authorisation', 'grcmanager'),
            'cm' => __('Configuration management', 'grcmanager'),
            'cp' => __('Contingency planning', 'grcmanager'),
            'ia' => __('Identification and authentication', 'grcmanager'),
            'ir' => __('Incident response', 'grcmanager'),
            'ma' => __('System maintenance', 'grcmanager'),
            'mp' => __('Media protection', 'grcmanager'),
            'pe' => __('Physical and environmental protection', 'grcmanager'),
            'pl' => __('Security planning', 'grcmanager'),
            'pm' => __('Security programme management', 'grcmanager'),
            'ps' => __('Personnel security', 'grcmanager'),
            'pt' => __('Processing of personal data and transparency', 'grcmanager'),
            'ra' => __('Risk assessment', 'grcmanager'),
            'sa' => __('Acquisition of systems and services', 'grcmanager'),
            'sc' => __('Protection of systems and communications', 'grcmanager'),
            'si' => __('Integrity of systems and information', 'grcmanager'),
            'sr' => __('Supply chain risks', 'grcmanager'),
        ];
    }

    /** @return array<string, string> numéro du SP 800-171 rév. 2 => résumé */
    private static function requirements(): array
    {
        return [
            '3.1.1' => __('Give system access only to authorised people, processes and devices', 'grcmanager'),
            '3.1.2' => __('Let each user run only the functions they are authorised to use', 'grcmanager'),
            '3.1.3' => __('Control where controlled information may flow, inside and outside', 'grcmanager'),
            '3.1.4' => __('Split sensitive duties between several people', 'grcmanager'),
            '3.1.5' => __('Give everyone the least privilege they need, administrators included', 'grcmanager'),
            '3.1.6' => __('Use an ordinary account for everything that is not administration', 'grcmanager'),
            '3.1.7' => __('Block privileged functions for ordinary users and log their use', 'grcmanager'),
            '3.1.8' => __('Limit failed sign-in attempts', 'grcmanager'),
            '3.1.9' => __('Show the required security and privacy notices at sign-in', 'grcmanager'),
            '3.1.10' => __('Lock idle sessions behind a screen that hides the data', 'grcmanager'),
            '3.1.11' => __('End user sessions automatically under set conditions', 'grcmanager'),
            '3.1.12' => __('Monitor and control remote access', 'grcmanager'),
            '3.1.13' => __('Encrypt remote access sessions', 'grcmanager'),
            '3.1.14' => __('Route remote access through managed entry points', 'grcmanager'),
            '3.1.15' => __('Authorise remote administration and remote access to security data', 'grcmanager'),
            '3.1.16' => __('Authorise wireless access before it is used', 'grcmanager'),
            '3.1.17' => __('Protect wireless networks with authentication and encryption', 'grcmanager'),
            '3.1.18' => __('Control the connection of mobile devices', 'grcmanager'),
            '3.1.19' => __('Encrypt controlled information on mobile devices', 'grcmanager'),
            '3.1.20' => __('Check and limit connections to external systems', 'grcmanager'),
            '3.1.21' => __('Limit the use of your portable storage on external systems', 'grcmanager'),
            '3.1.22' => __('Control what is published on systems open to the public', 'grcmanager'),
            '3.2.1' => __('Make managers, administrators and users aware of the risks and rules', 'grcmanager'),
            '3.2.2' => __('Train staff for the security duties they are given', 'grcmanager'),
            '3.2.3' => __('Teach staff to recognise and report signs of an insider threat', 'grcmanager'),
            '3.3.1' => __('Create and keep the logs needed to detect and investigate misuse', 'grcmanager'),
            '3.3.2' => __('Make every action traceable to one user', 'grcmanager'),
            '3.3.3' => __('Review the list of logged events and keep it up to date', 'grcmanager'),
            '3.3.4' => __('Raise an alert when logging fails', 'grcmanager'),
            '3.3.5' => __('Correlate the logs to investigate suspicious activity', 'grcmanager'),
            '3.3.6' => __('Be able to filter logs and produce reports on demand', 'grcmanager'),
            '3.3.7' => __('Synchronise clocks with a reference time source', 'grcmanager'),
            '3.3.8' => __('Protect logs and logging tools from access, change and deletion', 'grcmanager'),
            '3.3.9' => __('Reserve log management for a few privileged users', 'grcmanager'),
            '3.4.1' => __('Keep reference configurations and an inventory of the systems', 'grcmanager'),
            '3.4.2' => __('Set and enforce secure settings on the products in use', 'grcmanager'),
            '3.4.3' => __('Track, review, approve and log system changes', 'grcmanager'),
            '3.4.4' => __('Analyse the security impact of a change before making it', 'grcmanager'),
            '3.4.5' => __('Restrict who can change the systems, physically and logically', 'grcmanager'),
            '3.4.6' => __('Configure systems to provide only the essential functions', 'grcmanager'),
            '3.4.7' => __('Disable unneeded programs, functions, ports, protocols and services', 'grcmanager'),
            '3.4.8' => __('Block unauthorised software, or allow only an approved list', 'grcmanager'),
            '3.4.9' => __('Control and monitor software installed by users', 'grcmanager'),
            '3.5.1' => __('Identify users, processes and devices', 'grcmanager'),
            '3.5.2' => __('Verify each identity before giving access', 'grcmanager'),
            '3.5.3' => __('Require multifactor authentication for administrators and network access', 'grcmanager'),
            '3.5.4' => __('Use authentication that resists replay', 'grcmanager'),
            '3.5.5' => __('Do not reuse an identifier for a set period', 'grcmanager'),
            '3.5.6' => __('Disable identifiers after a set period without use', 'grcmanager'),
            '3.5.7' => __('Enforce password complexity and real changes of characters', 'grcmanager'),
            '3.5.8' => __('Forbid the reuse of recent passwords', 'grcmanager'),
            '3.5.9' => __('Force a temporary password to be changed at first sign-in', 'grcmanager'),
            '3.5.10' => __('Store and send passwords only in protected form', 'grcmanager'),
            '3.5.11' => __('Hide authentication information while it is typed', 'grcmanager'),
            '3.6.1' => __('Be able to handle incidents from preparation to recovery', 'grcmanager'),
            '3.6.2' => __('Track incidents and report them inside and outside the organisation', 'grcmanager'),
            '3.6.3' => __('Test the incident response', 'grcmanager'),
            '3.7.1' => __('Carry out the maintenance of the systems', 'grcmanager'),
            '3.7.2' => __('Control the tools, methods and people used for maintenance', 'grcmanager'),
            '3.7.3' => __('Erase controlled information before equipment leaves for repair', 'grcmanager'),
            '3.7.4' => __('Scan diagnostic media for malicious code before use', 'grcmanager'),
            '3.7.5' => __(
                'Require multifactor authentication for remote maintenance, then close the session',
                'grcmanager'
            ),
            '3.7.6' => __('Supervise maintenance staff who have no access authorisation', 'grcmanager'),
            '3.8.1' => __('Store media holding controlled information securely, paper included', 'grcmanager'),
            '3.8.2' => __('Limit access to controlled information on media', 'grcmanager'),
            '3.8.3' => __('Erase or destroy media before disposal or reuse', 'grcmanager'),
            '3.8.4' => __('Mark media with the required markings', 'grcmanager'),
            '3.8.5' => __('Keep track of media during transport', 'grcmanager'),
            '3.8.6' => __('Encrypt digital media during transport, or protect them physically', 'grcmanager'),
            '3.8.7' => __('Control the use of removable media', 'grcmanager'),
            '3.8.8' => __('Forbid portable storage without a known owner', 'grcmanager'),
            '3.8.9' => __('Protect the confidentiality of backups', 'grcmanager'),
            '3.9.1' => __('Screen people before giving them access', 'grcmanager'),
            '3.9.2' => __('Protect the systems when people leave or change position', 'grcmanager'),
            '3.10.1' => __('Limit physical access to authorised people', 'grcmanager'),
            '3.10.2' => __('Protect and monitor the premises and their utilities', 'grcmanager'),
            '3.10.3' => __('Escort visitors and watch what they do', 'grcmanager'),
            '3.10.4' => __('Keep a log of physical access', 'grcmanager'),
            '3.10.5' => __('Manage keys, badges and other access devices', 'grcmanager'),
            '3.10.6' => __('Apply protective measures at other work places, home included', 'grcmanager'),
            '3.11.1' => __('Assess the risks of the systems regularly', 'grcmanager'),
            '3.11.2' => __(
                'Scan systems and applications for vulnerabilities, regularly and when new ones appear',
                'grcmanager'
            ),
            '3.11.3' => __('Fix vulnerabilities according to the risk', 'grcmanager'),
            '3.12.1' => __('Check regularly that the security measures work', 'grcmanager'),
            '3.12.2' => __('Plan the actions that correct the gaps', 'grcmanager'),
            '3.12.3' => __('Monitor the security measures continuously', 'grcmanager'),
            '3.12.4' => __('Keep an up-to-date system security plan', 'grcmanager'),
            '3.13.1' => __('Monitor and protect communications at the network boundaries', 'grcmanager'),
            '3.13.2' => __('Design and develop systems with security in mind', 'grcmanager'),
            '3.13.3' => __('Separate user functions from administration functions', 'grcmanager'),
            '3.13.4' => __('Prevent leaks through shared system resources', 'grcmanager'),
            '3.13.5' => __('Put publicly accessible systems on a separate network', 'grcmanager'),
            '3.13.6' => __('Deny network traffic by default and allow only what is needed', 'grcmanager'),
            '3.13.7' => __('Prevent split tunnelling on remote devices', 'grcmanager'),
            '3.13.8' => __('Encrypt controlled information in transit, or protect it physically', 'grcmanager'),
            '3.13.9' => __('Close network connections at the end of the session or when idle', 'grcmanager'),
            '3.13.10' => __('Manage cryptographic keys', 'grcmanager'),
            '3.13.11' => __('Use FIPS-validated cryptography for controlled information', 'grcmanager'),
            '3.13.12' => __(
                'Prevent remote activation of cameras and microphones and show when they are on',
                'grcmanager'
            ),
            '3.13.13' => __('Control and monitor mobile code', 'grcmanager'),
            '3.13.14' => __('Control and monitor voice over IP', 'grcmanager'),
            '3.13.15' => __('Protect the authenticity of communication sessions', 'grcmanager'),
            '3.13.16' => __('Protect stored controlled information', 'grcmanager'),
            '3.14.1' => __('Find, report and correct system flaws in time', 'grcmanager'),
            '3.14.2' => __('Protect the systems against malicious code', 'grcmanager'),
            '3.14.3' => __('Follow security alerts and act on them', 'grcmanager'),
            '3.14.4' => __('Keep malicious code protection up to date', 'grcmanager'),
            '3.14.5' => __('Scan systems regularly and external files in real time', 'grcmanager'),
            '3.14.6' => __('Monitor systems and traffic to detect attacks', 'grcmanager'),
            '3.14.7' => __('Identify unauthorised use of the systems', 'grcmanager'),
        ];
    }
}
