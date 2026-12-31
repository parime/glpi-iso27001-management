<?php

/**
 * Issue 2042 : gros jeu de données fictif, pour mesurer les écrans du plugin dans une grande organisation.
 *
 * À lancer à la main, sur une instance GLPI JETABLE (jamais en CI, jamais en production) :
 *   php plugins/grcmanager/tests/security/volume/seed.php [facteur]   remplace le jeu précédent
 *   php plugins/grcmanager/tests/security/volume/seed.php purge       retire tout ce qui a été créé
 *
 * Facteur 1 (par défaut) : 50 entités, 5 000 postes, 3 000 risques, 372 mesures (4 déclarations
 * d'applicabilité), 2 000 incidents, 5 000 preuves, 500 fournisseurs, 1 000 politiques et 20 000 accusés
 * de lecture, 20 000 vulnérabilités de logiciels et 20 000 de postes. Tirage reproductible.
 *
 * Deux comptes (mot de passe : variable GRC_VOLUME_PASSWORD, sinon « volume ») : « volume-admin »
 * (super-administrateur, racine) et « volume-filiale » (tous les droits du plugin, filiale 1 et ses sites).
 */

use GlpiPlugin\Grcmanager as Grc;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('memory_limit', '1G');

/**
 * Lignes insérées par lots ; les plages d'identifiants créées sont gardées dans la configuration, pour
 * que la purge ne retire que ce que le script a créé, même après un arrêt brutal.
 */
final class VolumeSeed
{
    private const CONTEXT = 'grcmanager_volume_seed';
    private const BATCH = 500;

    /** @var list<array{string, int, int}> */
    private array $ranges = [];

    public function __construct(public readonly string $now)
    {
        $saved = Config::getConfigurationValues(self::CONTEXT)['ranges'] ?? '[]';
        $this->ranges = json_decode((string) $saved, true) ?: [];
    }

    public static function own(string $table): string
    {
        return str_starts_with($table, 'glpi_') ? $table : 'glpi_plugin_grcmanager_' . $table;
    }

    /**
     * @param list<array<string, mixed>> $rows toutes avec les mêmes colonnes
     * @return list<int> identifiants, dans l'ordre
     */
    public function insert(string $table, array $rows): array
    {
        global $DB;

        $table = self::own($table);
        if ($rows === []) {
            return [];
        }
        $dates = array_filter(
            ['date_creation' => $this->now, 'date_mod' => $this->now],
            static fn (string $field): bool => $DB->fieldExists($table, $field),
            ARRAY_FILTER_USE_KEY
        );
        $first = 1 + (int) ($DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => $table])->current()['last'] ?? 0);
        $this->remember($table, $first, $first + count($rows) - 1);
        $ids = [];
        foreach (array_chunk($rows, self::BATCH) as $batch) {
            $values = [];
            foreach ($batch as $row) {
                $id = $first + count($ids);
                $ids[] = $id;
                $row = ['id' => $id] + $row + $dates;
                $values[] = '(' . implode(',', array_map(
                    static fn ($value): string => $value === null ? 'NULL' : (string) $DB->quoteValue($value),
                    $row
                )) . ')';
            }
            $columns = implode(',', array_map($DB->quoteName(...), array_keys($row)));
            $DB->doQuery('INSERT INTO ' . $DB->quoteName($table) . " ($columns) VALUES " . implode(',', $values));
        }
        printf("%-60s %7d\n", $table, count($rows));

        return $ids;
    }

    private function remember(string $table, int $from, int $to): void
    {
        $this->ranges[] = [$table, $from, $to];
        Config::setConfigurationValues(self::CONTEXT, ['ranges' => json_encode($this->ranges)]);
    }

    public function purge(): void
    {
        global $DB;

        foreach (array_reverse($this->ranges) as [$table, $from, $to]) {
            if ($DB->tableExists($table)) {
                $DB->delete($table, [['id' => ['>=', $from]], ['id' => ['<=', $to]]]);
            }
        }
        $this->ranges = [];
        Config::deleteConfigurationValues(self::CONTEXT, ['ranges']);
    }
}

global $DB, $GLPI_CACHE;

