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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use DateTimeImmutable;
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidenceRecurrence;
use GlpiPlugin\Grcmanager\Install\PolicyCoverageTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Jeu de données réaliste des mesures bloquées : la SoA (93 mesures), des centaines de preuves sur
 * des mesures, politiques, audits et risques fournisseurs, des tests, non-conformités, dérogations,
 * politiques et ordinateurs. Les éléments sont répartis entre trois entités : la racine, une entité de
 * la session et une entité que la session ne voit pas ; des documents sont à la corbeille, détachés ou
 * sans nom. Tout est déterminé par les numéros d'ordre : aucun hasard.
 */
final class BlockedControlsDataset
{
    private DateTimeImmutable $day;

    /** @var list<int> racine, entité visible, entité cachée */
    private array $entities;

    public function __construct(string $today, int $visibleEntity, int $hiddenEntity)
    {
        $this->day = new DateTimeImmutable($today);
        $this->entities = [0, $visibleEntity, $hiddenEntity];
    }

    public function seed(int $evidences = 400, int $others = 100, int $computers = 300): void
    {
        $controls = $this->controls();
        $policies = $this->policies($others, $controls);
        $this->tests($controls);
        $this->nonconformities($others, array_keys($controls));
        $this->waivers($others, array_values($controls), $policies);
        $this->evidences($evidences, [
            Control::class      => array_values($controls),
            Policy::class       => $policies,
            Audit::class        => $this->parents(Audit::getTable(), 30),
            SupplierRisk::class => $this->parents(SupplierRisk::getTable(), 30),
        ]);
        $this->computers($computers);
    }

    /** Preuves expirées de plus sur les mesures (borne du nombre de requêtes). */
    public function addExpiredEvidences(int $count): void
    {
        $this->evidences($count, [Control::class => array_values(EntityPerimeter::controlIdsByCode())]);
    }

    private function shift(int $days): string
    {
        return $this->day->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** @param array<string, mixed> $row */
    private static function insert(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }

    /** @return array<string, mixed> entité et récursivité de l'élément numéro $i */
    private function entity(int $i): array
    {
        return ['entities_id' => $this->entities[$i % 3], 'is_recursive' => intdiv($i, 3) % 2];
    }

    /** @return array<string, int> code => identifiant */
    private function controls(): array
    {
        global $DB;

        $ids = EntityPerimeter::controlIdsByCode();
        uksort($ids, 'strnatcmp');
        $i = 0;
        foreach ($ids as $id) {
            $i++;
            $DB->update(Control::getTable(), [
                'applicability'         => $i % 11 === 0 ? 'no' : ($i % 7 === 0 ? 'partial' : 'yes'),
                'justification'         => $i % 5 === 0 ? 'court' : str_repeat('Raison détaillée. ', 5),
                'implementation_status' => ['not_started', 'implemented', 'verified', 'in_progress'][$i % 4],
                'is_reviewed'           => $i % 3 === 0 ? 0 : 1,
                'test_frequency_months' => $i % 2 === 0 ? 12 : 0,
            ], ['id' => $id]);
            if ($i % 4 === 0) {
                $risk = self::insert(Risk::getTable(), ['title' => "Risque $i", 'entities_id' => 0]);
                self::insert('glpi_plugin_grcmanager_controls_risks', [
                    'plugin_grcmanager_controls_id' => $id, 'plugin_grcmanager_risks_id' => $risk,
                ]);
            }
        }

        return $ids;
    }

    /**
     * @param array<string, int> $controls
     * @return list<int>
     */
    private function policies(int $count, array $controls): array
    {
        $controlIds = array_values($controls);
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $id = self::insert(Policy::getTable(), $this->entity($i) + [
                'title'            => sprintf('Politique %03d <b>é</b>', $i),
                'status'           => ['approved', 'draft', 'approved', 'archived'][$i % 4],
                'users_id'         => $i % 5 === 0 ? 0 : 2,
                'next_review_date' => $i % 6 === 0 ? null : $this->shift(($i % 9 - 4) * 40),
            ]);
            $ids[] = $id;
            self::insert(PolicyCoverageTables::LINKS, [
                'plugin_grcmanager_policies_id' => $id,
                'plugin_grcmanager_controls_id' => $controlIds[($i * 5) % count($controlIds)],
                'section'                       => (string) ($i % 3),
            ]);
        }

        return $ids;
    }

    /** @param array<string, int> $controls */
    private function tests(array $controls): void
    {
        $i = 0;
        foreach ($controls as $id) {
            foreach ([500, 30] as $age) {
                $i++;
                // Certaines mesures n'ont aucun test, ou un seul test ancien.
                if ($i % 5 === 0 || $id % 6 === 0 || ($id % 7 === 0 && $age === 30)) {
                    continue;
                }
                self::insert(ControlTest::getTable(), [
                    'plugin_grcmanager_controls_id' => $id,
                    'test_date'                     => $this->shift(-$age - $i),
                    'result'                        => ['effective', 'partial', 'ineffective'][$i % 3],
                ]);
            }
        }
    }

