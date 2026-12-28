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

namespace GlpiPlugin\Grcmanager\Services\Pci;

/**
 * Issue #1903 : exigences de PCI DSS v4.0.1 dont la fréquence ou la méthode est laissée à l'entité et
 * se justifie par une analyse de risque ciblée (exigence 12.3.1).
 *
 * Source : « PCI DSS: Requirements and Testing Procedures, v4.0.1 » (PCI SSC, juin 2024), exigences qui
 * renvoient à 12.3.1, et « PCI DSS v4.x: Targeted Risk Analysis Guidance » (novembre 2023), dans la
 * bibliothèque de documents du PCI SSC (SOURCE_URL).
 *
 * Droits : documents protégés (© PCI Security Standards Council, LLC). Seuls les numéros d'exigence sont
 * repris ; le sujet, la condition et les libellés sont rédigés par ce projet.
 */
final class PciTraCatalogDefaults
{
    public const SOURCE_URL = 'https://www.pcisecuritystandards.org/document_library/';
    public const GUIDANCE_URL
        = 'https://blog.pcisecuritystandards.org/just-published-pci-dss-v4-x-targeted-risk-analysis-guidance';

    /**
     * Exigence => sujet de l'analyse et cas où elle ne sert pas (`when_*`, vide si elle est toujours
     * attendue).
     *
     * @var array<string, array<string, string>> langue => sujet, `when_` + langue => cas d'exemption
     */
    public const REQUIREMENTS = [
        '5.2.3.1' => [
            'fr'      => 'Rythme de réexamen des systèmes jugés peu exposés aux logiciels malveillants',
            'en'      => 'How often systems considered not exposed to malware are looked at again',
            'de'      => 'Wie oft Systeme, die als nicht durch Schadsoftware gefährdet gelten, neu bewertet werden',
            'es'      => 'Con qué frecuencia se reexaminan los sistemas considerados sin riesgo de malware',
            'it'      => 'Con quale frequenza si riesaminano i sistemi considerati non esposti al malware',
            'pl'      => 'Jak często ponownie ocenia się systemy uznane za nienarażone na złośliwe oprogramowanie',
            'pt'      => 'Com que frequência se reavaliam os sistemas considerados não expostos a malware',
            'when_fr' => 'Sans objet si tous les systèmes ont une protection contre les logiciels malveillants.',
            'when_en' => 'Not needed when every system has malware protection.',
            'when_de' => 'Nicht nötig, wenn alle Systeme gegen Schadsoftware geschützt sind.',
            'when_es' => 'No hace falta si todos los sistemas tienen protección contra programas maliciosos.',
            'when_it' => 'Non serve se tutti i sistemi hanno una protezione contro il malware.',
            'when_pl' => 'Zbędne, jeśli każdy system ma ochronę przed złośliwym oprogramowaniem.',
            'when_pt' => 'Desnecessário se todos os sistemas têm proteção contra malware.',
        ],
        '5.3.2.1' => [
            'fr'      => 'Rythme des analyses antivirus périodiques',
            'en'      => 'How often periodic malware scans run',
            'de'      => 'Wie oft regelmäßige Suchläufe nach Schadsoftware stattfinden',
            'es'      => 'Con qué frecuencia se hacen los análisis antivirus periódicos',
            'it'      => 'Con quale frequenza si eseguono le scansioni antimalware periodiche',
            'pl'      => 'Jak często wykonuje się okresowe skanowanie antywirusowe',
            'pt'      => 'Com que frequência se fazem as varreduras antimalware periódicas',
            'when_fr' => 'Sans objet si la protection surveille les systèmes en continu.',
            'when_en' => 'Not needed when the protection watches the systems continuously.',
            'when_de' => 'Nicht nötig, wenn der Schutz die Systeme ständig überwacht.',
            'when_es' => 'No hace falta si la protección vigila los sistemas de forma continua.',
            'when_it' => 'Non serve se la protezione sorveglia i sistemi in continuo.',
            'when_pl' => 'Zbędne, jeśli ochrona nadzoruje systemy w sposób ciągły.',
            'when_pt' => 'Desnecessário se a proteção vigia os sistemas continuamente.',
        ],
        '7.2.5.1' => [
            'fr'      => 'Rythme de revue des accès des comptes applicatifs et système',
            'en'      => 'How often the access of application and system accounts is reviewed',
            'de'      => 'Wie oft die Zugriffe von Anwendungs- und Systemkonten überprüft werden',
            'es'      => 'Con qué frecuencia se revisan los accesos de las cuentas de aplicación y de sistema',
            'it'      => 'Con quale frequenza si riesaminano gli accessi degli account applicativi e di sistema',
            'pl'      => 'Jak często przegląda się dostępy kont aplikacyjnych i systemowych',
            'pt'      => 'Com que frequência se revisam os acessos das contas de aplicação e de sistema',
            'when_fr' => '',
            'when_en' => '',
            'when_de' => '',
            'when_es' => '',
            'when_it' => '',
            'when_pl' => '',
            'when_pt' => '',
        ],
        '8.6.3' => [
            'fr'      => 'Rythme de changement des mots de passe des comptes applicatifs et système',
            'en'      => 'How often the passwords of application and system accounts are changed',
            'de'      => 'Wie oft die Passwörter von Anwendungs- und Systemkonten geändert werden',
            'es'      => 'Con qué frecuencia se cambian las contraseñas de las cuentas de aplicación y de sistema',
            'it'      => 'Con quale frequenza si cambiano le password degli account applicativi e di sistema',
            'pl'      => 'Jak często zmienia się hasła kont aplikacyjnych i systemowych',
            'pt'      => 'Com que frequência se trocam as senhas das contas de aplicação e de sistema',
            'when_fr' => 'Sans objet si aucun de ces comptes n\'utilise de mot de passe.',
            'when_en' => 'Not needed when none of these accounts uses a password.',
            'when_de' => 'Nicht nötig, wenn keines dieser Konten ein Passwort verwendet.',
            'when_es' => 'No hace falta si ninguna de estas cuentas usa contraseña.',
            'when_it' => 'Non serve se nessuno di questi account usa una password.',
            'when_pl' => 'Zbędne, jeśli żadne z tych kont nie używa hasła.',
            'when_pt' => 'Desnecessário se nenhuma dessas contas usa senha.',
        ],
        '9.5.1.2.1' => [
            'fr'      => 'Rythme et contenu des inspections des terminaux de paiement',
            'en'      => 'How often payment terminals are inspected, and what is checked',
            'de'      => 'Wie oft Zahlungsterminals geprüft werden und was dabei kontrolliert wird',
            'es'      => 'Con qué frecuencia se inspeccionan los terminales de pago y qué se comprueba',
            'it'      => 'Con quale frequenza si ispezionano i terminali di pagamento e che cosa si controlla',
            'pl'      => 'Jak często kontroluje się terminale płatnicze i co się sprawdza',
            'pt'      => 'Com que frequência se inspecionam os terminais de pagamento e o que se verifica',
            'when_fr' => 'Sans objet si vous n\'exploitez aucun terminal de paiement.',
            'when_en' => 'Not needed when you operate no payment terminal.',
            'when_de' => 'Nicht nötig, wenn Sie kein Zahlungsterminal betreiben.',
            'when_es' => 'No hace falta si no explota ningún terminal de pago.',
            'when_it' => 'Non serve se non gestite alcun terminale di pagamento.',
            'when_pl' => 'Zbędne, jeśli nie używają Państwo żadnego terminala płatniczego.',
            'when_pt' => 'Desnecessário se você não opera nenhum terminal de pagamento.',
        ],
        '10.4.2.1' => [
            'fr'      => 'Rythme d\'examen des journaux des systèmes qui ne sont pas examinés chaque jour',
            'en'      => 'How often logs are reviewed on the systems that are not reviewed daily',
            'de'      => 'Wie oft die Protokolle der Systeme ausgewertet werden, die nicht täglich an der Reihe sind',
            'es'      => 'Con qué frecuencia se revisan los registros de los sistemas que no se revisan a diario',
            'it'      => 'Con quale frequenza si esaminano i log dei sistemi che non sono esaminati ogni giorno',
            'pl'      => 'Jak często przegląda się dzienniki systemów, które nie są przeglądane codziennie',
            'pt'      => 'Com que frequência se revisam os logs dos sistemas que não são revisados todos os dias',
            'when_fr' => 'Sans objet si tous les journaux sont examinés chaque jour.',
            'when_en' => 'Not needed when every log is reviewed daily.',
            'when_de' => 'Nicht nötig, wenn alle Protokolle täglich ausgewertet werden.',
            'when_es' => 'No hace falta si todos los registros se revisan a diario.',
            'when_it' => 'Non serve se tutti i log sono esaminati ogni giorno.',
            'when_pl' => 'Zbędne, jeśli wszystkie dzienniki są przeglądane codziennie.',
            'when_pt' => 'Desnecessário se todos os logs são revisados todos os dias.',
        ],
        '11.3.1.1' => [
            'fr'      => 'Délai de traitement des vulnérabilités internes qui ne sont ni élevées ni critiques',
            'en'      => 'How soon internal vulnerabilities below high and critical are handled',
            'de'      => 'Wie schnell interne Schwachstellen unterhalb von hoch und kritisch behandelt werden',
            'es'      => 'En qué plazo se tratan las vulnerabilidades internas que no son altas ni críticas',
            'it'      => 'In quanto tempo si trattano le vulnerabilità interne né alte né critiche',
            'pl'      => 'Jak szybko usuwa się wewnętrzne podatności, które nie są wysokie ani krytyczne',
            'pt'      => 'Em que prazo se tratam as vulnerabilidades internas que não são altas nem críticas',
            'when_fr' => '',
            'when_en' => '',
            'when_de' => '',
            'when_es' => '',
            'when_it' => '',
            'when_pl' => '',
            'when_pt' => '',
        ],
        '11.6.1' => [
            'fr'      => 'Rythme de détection des modifications des pages de paiement',
            'en'      => 'How often payment pages are checked for changes',
            'de'      => 'Wie oft Zahlungsseiten auf Änderungen geprüft werden',
            'es'      => 'Con qué frecuencia se comprueba si han cambiado las páginas de pago',
            'it'      => 'Con quale frequenza si controlla se le pagine di pagamento sono cambiate',
            'pl'      => 'Jak często sprawdza się, czy strony płatności uległy zmianie',
            'pt'      => 'Com que frequência se verifica se as páginas de pagamento mudaram',
            'when_fr' => 'Sans objet si la vérification a lieu au moins chaque semaine, ou sans page de paiement.',
            'when_en' => 'Not needed when the check runs at least weekly, or without any payment page.',
            'when_de' => 'Nicht nötig, wenn mindestens wöchentlich geprüft wird oder es keine Zahlungsseite gibt.',
            'when_es' => 'No hace falta si se comprueba al menos cada semana o si no hay página de pago.',
            'when_it' => 'Non serve se il controllo è almeno settimanale o se non c\'è una pagina di pagamento.',
            'when_pl' => 'Zbędne, jeśli kontrola odbywa się co najmniej raz w tygodniu lub nie ma strony płatności.',
            'when_pt' => 'Desnecessário se a verificação é ao menos semanal ou se não há página de pagamento.',
        ],
        '12.10.4.1' => [
            'fr'      => 'Rythme de formation des personnes chargées de la réponse aux incidents',
            'en'      => 'How often the people who respond to incidents are trained',
            'de'      => 'Wie oft die Personen geschult werden, die auf Vorfälle reagieren',
            'es'      => 'Con qué frecuencia se forma a las personas que responden a los incidentes',
            'it'      => 'Con quale frequenza si formano le persone che rispondono agli incidenti',
            'pl'      => 'Jak często szkoli się osoby reagujące na incydenty',
            'pt'      => 'Com que frequência se treinam as pessoas que respondem aos incidentes',
            'when_fr' => '',
            'when_en' => '',
            'when_de' => '',
            'when_es' => '',
            'when_it' => '',
            'when_pl' => '',
            'when_pt' => '',
        ],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(strval(...), array_keys(self::REQUIREMENTS));
    }
}