$argument = $argv[1] ?? '1';
$now = date('Y-m-d H:i:s');
$seed = new VolumeSeed($now);
$seed->purge();
$GLPI_CACHE->clear();
if ($argument === 'purge') {
    echo "Jeu de données retiré.\n";
    exit(0);
}
$factor = max(0.01, (float) $argument);
$n = static fn (int $count): int => max(1, (int) round($count * $factor));
mt_srand(20190);
$day = static fn (int $from, int $to): string => date('Y-m-d', strtotime(mt_rand($from, $to) . ' days'));
$pick = static fn (array $values): mixed => $values[mt_rand(0, count($values) - 1)];
$level = static fn (int $p, int $i): string => match (true) {
    $p * $i >= 15 => 'critical', $p * $i >= 9 => 'high', $p * $i >= 4 => 'medium', default => 'low',
};

// 50 entités : 5 filiales et leurs 9 sites, le parc et les registres répartis entre toutes.
$subsidiaries = [];
$sites = [];
for ($i = 1; $i <= 5; $i++) {
    $subsidiaries[$i] = $seed->insert('glpi_entities', [[
        'name' => "Volume - filiale $i", 'completename' => "Root entity > Volume - filiale $i",
        'entities_id' => 0, 'level' => 2, 'sons_cache' => null, 'ancestors_cache' => null,
    ]])[0];
    $rows = [];
    for ($j = 1; $j <= 9; $j++) {
        $rows[] = [
            'name' => "Volume - site $i.$j",
            'completename' => "Root entity > Volume - filiale $i > Volume - site $i.$j",
            'entities_id' => $subsidiaries[$i], 'level' => 3, 'sons_cache' => null, 'ancestors_cache' => null,
        ];
    }
    $sites = array_merge($sites, $seed->insert('glpi_entities', $rows));
}
$DB->update('glpi_entities', ['sons_cache' => null, 'ancestors_cache' => null], [new \Glpi\DBAL\QueryExpression('true')]);
$entities = array_merge(array_values($subsidiaries), $sites);
$entityOf = static fn (int $i): int => $entities[$i % count($entities)];

// Personnes et comptes de mesure.
$rows = [];
for ($i = 0; $i < $n(2000); $i++) {
    $rows[] = [
        'name' => sprintf('volume-%05d', $i), 'realname' => "Nom$i", 'firstname' => 'Prénom', 'is_active' => 1,
        'entities_id' => $entityOf($i),
    ];
}
$users = $seed->insert('glpi_users', $rows);
$rights = array_fill_keys(array_column(iterator_to_array($DB->request([
    'SELECT' => ['name'], 'DISTINCT' => true, 'FROM' => 'glpi_profilerights',
    'WHERE'  => ['name' => ['LIKE', 'plugin_grcmanager%']],
])), 'name'), ALLSTANDARDRIGHT);
$rights['plugin_grcmanager_securityincident'] = ALLSTANDARDRIGHT | CommonITILObject::READALL | CommonITILObject::READMY;
foreach (
    ['computer', 'contract', 'supplier', 'user', 'document', 'software', 'dashboard', 'appliance', 'license',
        'infocom', 'contact_enterprise', 'entity', 'group', 'config'] as $right
) {
    $rights[$right] = READ;
}
unset($rights['config']);
$rights['ticket'] = Ticket::READALL;
$rights['change'] = CommonITILObject::READALL;
$profile = $seed->insert('glpi_profiles', [['name' => 'Volume - GRC filiale', 'interface' => 'central']])[0];
$rows = [];
foreach ($rights as $right => $value) {
    $rows[] = ['profiles_id' => $profile, 'name' => $right, 'rights' => $value];
}
$seed->insert('glpi_profilerights', $rows);
$password = Auth::getPasswordHash(getenv('GRC_VOLUME_PASSWORD') ?: 'volume');
$accounts = [];
foreach (['volume-admin' => [4, 0], 'volume-filiale' => [$profile, $subsidiaries[1]]] as $login => [$profileId, $entity]) {
    $accounts[] = $account = $seed->insert('glpi_users', [[
        'name' => $login, 'password' => $password, 'password_last_update' => $now, 'is_active' => 1,
        'authtype' => Auth::DB_GLPI, 'entities_id' => $entity, 'profiles_id' => $profileId, 'language' => 'fr_FR',
    ]])[0];
    $seed->insert('glpi_profiles_users', [[
        'users_id' => $account, 'profiles_id' => $profileId, 'entities_id' => $entity, 'is_recursive' => 1,
        'is_default_profile' => 1,
    ]]);
}
$rows = [];
foreach ($users as $i => $user) {
    $rows[] = [
        'users_id' => $user, 'profiles_id' => $i % 10 === 0 ? $profile : 1, 'entities_id' => $entityOf($i),
        'is_recursive' => 0,
    ];
}
$seed->insert('glpi_profiles_users', $rows);