    /** @param list<string> $codes */
    private function nonconformities(int $count, array $codes): void
    {
        for ($i = 0; $i < $count; $i++) {
            self::insert(Nonconformity::getTable(), $this->entity($i) + [
                'title'                 => $i % 10 === 0 ? '' : "Écart $i",
                'status'                => $i % 3 === 0 ? 'closed' : 'open',
                'severity'              => ['minor', 'major', 'critical'][$i % 3],
                'requirement_reference' => $codes[$i % count($codes)] . ', ' . $codes[($i * 7) % count($codes)],
                'due_date'              => $this->shift(($i % 7 - 3) * 20),
                'corrective_action'     => $i % 6 === 0 ? 'Action menée' : '',
            ]);
        }
    }

    /**
     * @param list<int> $controlIds
     * @param list<int> $policyIds
     */
    private function waivers(int $count, array $controlIds, array $policyIds): void
    {
        for ($i = 0; $i < $count; $i++) {
            self::insert(Waiver::getTable(), $this->entity($i) + [
                'name'                          => "Dérogation $i",
                'status'                        => $i % 5 === 0 ? 'requested' : 'approved',
                'date_end'                      => $this->shift(($i % 7 - 4) * 15),
                'plugin_grcmanager_controls_id' => $i % 4 === 0 ? 0 : $controlIds[$i % count($controlIds)],
                'plugin_grcmanager_policies_id' => $i % 4 === 0 ? $policyIds[$i % count($policyIds)] : 0,
            ]);
        }
    }

    /** @return list<int> */
    private function parents(string $table, int $count): array
    {
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = self::insert($table, $this->entity($i) + [
                'title' => "Élément $i", 'users_id' => $i % 4 === 0 ? 0 : 2,
            ]);
        }

        return $ids;
    }

    /** @param array<class-string, list<int>> $parents */
    private function evidences(int $count, array $parents): void
    {
        $types = array_keys($parents);
        for ($i = 0; $i < $count; $i++) {
            // La moitié des preuves porte sur des mesures, le reste sur les autres éléments.
            $itemtype = $i % 2 === 0 || count($types) === 1
                ? $types[0]
                : $types[1 + intdiv($i, 2) % (count($types) - 1)];
            $itemsId = $parents[$itemtype][$i % count($parents[$itemtype])];
            $document = self::insert(Document::getTable(), $this->entity($i) + [
                'name'       => $i % 23 === 0 ? '' : "Preuve $i & co",
                'filename'   => "preuve$i.pdf",
                'is_deleted' => $i % 17 === 0 ? 1 : 0,
                'date_mod'   => $this->shift(-($i % 400)) . ' 08:00:00',
            ]);
            if ($i % 13 !== 0) {
                self::insert(Document_Item::getTable(), [
                    'itemtype' => $itemtype, 'items_id' => $itemsId, 'documents_id' => $document,
                ]);
            }
            // Comme à l'ajout par l'onglet Documents : un document d'audit est réservé à son équipe.
            if ($itemtype === Audit::class) {
                RestrictedDocument::registerFor($document, Audit::class, $itemsId);
            }
            $evidence = self::insert(Evidence::getTable(), $this->entity($i) + [
                'itemtype'     => $itemtype,
                'items_id'     => $itemsId,
                'documents_id' => $document,
                'valid_until'  => $i % 8 === 0 ? null : $this->shift(($i % 5 - 3) * 30 - $i % 4),
            ]);
            if ($i % 4 === 0) {
                self::insert(EvidenceRecurrence::getTable(), [
                    'plugin_grcmanager_evidences_id' => $evidence, 'period_unit' => 'month', 'period_count' => 3,
                    'last_collected'                 => $i % 3 === 0 ? null : $this->shift(-($i % 300)),
                ]);
            }
        }
        // Validité restée d'un élément supprimé, document toujours lié.
        $document = self::insert(Document::getTable(), ['name' => 'Orpheline', 'entities_id' => 0]);
        $orphan = ['itemtype' => Control::class, 'items_id' => 99999999, 'documents_id' => $document];
        self::insert(Document_Item::getTable(), $orphan);
        self::insert(Evidence::getTable(), $orphan + ['entities_id' => 0, 'valid_until' => $this->shift(-10)]);
    }

    private function computers(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $id = self::insert(Computer::getTable(), $this->entity($i) + [
                'name'                  => "poste-$i",
                'is_dynamic'            => $i % 2,
                'last_inventory_update' => $this->shift(-($i % 90)) . ' 08:00:00',
            ]);
            if ($i % 3 === 0) {
                self::insert('glpi_itemantiviruses', [
                    'itemtype' => Computer::class, 'items_id' => $id, 'name' => 'Antivirus',
                    'is_active' => $i % 2, 'is_uptodate' => 1,
                ]);
            }
        }
    }
}
