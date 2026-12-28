<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\IncidentCopy;
use GlpiPlugin\Grcmanager\Services\Incident\IncidentPhases;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1947 : champs repris ou non par la copie d'un incident de sécurité.
 */
final class IncidentCopyTest extends TestCase
{
    /** Retirés par GLPI lui-même (Clonable::cleanCloneInput()). */
    private const REMOVED_BY_GLPI = ['id', 'date_mod', 'date_creation'];

    /** Décrivent l'incident : repris par la copie. */
    private const KEPT = [
        'name', 'entities_id', 'is_recursive', 'content', 'urgency', 'impact', 'priority', 'itilcategories_id',
        'impact_content', 'control_list_content', 'rollback_plan_content', 'locations_id',
        'plugin_grcmanager_secincidenttemplates_id', 'category', 'severity', 'cia_impact',
        'plugin_grcmanager_risks_id', 'source', 'is_exercise',
        // Régimes auxquels l'incident est soumis : gardés, pour ne pas faire oublier une notification.
        'nis2_applicable', 'personal_data_breach', 'cra_report_type', 'cra_product',
        'ai_act_case', 'ai_act_role', 'ai_act_annex', 'plugin_grcmanager_aisystems_id',
    ];

    public function testTheCopyKeepsTheDescriptionAndDropsWhatBelongsToTheOriginal(): void
    {
        self::assertSame(
            ['name' => 'Fictif', 'severity' => 'major', 'nis2_applicable' => 1, 'is_exercise' => 1],
            IncidentCopy::prepare([
                'name' => 'Fictif', 'reference' => 'SEC-2026-0014', 'severity' => 'major', 'status' => 6,
                'date' => '2026-01-02 08:00:00', 'closedate' => '2026-01-03 08:00:00', 'root_cause' => 'x',
                'nis2_applicable' => 1, 'nis2_notification_at' => '2026-01-02 09:00:00', 'is_exercise' => 1,
                'dora_major' => 1, 'dora_classified_at' => '2026-01-02 09:00:00',
                'regulatory_alerts' => '["nis2_notification:overdue"]',
            ])
        );
    }

    public function testEveryDeadlineStartAndPhaseIsReset(): void
    {
        $dates = array_merge(
            array_column(RegulatoryDeadlines::DEADLINES, 2),
            RegulatoryDeadlines::START_FIELDS,
            array_values(IncidentPhases::PHASES)
        );

        self::assertSame([], array_diff($dates, IncidentCopy::resetFields()));
    }

    /** Une colonne ajoutée à la table sans choix pour la copie fait échouer ce test. */
    public function testEveryColumnOfTheTableHasAChoice(): void
    {
        $columns = self::installedColumns();
        self::assertGreaterThan(60, count($columns), 'Lecture de l\'installeur à revoir.');
        $known = array_merge(IncidentCopy::resetFields(), self::KEPT, self::REMOVED_BY_GLPI);

        self::assertSame(
            [],
            array_values(array_diff($columns, $known)),
            'Colonnes sans choix : à remettre à zéro (IncidentCopy) ou à garder (KEPT de ce test).'
        );
        self::assertSame([], array_values(array_diff($known, $columns)), 'Colonnes absentes de la table.');
        self::assertSame([], array_values(array_intersect(IncidentCopy::resetFields(), self::KEPT)));
    }

    /**
     * Colonnes de la table des incidents, lues dans l'installeur (sans GLPI ni base).
     *
     * @return list<string>
     */
    private static function installedColumns(): array
    {
        $install = dirname(__DIR__, 4) . '/src/Install/';
        $installer = (string) file_get_contents($install . 'Installer.php');
        $aiAct = (string) file_get_contents($install . 'AiActIncidentFields.php');
        $columns = [];
        $keys = '/^\s*\'(\w+)\'\s*=>/m';
        $table = '/CREATE TABLE `" \. self::SECURITY_INCIDENTS_TABLE \. "` \((.*?)PRIMARY KEY/s';
        $blocks = [
            [$installer, $table, '/^\s*`(\w+)`/m'],
            [$installer, '/\$incidentColumns = \[(.*?)\n\s*\];/s', $keys],
            [$aiAct, '/\$columns = \[(.*?)\n\s*\];/s', $keys],
        ];
        foreach ($blocks as [$code, $block, $name]) {
            self::assertSame(1, preg_match($block, $code, $found), 'Bloc introuvable : ' . $block);
            preg_match_all($name, $found[1], $names);
            self::assertNotSame([], $names[1], 'Aucune colonne lue : ' . $block);
            array_push($columns, ...$names[1]);
        }
        // Colonnes ajoutées une par une aux anciennes installations.
        preg_match_all('/addField\(self::SECURITY_INCIDENTS_TABLE, \'(\w+)\'/', $installer, $names);
        array_push($columns, ...$names[1]);

        return array_values(array_unique($columns));
    }
}