// Parc : postes, fournisseurs, logiciels installés.
$rows = [];
for ($i = 0; $i < $n(5000); $i++) {
    $rows[] = [
        'name' => sprintf('VOL-PC-%05d', $i), 'serial' => sprintf('VOLSN%07d', $i), 'entities_id' => $entityOf($i),
        'users_id' => $users[$i % count($users)], 'last_inventory_update' => $day(-60, 0) . ' 08:00:00',
    ];
}
$computers = $seed->insert('glpi_computers', $rows);
$rows = [];
for ($i = 0; $i < $n(500); $i++) {
    $rows[] = [
        'name' => sprintf('Volume - fournisseur %03d', $i), 'entities_id' => $i % 5 === 0 ? 0 : $entityOf($i),
        'is_recursive' => 1, 'is_active' => 1,
    ];
}
$suppliers = $seed->insert('glpi_suppliers', $rows);
$products = [];
$softwares = [];
$aliases = [];
$cpes = [];
$next = 1 + (int) ($DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => VolumeSeed::own('canonicalproducts')])
    ->current()['last'] ?? 0);
for ($i = 0; $i < $n(400); $i++) {
    $products[] = ['manufacturer' => "volume_editeur_$i", 'product' => "volume_produit_$i"];
    $softwares[] = ['name' => sprintf('Volume logiciel %03d', $i), 'entities_id' => 0, 'is_recursive' => 1];
    $aliases[] = [
        'alias' => sprintf('Volume logiciel %03d', $i), 'plugin_grcmanager_canonicalproducts_id' => $next + $i,
    ];
    $cpes[] = [
        'cpe' => "cpe:2.3:a:volume_editeur_$i:volume_produit_$i:-:*:*:*:*:*:*:*",
        'plugin_grcmanager_canonicalproducts_id' => $next + $i,
    ];
}
$products = $seed->insert('canonicalproducts', $products);
$softwares = $seed->insert('glpi_softwares', $softwares);
$seed->insert('productaliases', $aliases);
$seed->insert('cpereferences', $cpes);
$rows = [];
foreach ($softwares as $software) {
    foreach (['1.0', '1.1', '2.0', '2.1', '3.0'] as $version) {
        $rows[] = ['softwares_id' => $software, 'name' => $version, 'entities_id' => 0, 'is_recursive' => 1];
    }
}
$versions = $seed->insert('glpi_softwareversions', $rows);
$rows = [];
foreach ($computers as $i => $computer) {
    for ($j = 0; $j < 20; $j++) {
        $rows[] = [
            'items_id' => $computer, 'itemtype' => 'Computer', 'entities_id' => $entityOf($i),
            'softwareversions_id' => $versions[(5 * (($i * 7 + $j * 13) % count($softwares)) + $j % 5) % count($versions)],
        ];
    }
}
$seed->insert('glpi_items_softwareversions', $rows);

