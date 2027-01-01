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

use CommonDBTM;
use Glpi\Search\SearchOption;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ChoiceSearch;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Risk;

/**
 * Filtres des registres sur une valeur choisie. « Statut » d'un risque, d'une mesure ou d'un audit se
 * filtrait par un champ de texte comparé à la clé enregistrée : « contient Ouvert » ne trouvait rien.
 * Et le choix vide (« Aucune décision ») ne filtrait pas du tout.
 */
final class ChoiceSearchTest extends GrcmanagerIntegrationTestCase
{
    /** Toute liste de valeurs proposée par un type du plugin se choisit dans une liste, choix vide compris. */
    public function testEveryListOfValuesIsOfferedAsAList(): void
    {
        $missing = $ignored = [];
        $checked = 0;
        foreach ((array) glob(dirname(__DIR__, 2) . '/src/*.php') as $file) {
            $class = 'GlpiPlugin\\Grcmanager\\' . basename((string) $file, '.php');
            if (!is_subclass_of($class, CommonDBTM::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            foreach ((new $class())->rawSearchOptions() as $option) {
                if (($option['datatype'] ?? '') !== 'specific' || ($option['nosearch'] ?? false)) {
                    continue;
                }
                $select = (string) $class::getSpecificValueToSelect(
                    $option['field'],
                    'criteria[0][value]',
                    '',
                    ['searchopt' => $option, 'display' => false]
                );
                if (!str_contains($select, '<option')) {
                    continue;
                }
                $checked++;
                $name = $class . ' ' . $option['id'] . ' ' . $option['field'];
                if (!isset(SearchOption::getActionsFor($class, (int) $option['id'])['equals'])) {
                    $missing[] = $name;
                }
                if (preg_match('/<option[^>]*value=(""|\'\')/', $select) === 1) {
                    $ignored[] = $name;
                }
            }
        }
        $this->assertGreaterThan(50, $checked);
        $this->assertSame([], $missing, 'Options sans « est »');
        $this->assertSame([], $ignored, 'Choix vides que GLPI ignore (ChoiceSearch::select())');
    }

    public function testEmptyChoiceFiltersTheList(): void
    {
        $none = $this->create(Risk::class, ['treatment' => '']);
        $mitigated = $this->create(Risk::class, ['treatment' => 'mitigate']);

        $this->assertSame([$none], $this->found(Risk::class, 6, 'equals', ChoiceSearch::NONE, [$none, $mitigated]));
        $found = $this->found(Risk::class, 6, 'notequals', ChoiceSearch::NONE, [$none, $mitigated]);
        $this->assertSame([$mitigated], $found);
        $this->assertSame([$mitigated], $this->found(Risk::class, 6, 'equals', 'mitigate', [$none, $mitigated]));
        // Hors d'un formulaire de recherche (action en masse), la valeur reste vide.
        $this->assertSame(['' => 'x'], ChoiceSearch::choices('treatment', ['' => 'x']));
        $this->assertStringContainsString(ChoiceSearch::NONE, AiSystem::categorySearchUrl(''));
    }

    public function testValueIsFoundInsideAStoredList(): void
    {
        $both = $this->create(Audit::class, ['risk_categories' => ['confidentiality', 'integrity']]);
        $one = $this->create(Audit::class, ['risk_categories' => ['integrity']]);
        $ids = [$both, $one];
        $this->assertSame([$both], $this->found(Audit::class, 6, 'equals', 'confidentiality', $ids));
        $this->assertSame([$both, $one], $this->found(Audit::class, 6, 'equals', 'integrity', $ids));
        $this->assertSame([$one], $this->found(Audit::class, 6, 'notequals', 'confidentiality', $ids));

        [$first, $second] = array_slice(array_keys(ProcessingActivity::getDataSubjects()), 0, 2);
        $activity = $this->create(ProcessingActivity::class, ['data_subjects' => [$first]]);
        $this->assertSame([$activity], $this->found(ProcessingActivity::class, 7, 'equals', $first, [$activity]));
        $this->assertSame([], $this->found(ProcessingActivity::class, 7, 'equals', $second, [$activity]));
        $this->assertSame([$activity], $this->found(ProcessingActivity::class, 7, 'notequals', $second, [$activity]));
    }

    /**
     * @param class-string<CommonDBTM> $class
     * @param array<string, mixed>     $input
     */
    private function create(string $class, array $input): int
    {
        $item = new $class();
        $name = 'PHPUnit filtre ' . bin2hex(random_bytes(4));
        $id = (int) $item->add(['name' => $name, 'title' => $name, 'entities_id' => 0] + $input);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param class-string<CommonDBTM> $class
     * @param list<int>                $among
     *
     * @return list<int>
     */
    private function found(string $class, int $option, string $type, string $value, array $among): array
    {
        $data = \Search::getDatas($class, [
            'criteria'   => [['field' => $option, 'searchtype' => $type, 'value' => $value]],
            'list_limit' => 100000,
            'reset'      => 'reset',
        ]);
        $ids = array_map('intval', array_column($data['data']['rows'] ?? [], 'id'));

        return array_values(array_intersect($among, $ids));
    }
}
