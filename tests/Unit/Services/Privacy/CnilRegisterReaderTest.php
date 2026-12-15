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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterLayout;
use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterReader;
use GlpiPlugin\Grcmanager\Services\Privacy\ProcessingActivityRules;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1494 : lecture d'un registre au format du modèle de la CNIL (fichier de la CNIL rempli en
 * français, ou export de GRC relu avec ses libellés). Libellés fictifs fixés par le test : aucune
 * dépendance à la langue. Données fictives.
 */
final class CnilRegisterReaderTest extends TestCase
{
    /**
     * Libellés de l'export, fixés par le test (l'export réel passe ceux de la langue de l'utilisateur).
     *
     * @return array<string, string>
     */
    private static function labels(): array
    {
        $keys = ['list.controller', 'list.representative', 'list.dpo', 'list.name', 'ref', 'list.created',
            'list.updated', 'list.purpose', 'list.sensitive', 'list.identification', 'list.yes_no',
            'sheet.title', 'sheet.created', 'sheet.updated', 'sheet.actors', 'sheet.controller',
            'sheet.representative', 'sheet.dpo', 'sheet.dpo_company', 'sheet.joint_controllers',
            'sheet.purposes', 'sheet.main_purpose', 'sheet.categories', 'sheet.sensitive', 'sheet.description',
            'sheet.retention', 'sheet.subjects', 'sheet.recipients', 'sheet.recipient_type', 'sheet.security',
            'sheet.transfers', 'sheet.transfer_recipient', 'sheet.safeguards', 'sheet.documentation'];
        $labels = [];
        foreach ($keys as $key) {
            $labels[$key] = 'Label ' . str_replace(['.', '_'], ' ', $key);
        }
        $numbered = ['sheet.sub_purpose', 'sheet.subject_n', 'sheet.recipient_n', 'sheet.security_n',
            'sheet.transfer_n'];
        foreach ($numbered as $key) {
            $labels[$key] = 'Numbered ' . str_replace(['.', '_'], ' ', $key) . ' %d';
        }
        $data = array_merge(ProcessingActivityRules::DATA_CATEGORIES, ProcessingActivityRules::SENSITIVE_DATA);
        foreach ($data as $key) {
            $labels['data.' . $key] = str_replace('_', ' ', $key) . ' kind';
        }
        foreach (['scc', 'bcr', 'adequacy', 'derogation', 'other'] as $key) {
            $labels['safeguard.' . $key] = 'Guarantee ' . $key;
        }

        return $labels;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function actors(): array
    {
        $actors = array_fill_keys(RegisterActors::ROLES, RegisterActors::blank());
        $actors['controller'] = ['lastname' => 'Martin', 'firstname' => 'Alice', 'address' => '1 rue Exemple',
            'postcode' => '75000', 'town' => 'Paris', 'phone' => '0100000000', 'email' => 'direction@example.org']
            + RegisterActors::blank();
        $actors['dpo'] = ['lastname' => 'Durand', 'company' => 'Cabinet fictif', 'email' => 'dpo@example.org']
            + RegisterActors::blank();

        return $actors;
    }

    /**
     * @return array<string, mixed>
     */
    private static function record(array $overrides = []): array
    {
        return $overrides + [
            'name'                   => 'Gestion de la paie',
            'reference'              => 'T-001',
            'created'                => '2025-01-02',
            'updated'                => '2025-03-04',
            'role'                   => 'controller',
            'controller_name'        => '',
            'purpose'                => 'Payer les salaries',
            'sub_purposes'           => ['Calcul des remunerations', 'Declarations sociales'],
            'categories'             => ['identity'],
            'sensitive'              => ['health'],
            'subjects'               => ['Employees label'],
            'data_details'           => 'Nom, RIB',
            'retention'              => '5 ans',
            'recipients'             => ['Service RH'],
            'security'               => ['Copie nocturne fictive'],
            'transfers'              => true,
            'transfer_recipient'     => 'Banque fictive',
            'transfer_countries'     => 'Andorre',
            'safeguard'              => 'scc',
            'transfer_documentation' => 'Contrat du 01/02/2025',
        ];
    }

    public function testExportedRegisterIsReadBack(): void
    {
        $labels = self::labels();
        $records = [
            self::record(),
            self::record(['name' => 'Annuaire', 'reference' => 'T-002', 'purpose' => 'Contacts']),
        ];
        $sheets = [
            'Liste' => CnilRegisterLayout::listSheet(self::actors(), $records, $labels),
            'Fiche' => CnilRegisterLayout::recordSheet($records[0], self::actors(), $labels)['rows'],
        ];
        $result = CnilRegisterReader::parse($sheets, $labels, ['employees' => 'Employees label']);

        $this->assertSame('Martin', $result['actors']['controller']['lastname']);
        $this->assertSame('75000', $result['actors']['controller']['postcode']);
        $this->assertSame('direction@example.org', $result['actors']['controller']['email']);
        $this->assertSame('Cabinet fictif', $result['actors']['dpo']['company']);
        $this->assertSame('dpo@example.org', $result['actors']['dpo']['email']);
        $this->assertTrue(RegisterActors::isEmpty($result['actors']['representative']));

        $this->assertCount(2, $result['records']);
        $this->assertSame([
            'name'                   => 'Gestion de la paie',
            'reference'              => 'T-001',
            'purpose'                => 'Payer les salaries',
            'data_categories'        => ['identity'],
            'sensitive_data'         => ['health'],
            'data_details'           => 'Nom, RIB',
            'retention_period'       => '5 ans',
            'sub_purposes'           => "Calcul des remunerations\nDeclarations sociales",
            'data_subjects'          => ['employees'],
            'recipients'             => 'Service RH',
            'security_measures'      => 'Copie nocturne fictive',
            'transfers_outside_eu'   => 1,
            'transfer_countries'     => 'Andorre',
            'transfer_safeguards'    => 'scc',
            'transfer_documentation' => 'Banque fictive - Contrat du 01/02/2025',
        ], $result['records'][0]);
        // Traitement sans fiche : la ligne de la liste suffit (nom, référence, finalités).
        $this->assertSame('Annuaire', $result['records'][1]['name']);
        $this->assertSame('T-002', $result['records'][1]['reference']);
        $this->assertStringStartsWith('Contacts', $result['records'][1]['purpose']);
    }

    /**
     * Fiche du modèle de la CNIL remplie en français : titres de cadre précédés de leur texte d'aide,
     * libellés accentués, garanties et catégories de personnes de la liste du modèle.
     *
     * @return list<list<string>>
     */
    private static function cnilSheet(string $name, string $reference): array
    {
        return [
            ['Nom du traitement', $name, '', '', '', '', 'N° / REF', $reference],
            ['N° / REF', $reference],
            [],
            ["Indiquez le cas échéant le nom et les coordonnées des responsables conjoints\nResponsable(s) conjoint(s)",
                'Partenaire fictif'],
            [],
            ['Finalité(s) du traitement effectué'],
            ['Finalité principale', 'Suivre les visiteurs'],
            ['Sous-finalité 1', 'Badges'],
            ['Sous-finalité 2', ''],
            [],
            ["Aide : cochez les catégories utiles\nCatégories de données personnelles concernées"],
            ['État civil, identité, données d\'identification, images…', 'Nom, prénom', '', '', '1 an'],
            ['Vie personnelle (habitudes de vie, situation familiale, etc.)', ''],
            ['Numéro de Sécurité Sociale (ou NIR)', '', '', '', 'trois trimestres'],
            [],
            ['Données sensibles'],
            ['Données concernant la santé', ''],
            ['Données biométriques aux fins d\'identifier un individu de manière unique', 'Empreinte'],
            [],
            ['Catégories de personnes concernées'],
            ['Catégorie de personnes 1', 'Prestataires'],
            ['Catégorie de personnes 2', 'Visiteurs inconnus'],
            [],
            ['Destinataires'],
            ['Destinataire 1', 'Interne', 'Accueil'],
            ['Destinataire 2'],
            [],
            ['Mesures de sécurité'],
            ['Mesure de sécurité 1', 'Badge fictif à l\'entrée'],
            [],
            ['Transferts hors UE'],
            ['Organisme destinataire 1', 'Hébergeur fictif', 'Suisse', 'Pays adéquat', '', 'https://example.org/dpa'],
            ['Organisme destinataire 2', '', 'Maroc', 'Garantie inconnue'],
        ];
    }

    public function testFilledCnilModelIsRead(): void
    {
        $sheets = [
            '2_-_Liste_des_traitements' => [
                ['Coordonnées du responsable de l\'organisme', '', 'Dupont', '', 'Jean', '', '2 rue Fictive', '',
                    'contact@example.org'],
                ['', '', '69000', '', 'Lyon', '', '0400000000'],
                [],
                ['Nom du traitement', 'N° / REF', 'Date de création', 'Mise à jour', 'Finalité(s)'],
                ['(EXEMPLE) Gestion des ressources humaines', '1 - Exemple', '', '', 'Paie'],
                ['Accueil', 'R-10', '', '', 'Finalité de la liste'],
                ['Messagerie', '', '', '', 'Échanges'],
                ['', '', '', '', ''],
            ],
            '3_-_Modèle_de_fiche_de_registre' => self::cnilSheet('', ''),
            '4_-_Exemple_de_fiche' => self::cnilSheet('Gestion de la paie', '1 - Exemple'),
            'Accueil' => self::cnilSheet('Accueil', 'R-10'),
            '5_-_Listes' => [['Salariés'], ['Clients']],
        ];
        $result = CnilRegisterReader::parse($sheets, []);

        $this->assertSame('Dupont', $result['actors']['controller']['lastname']);
        $this->assertSame('Lyon', $result['actors']['controller']['town']);
        $this->assertSame('contact@example.org', $result['actors']['controller']['email']);
        $this->assertArrayNotHasKey('dpo', $result['actors']);

        $this->assertCount(2, $result['records']);
        [$welcome, $mail] = $result['records'];
        // La fiche l'emporte sur la ligne de la liste ; exemples et modèle vide ignorés.
        $this->assertSame('Suivre les visiteurs', $welcome['purpose']);
        $this->assertSame('Badges', $welcome['sub_purposes']);
        $this->assertSame('Partenaire fictif', $welcome['controller_name']);
        $this->assertSame('joint_controller', $welcome['role']);
        $this->assertSame(['identity'], $welcome['data_categories']);
        $this->assertSame(['national_id', 'biometric'], $welcome['sensitive_data']);
        $this->assertSame("Nom, prénom\nEmpreinte", $welcome['data_details']);
        $this->assertStringContainsString('1 an', $welcome['retention_period']);
        $this->assertStringContainsString('trois trimestres', $welcome['retention_period']);
        $this->assertSame(['supplier_contacts', 'other'], $welcome['data_subjects']);
        $this->assertSame('Interne - Accueil', $welcome['recipients']);
        $this->assertSame('Badge fictif à l\'entrée', $welcome['security_measures']);
        $this->assertSame(1, $welcome['transfers_outside_eu']);
        $this->assertSame('Suisse, Maroc', $welcome['transfer_countries']);
        $this->assertSame('adequacy', $welcome['transfer_safeguards']);
        $this->assertSame('Hébergeur fictif - https://example.org/dpa', $welcome['transfer_documentation']);

        $this->assertSame(['name' => 'Messagerie', 'purpose' => 'Échanges'], $mail);
        $this->assertSame('name:messagerie', CnilRegisterReader::recordKey($mail));
        $this->assertSame('ref:r 10', CnilRegisterReader::recordKey($welcome));
    }

    public function testOtherWorkbooksGiveNothing(): void
    {
        $this->assertSame(['actors' => [], 'records' => []], CnilRegisterReader::parse([], []));
        $this->assertSame(
            ['actors' => [], 'records' => []],
            CnilRegisterReader::parse(['Feuille' => [['Nom', 'Prénom'], ['Martin', 'Alice']]], [])
        );
        $this->assertSame('etat civil identite', CnilRegisterReader::normalize(' État-civil, IDENTITÉ… '));
    }
}