// 4 000 CVE : 20 000 couples produit, version, CVE ; 20 000 constats de postes ; délais de correction.
$cves = [];
$signals = [];
$enrichments = [];
for ($i = 0; $i < $n(4000); $i++) {
    $cves[] = $cve = sprintf('CVE-2099-%05d', $i);
    $signals[] = [
        'cve_id' => $cve, 'is_kev' => (int) ($i % 50 === 0), 'epss' => round(mt_rand(0, 1000) / 1000, 3),
        'epss_percentile' => round(mt_rand(0, 1000) / 1000, 3),
    ];
    $score = mt_rand(20, 100) / 10;
    $enrichments[] = [
        'cve_id' => $cve, 'cvss_score' => $score, 'fetch_status' => 'ok', 'fetched_at' => $now,
        'severity' => $score >= 9 ? 'CRITICAL' : ($score >= 7 ? 'HIGH' : ($score >= 4 ? 'MEDIUM' : 'LOW')),
        'description' => "Vulnérabilité fictive $i", 'published_at' => $day(-700, -1) . ' 00:00:00',
    ];
}
$seed->insert('cvesignals', $signals);
$seed->insert('cveenrichments', $enrichments);
$perProduct = intdiv(count($cves), count($products));
$park = [];
$checks = [];
$remediations = [];
foreach ($products as $i => $product) {
    foreach (['1.0', '1.1', '2.0', '2.1', '3.0'] as $version) {
        $checks[] = [
            'plugin_grcmanager_canonicalproducts_id' => $product, 'version' => $version, 'status' => 'ok',
            'cve_count' => $perProduct, 'checked_at' => $now,
        ];
        for ($j = 0; $j < $perProduct; $j++) {
            $park[] = [
                'plugin_grcmanager_canonicalproducts_id' => $product, 'version' => $version,
                'cve_id' => $cves[$i * $perProduct + $j],
            ];
        }
    }
    for ($j = 0; $j < $perProduct; $j++) {
        $seen = $day(-200, -1);
        $remediations[] = [
            'plugin_grcmanager_canonicalproducts_id' => $product, 'cve_id' => $cves[$i * $perProduct + $j],
            'date_first_seen' => $seen, 'date_start' => $seen, 'date_last_seen' => date('Y-m-d'),
            'date_fixed' => $j % 3 === 0 ? date('Y-m-d') : null, 'level' => $pick(['critical', 'high', 'medium', 'low']),
            'date_level' => $seen,
        ];
    }
}
$seed->insert('parkcves', $park);
$seed->insert('parkversionchecks', $checks);
$seed->insert('parkcveremediations', $remediations);
$rows = [];
foreach ($computers as $i => $computer) {
    for ($j = 0; $j < 4; $j++) {
        $score = mt_rand(20, 100) / 10;
        $rows[] = [
            'entities_id' => $entityOf($i), 'computers_id' => $computer, 'cve_id' => $cves[($i * 4 + $j * 7) % count($cves)],
            'sources' => 'defender', 'applications' => '["Volume logiciel"]', 'score' => $score,
            'level' => $score >= 9 ? 'critical' : ($score >= 7 ? 'high' : ($score >= 4 ? 'medium' : 'low')),
            'is_critical' => (int) ($score >= 9), 'date_first_seen' => $day(-200, -1), 'date_start' => $day(-200, -1),
            'date_last_seen' => date('Y-m-d'), 'date_fixed' => $j === 3 ? date('Y-m-d') : null,
        ];
    }
}
$seed->insert('endpointvulnerabilities', $rows);
$devices = [];
$classifications = [];
foreach ($computers as $i => $computer) {
    $devices[] = [
        'entities_id' => $entityOf($i), 'source' => 'intune', 'device_key' => "volume-$i",
        'name' => sprintf('VOL-PC-%05d', $i), 'computers_id' => $computer, 'is_encrypted' => (int) ($i % 7 !== 0),
        'compliance' => $i % 6 === 0 ? 'noncompliant' : 'compliant', 'date_last_sync' => $now, 'date_import' => $now,
    ];
    $classifications[] = [
        'itemtype' => 'Computer', 'items_id' => $computer, 'confidentiality' => $pick(['low', 'medium', 'high']),
        'integrity' => $pick(['low', 'medium', 'high']), 'availability' => $pick(['low', 'medium', 'high']),
    ];
}
$seed->insert('endpointdevices', $devices);
$seed->insert('assetclassifications', $classifications);

// Quatre déclarations d'applicabilité : la commune et celles des filiales 1 à 3.
$catalogue = iterator_to_array($DB->request([
    'SELECT' => ['code', 'theme'], 'FROM' => VolumeSeed::own('controls'), 'WHERE' => ['entities_id' => 0],
]), false);
$own = [];
foreach ([1, 2, 3] as $i) {
    $rows = [];
    foreach ($catalogue as $j => $control) {
        $rows[] = [
            'entities_id' => $subsidiaries[$i], 'is_recursive' => 1, 'code' => $control['code'],
            'theme' => $control['theme'], 'applicability' => $j % 15 === 0 ? 'no' : 'yes',
            'justification' => 'Justification fictive', 'is_reviewed' => 1,
            'implementation_status' => $pick(['not_started', 'in_progress', 'implemented', 'implemented']),
            'test_frequency_months' => $j % 4 === 0 ? 12 : 0,
        ];
    }
    $own[$subsidiaries[$i]] = $seed->insert('controls', $rows);
}
$common = array_map('intval', array_column(iterator_to_array($DB->request([
    'SELECT' => ['id'], 'FROM' => VolumeSeed::own('controls'), 'WHERE' => ['entities_id' => 0],
]), false), 'id'));
$controls = array_merge($common, ...array_values($own));

