<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration\Fake;

/**
 * Issue #1198 : imitation de la classe de risque du plugin ERM (GlpiPlugin\Erm\Risk) pour les
 * tests : find() rend des lignes fictives, canView() et canViewItem() suivent les réglages du test.
 * Aucune table : rien n'est lu ni écrit en base.
 */
final class FakeErmRisk extends \CommonDBTM
{
    /** @var list<array<string, mixed>> */
    public static array $rows = [];

    public static bool $canView = true;

    public static bool $fail = false;

    /** @var array<string, mixed> */
    public static array $lastCriteria = [];

    public static function resetFake(): void
    {
        self::$rows = [];
        self::$canView = true;
        self::$fail = false;
        self::$lastCriteria = [];
    }

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_erm_risks';
    }

    public static function canView(): bool
    {
        return self::$canView;
    }

    /** Un risque marqué « hidden » n'est pas visible (droit « ses propres risques » par exemple). */
    public function canViewItem(): bool
    {
        return empty($this->fields['hidden']);
    }

    public function find($condition = [], $order = [], $limit = null): array
    {
        if (self::$fail) {
            throw new \RuntimeException('Lecture impossible');
        }
        self::$lastCriteria = (array) $condition;
        $rows = [];
        foreach (self::$rows as $row) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    public static function getSearchURL($full = true)
    {
        return '/plugins/erm/front/risk.php';
    }

    public static function getFormURLWithID($id = 0, $full = true)
    {
        return '/plugins/erm/front/risk.form.php?id=' . (int) $id;
    }
}
