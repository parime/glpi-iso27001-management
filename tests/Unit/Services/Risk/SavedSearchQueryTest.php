<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\SavedSearchQuery;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1184 : seuls les critères et la corbeille d'une recherche enregistrée sont repris ; les
 * types cités par des critères « méta » sont relevés pour en exiger le droit de lecture.
 */
final class SavedSearchQueryTest extends TestCase
{
    public function testOnlyCriteriaAndTrashAreKept(): void
    {
        $params = SavedSearchQuery::params(http_build_query([
            'criteria'        => [['field' => 1, 'searchtype' => 'contains', 'value' => 'srv']],
            'is_deleted'      => 1,
            'display_type'    => 2,
            'export_all'      => 1,
            'search_provider' => 'Evil\Provider',
            'list_limit'      => 100000,
        ]));
        self::assertNotNull($params);
        self::assertSame(['criteria', 'metacriteria', 'is_deleted'], array_keys($params));
        self::assertSame(1, $params['is_deleted']);
        self::assertSame('srv', $params['criteria'][0]['value']);
    }

    public function testUnreadableQueriesAreRefused(): void
    {
        self::assertNull(SavedSearchQuery::params('criteria=abc'));
        $deep = ['field' => 1, 'searchtype' => 'contains', 'value' => 'x'];
        for ($i = 0; $i < SavedSearchQuery::MAX_DEPTH + 2; $i++) {
            $deep = ['link' => 'AND', 'criteria' => [$deep]];
        }
        self::assertNull(SavedSearchQuery::params(http_build_query(['criteria' => [$deep]])));
        self::assertSame(
            ['criteria' => [], 'metacriteria' => [], 'is_deleted' => 0],
            SavedSearchQuery::params('')
        );
    }

    public function testMetaItemtypesAreCollectedAtAnyDepth(): void
    {
        $params = SavedSearchQuery::params(http_build_query([
            'criteria'     => [
                ['field' => 1, 'searchtype' => 'contains', 'value' => 'a'],
                ['link' => 'AND', 'criteria' => [
                    ['meta' => 1, 'itemtype' => 'Software', 'field' => 1, 'searchtype' => 'contains', 'value' => 'b'],
                ]],
                ['itemtype' => 'Ticket', 'field' => 1, 'searchtype' => 'contains', 'value' => 'c'],
            ],
            'metacriteria' => [['itemtype' => 'Monitor', 'field' => 1, 'searchtype' => 'contains', 'value' => 'd']],
        ]));
        self::assertNotNull($params);
        self::assertSame(['Software', 'Ticket', 'Monitor'], SavedSearchQuery::metaItemtypes($params));
    }

    public function testAnUnreadableItemtypeBecomesEmpty(): void
    {
        $params = SavedSearchQuery::params(http_build_query([
            'criteria' => [['meta' => 1, 'itemtype' => ['Software'], 'field' => 1, 'value' => 'b']],
        ]));
        self::assertNotNull($params);
        self::assertSame([''], SavedSearchQuery::metaItemtypes($params));
    }
}