// Risques, liens, traitements, revues.
$scale = ['rare' => 1, 'unlikely' => 2, 'possible' => 3, 'likely' => 4, 'almost_certain' => 5];
$impacts = ['negligible' => 1, 'low' => 2, 'medium' => 3, 'high' => 4, 'critical' => 5];
$categories = array_keys(Grc\Risk::builtinCategories());
$rows = [];
for ($i = 0; $i < $n(3000); $i++) {
    $p = $pick(array_keys($scale));
    $c = $pick(array_keys($impacts));
    $rows[] = [
        'title' => sprintf('Volume - risque %04d', $i), 'entities_id' => $i % 25 === 0 ? 0 : $entityOf($i),
        'is_recursive' => (int) ($i % 50 === 0), 'description' => 'Risque fictif', 'category' => $pick($categories),
        'probability' => $p, 'impact' => $c, 'risk_level' => $level($scale[$p], $impacts[$c]),
        'computed_score' => $scale[$p] * $impacts[$c], 'residual_level' => $i % 3 === 0 ? '' : 'low',
        'treatment' => $pick(['', 'mitigate', 'mitigate', 'accept', 'transfer']),
        'users_id' => $i % 4 === 0 ? $accounts[$i % 8 === 0 ? 0 : 1] : $users[$i % count($users)],
        'review_date' => $day(-120, 240), 'status' => $pick(['identified', 'in_treatment', 'accepted', 'closed']),
    ];
}
$risks = $seed->insert('risks', $rows);
$items = [];
$links = [];
$actions = [];
$reviews = [];
foreach ($risks as $i => $risk) {
    $entity = $i % 25 === 0 ? 0 : $entityOf($i);
    $items[] = [
        'plugin_grcmanager_risks_id' => $risk, 'itemtype' => 'Computer', 'items_id' => $computers[$i % count($computers)],
    ];
    if ($i % 5 === 0) {
        $items[] = [
            'plugin_grcmanager_risks_id' => $risk, 'itemtype' => 'Supplier',
            'items_id' => $suppliers[$i % count($suppliers)],
        ];
    }
    foreach (array_unique([$i % count($controls), ($i * 3 + 1) % count($controls)]) as $index) {
        $links[] = ['plugin_grcmanager_risks_id' => $risk, 'plugin_grcmanager_controls_id' => $controls[$index]];
    }
    for ($j = 0; $j < 2; $j++) {
        $actions[] = [
            'entities_id' => $entity, 'plugin_grcmanager_risks_id' => $risk, 'description' => "Action fictive $i.$j",
            'users_id' => $i % 20 === 0 ? $accounts[1] : $users[$i % count($users)], 'due_date' => $day(-90, 180),
            'status' => $pick(['planned', 'in_progress', 'done']), 'cost' => mt_rand(100, 9000),
        ];
        $reviews[] = [
            'entities_id' => $entity, 'plugin_grcmanager_risks_id' => $risk, 'date_review' => $day(-400, -1) . ' 10:00:00',
            'probability' => 'possible', 'impact' => 'medium', 'risk_level' => 'medium', 'computed_score' => 9,
            'status' => 'identified', 'users_id' => $users[$i % count($users)],
        ];
    }
}
$seed->insert('risks_items', $items);
$seed->insert('controls_risks', $links);
$seed->insert('risktreatmentactions', $actions);
$seed->insert('riskreviews', $reviews);
$rows = [];
foreach ($suppliers as $i => $supplier) {
    for ($j = 0; $j < 2; $j++) {
        $rows[] = [
            'entities_id' => $entityOf($i), 'is_recursive' => 0, 'suppliers_id' => $supplier,
            'title' => "Volume - risque fournisseur $i.$j", 'risk_level' => $pick(['low', 'medium', 'high', 'critical']),
            'computed_score' => mt_rand(1, 25), 'review_date' => $day(-90, 200), 'users_id' => $users[$i % count($users)],
            'status' => $pick(['identified', 'in_treatment', 'accepted', 'closed']),
        ];
    }
}
$supplierRisks = $seed->insert('supplierrisks', $rows);
$rows = [];
$certifications = [];
foreach ($suppliers as $i => $supplier) {
    $rows[] = ['suppliers_id' => $supplier, 'score' => mt_rand(0, 100), 'tier' => $pick(['critical', 'important', 'standard'])];
    $certifications[] = [
        'entities_id' => $entityOf($i), 'suppliers_id' => $supplier, 'type' => 'iso27001', 'name' => 'Certificat fictif',
        'issue_date' => $day(-900, -300), 'valid_until' => $day(-100, 700),
    ];
}
$seed->insert('suppliercriticalities', $rows);
$seed->insert('suppliercertifications', $certifications);

// Incidents, acteurs, éléments, tâches.
$rows = [];
for ($i = 0; $i < $n(2000); $i++) {
    $opened = $day(-700, -1) . ' 09:00:00';
    $closed = $i % 5 !== 0;
    $rows[] = [
        'name' => sprintf('Volume - incident %04d', $i), 'entities_id' => $entityOf($i), 'date' => $opened,
        'status' => $closed ? CommonITILObject::CLOSED : $pick([1, 2, 4]), 'content' => 'Incident fictif',
        'solvedate' => $closed ? date('Y-m-d H:i:s', strtotime("$opened +2 days")) : null,
        'closedate' => $closed ? date('Y-m-d H:i:s', strtotime("$opened +5 days")) : null,
        'urgency' => 3, 'impact' => 3, 'priority' => 3, 'users_id_recipient' => $users[$i % count($users)],
        'category' => $pick(['malware', 'phishing', 'other']), 'severity' => $pick(['minor', 'major', 'critical']),
        'plugin_grcmanager_risks_id' => $risks[$i % count($risks)], 'reference' => sprintf('VOL-%05d', $i),
        'personal_data_breach' => (int) ($i % 40 === 0), 'nis2_applicable' => (int) ($i % 20 === 0),
    ];
}
$incidents = $seed->insert('securityincidents', $rows);
$actors = [];
$items = [];
$tasks = [];
$incidentCves = [];
foreach ($incidents as $i => $incident) {
    $key = ['plugin_grcmanager_securityincidents_id' => $incident];
    $actors[] = $key + ['users_id' => $users[$i % count($users)], 'type' => CommonITILActor::REQUESTER];
    $actors[] = $key + ['users_id' => $i % 30 === 0 ? $accounts[1] : $users[$i % count($users)], 'type' => CommonITILActor::ASSIGN];
    $items[] = $key + ['itemtype' => 'Computer', 'items_id' => $computers[$i % count($computers)]];
    for ($j = 0; $j < 3; $j++) {
        $tasks[] = $key + [
            'content' => "Tâche fictive $j", 'state' => $j === 0 ? 1 : 2, 'users_id' => $users[$i % count($users)],
            'users_id_tech' => $users[($i + $j) % count($users)], 'date' => $now, 'actiontime' => 3600,
        ];
    }
    $incidentCves[] = $key + ['cve_id' => $cves[$i % count($cves)]];
}
$seed->insert('securityincidents_users', $actors);
$seed->insert('securityincidents_items', $items);
$seed->insert('securityincidenttasks', $tasks);
$seed->insert('securityincidentcves', $incidentCves);

// Audits, non-conformités, tests, dérogations.
$rows = [];
for ($i = 0; $i < $n(200); $i++) {
    $rows[] = [
        'title' => sprintf('Volume - audit %03d', $i), 'entities_id' => $entityOf($i), 'planned_date' => $day(-700, 200),
        'status' => $pick(['planned', 'in_progress', 'completed']), 'users_id' => $users[$i % count($users)],
    ];
}
$audits = $seed->insert('audits', $rows);
$rows = [];
foreach ($audits as $i => $audit) {
    for ($j = 0; $j < 10; $j++) {
        $rows[] = [
            'plugin_grcmanager_audits_id' => $audit, 'ref_type' => 'control', 'rank' => $j,
            'code' => $catalogue[($i * 10 + $j) % count($catalogue)]['code'], 'result' => $pick(['compliant', 'nc_minor']),
        ];
    }
}
$seed->insert('auditchecklistitems', $rows);
$rows = [];
for ($i = 0; $i < $n(1000); $i++) {
    $closed = $i % 2 === 0;
    $rows[] = [
        'title' => sprintf('Volume - non-conformité %04d', $i), 'entities_id' => $entityOf($i % count($audits)),
        'plugin_grcmanager_audits_id' => $audits[$i % count($audits)], 'severity' => $pick(['minor', 'major']),
        'requirement_reference' => $catalogue[$i % count($catalogue)]['code'], 'due_date' => $day(-200, 200),
        'status' => $closed ? 'closed' : 'open', 'date_closed' => $closed ? $day(-100, -1) . ' 10:00:00' : null,
        'users_id' => $users[$i % count($users)],
    ];
}
$seed->insert('nonconformities', $rows);
$tests = [];
$waivers = [];
foreach ($controls as $i => $control) {
    for ($j = 1; $j <= 4; $j++) {
        $tests[] = [
            'plugin_grcmanager_controls_id' => $control, 'test_date' => $day(-300 * $j, -300 * $j + 250),
            'result' => $pick(['effective', 'effective', 'partial', 'ineffective']), 'users_id' => $users[$i % count($users)],
        ];
    }
    if ($i % 2 === 0) {
        $waivers[] = [
            'name' => "Volume - dérogation $i", 'entities_id' => $entityOf($i), 'status' => 'approved',
            'date_begin' => $day(-300, -100), 'date_end' => $day(-90, 200), 'plugin_grcmanager_controls_id' => $control,
            'users_id' => $users[$i % count($users)],
        ];
    }
}
$seed->insert('controltests', $tests);
$seed->insert('waivers', $waivers);

// Politiques, liens aux mesures, campagnes et accusés de lecture.
$rows = [];
for ($i = 0; $i < $n(1000); $i++) {
    $rows[] = [
        'title' => sprintf('Volume - politique %04d', $i), 'code' => sprintf('VOL-%04d', $i), 'version' => '1.0',
        'category' => $i % 3 === 0 ? 'operating_procedure' : 'policy', 'status' => $i % 4 === 0 ? 'draft' : 'approved',
        'approval_date' => $i % 4 === 0 ? null : $day(-500, -10), 'next_review_date' => $day(-60, 400),
        'users_id' => $users[$i % count($users)], 'entities_id' => $i % 10 === 0 ? 0 : $entityOf($i), 'is_recursive' => 1,
        'confidentiality' => $i % 30 === 0 ? 'restricted' : 'internal',
    ];
}
$policies = $seed->insert('policies', $rows);
$links = [];
$campaigns = [];
$standards = [];
foreach ($policies as $i => $policy) {
    foreach ([$i % count($controls), ($i * 5 + 2) % count($controls)] as $index) {
        $links[$policy . '-' . $index] = [
            'plugin_grcmanager_policies_id' => $policy, 'plugin_grcmanager_controls_id' => $controls[$index],
        ];
    }
    if ($i % 4 !== 0 && count($campaigns) < $n(200)) {
        $campaigns[] = [
            'plugin_grcmanager_policies_id' => $policy, 'version' => '1.0', 'status' => 'open', 'date_launch' => $now,
            'due_date' => $day(-30, 60), 'users_id' => $accounts[0],
        ];
    }
    // Une politique sur cinq rattachée à une norme, dont une que le compte de filiale n'a pas forcément.
    if ($i % 5 === 0) {
        $standards[] = [
            'itemtype' => Grc\Policy::class, 'items_id' => $policy, 'standard' => $i % 10 === 0 ? 'iso9001' : 'iso27001',
        ];
    }
}
$seed->insert('policies_controls', array_values($links));
$seed->insert('items_standards', $standards);
$campaignPolicies = array_column($campaigns, 'plugin_grcmanager_policies_id');
$campaigns = $seed->insert('policycampaigns', $campaigns);
$rows = [];
$audiences = [];
foreach ($campaigns as $i => $campaign) {
    // Une politique sur quarante s'adresse à toute l'organisation, les autres à un site.
    $everyone = $i % 40 === 0;
    $audiences[] = [
        'plugin_grcmanager_policies_id' => $campaignPolicies[$i], 'itemtype' => 'Entity',
        'items_id' => $everyone ? 0 : $entityOf($i), 'is_recursive' => (int) $everyone,
    ];
    for ($index = $everyone ? 0 : $i % count($entities); $index < count($users); $index += $everyone ? 1 : count($entities)) {
        $rows[] = [
            'plugin_grcmanager_policycampaigns_id' => $campaign, 'users_id' => $users[$index],
            'entities_id' => $entityOf($index), 'date_acknowledged' => mt_rand(0, 2) === 0 ? null : $now,
        ];
    }
}
$seed->insert('policyaudiences', $audiences);
$seed->insert('policycampaigns_users', $rows);

// 5 000 preuves : un document, son lien et sa durée de validité.
$documents = [];
$links = [];
$evidences = [];
$targets = [
    [Grc\Control::class, $controls], [Grc\Policy::class, $policies], [Grc\Risk::class, $risks],
    ['PluginGrcmanagerSecurityIncident', $incidents], ['Supplier', $suppliers],
];
$next = 1 + (int) ($DB->request(['SELECT' => ['MAX' => 'id AS last'], 'FROM' => 'glpi_documents'])->current()['last'] ?? 0);
for ($i = 0; $i < $n(5000); $i++) {
    $entity = $i % 10 === 0 ? 0 : $entityOf($i);
    $documents[] = [
        'name' => sprintf('Volume - preuve %05d', $i), 'filename' => "preuve-$i.pdf", 'filepath' => "PDF/volume/$i.pdf",
        'mime' => 'application/pdf', 'entities_id' => $entity, 'is_recursive' => 1, 'sha1sum' => sha1("volume-$i"),
    ];
    [$type, $ids] = $targets[$i % 2 === 0 ? 0 : intdiv($i, 2) % count($targets)];
    $link = [
        'documents_id' => $next + $i, 'itemtype' => $type, 'items_id' => $ids[intdiv($i, 2) % count($ids)],
        'entities_id' => $entity, 'is_recursive' => 1,
    ];
    $links[] = $link;
    $evidences[] = $link + ['valid_until' => $day(-90, 500), 'users_id' => $users[$i % count($users)]];
}
$seed->insert('glpi_documents', $documents);
$seed->insert('glpi_documents_items', $links);
$seed->insert('evidences', $evidences);

// Autres registres.
$rows = [];
$objectives = [];
$processing = [];
$processes = [];
$context = [];
for ($i = 0; $i < $n(500); $i++) {
    $common = ['entities_id' => $entityOf($i), 'users_id' => $users[$i % count($users)]];
    $rows[] = $common + [
        'title' => "Volume - obligation $i", 'review_date' => $day(-90, 300),
        'compliance_status' => $pick(['compliant', 'partial', 'non_compliant', 'not_assessed']),
    ];
    $objectives[] = $common + ['title' => "Volume - objectif $i", 'target_date' => $day(-90, 300), 'status' => 'in_progress'];
    $processing[] = $common + ['name' => "Volume - traitement $i", 'status' => 'active', 'last_review_date' => $day(-500, -1)];
    $processes[] = $common + ['name' => "Volume - processus $i", 'rto_hours' => 8, 'rpo_hours' => 4, 'bia_date' => $day(-500, -1)];
    $context[] = $common + [
        'name' => "Volume - partie intéressée $i", 'kind' => $i % 2 === 0 ? 'party' : 'issue', 'review_date' => $day(-90, 300),
    ];
}
$seed->insert('complianceobligations', $rows);
$seed->insert('objectives', $objectives);
$seed->insert('processingactivities', $processing);
$processes = $seed->insert('businessprocesses', $processes);
$seed->insert('contextitems', $context);
$items = [];
$links = [];
foreach ($processes as $i => $process) {
    $key = ['plugin_grcmanager_businessprocesses_id' => $process];
    $items[] = $key + ['itemtype' => 'Computer', 'items_id' => $computers[$i % count($computers)]];
    $links[] = $key + ['plugin_grcmanager_risks_id' => $risks[$i % count($risks)]];
}
$seed->insert('businessprocesses_items', $items);
$rows = [];
foreach ($processes as $i => $process) {
    for ($j = 0; $j < 3; $j++) {
        $rows[] = [
            'plugin_grcmanager_businessprocesses_id' => $process, 'test_date' => $day(-900, -1),
            'measured_minutes' => mt_rand(30, 900), 'measured_rpo_minutes' => mt_rand(0, 400),
        ];
    }
}
$seed->insert('businessprocessrecoveries', $rows);
$seed->insert('businessprocesses_risks', $links);
$rows = [];
for ($i = 0; $i < $n(100); $i++) {
    $rows[] = ['title' => "Volume - formation $i", 'entities_id' => $i % 5 === 0 ? 0 : $entityOf($i), 'renewal_period_months' => 12];
}
$trainings = $seed->insert('trainings', $rows);
$rows = [];
foreach ($trainings as $i => $training) {
    for ($j = 0; $j < min(100, count($users)); $j++) {
        $rows[] = [
            'plugin_grcmanager_trainings_id' => $training, 'users_id' => $users[($i * 17 + $j) % count($users)],
            'completion_status' => $j % 4 === 0 ? 'pending' : 'completed',
            'completion_date' => $j % 4 === 0 ? null : $day(-500, -1),
        ];
    }
}
$seed->insert('trainings_users', $rows);

$GLPI_CACHE->clear();
echo json_encode([
    'subsidiary' => $subsidiaries[1], 'control' => $own[$subsidiaries[1]][0], 'risk' => $risks[50], 'incident' => $incidents[50],
    'policy' => $policies[51], 'supplier' => $suppliers[50], 'audit' => $audits[50], 'computer' => $computers[50],
    'supplierrisk' => $supplierRisks[100], 'businessprocess' => $processes[50], 'training' => $trainings[50],
    'campaign' => $campaigns[0], 'software' => $softwares[0],
]), "\n";
