<?php

/**
 * Issue 2042 : mesure des pages de front/, des onglets, des cartes et des tâches planifiées avec le gros jeu
 * de données (seed.php), sur une instance GLPI JETABLE dont la sonde probe.php est active (README.md).
 *
 *   php .../volume/measure.php pages <compte> <sortie.json> [expression régulière]
 *   php .../volume/measure.php crons <sortie.json> [expression régulière]
 *   php .../volume/measure.php compare <avant.json> <après.json>       tableau Markdown avant / après
 *
 * Variables : GRC_VOLUME_URL (http://localhost), GRC_VOLUME_PASSWORD (volume),
 * GRC_VOLUME_SAVE (dossier : garde les réponses, pour comparer les écrans avant et après).
 */

const SLOW_MS = 2000;
const MANY_QUERIES = 300;

$mode = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || !in_array($mode, ['pages', 'crons', 'compare'], true)) {
    fwrite(STDERR, "Usage : measure.php pages|crons|compare ...\n");
    exit(2);
}

if ($mode === 'compare') {
    [$before, $after] = array_map(
        static fn (string $file): array => array_column(
            json_decode((string) file_get_contents($file), true),
            null,
            'page'
        ),
        [$argv[2], $argv[3]]
    );
    echo "| Page | Temps (ms) | Requêtes SQL | Mémoire (Mo) |\n|---|---|---|---|\n";
    uasort($before, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
    foreach ($before as $page => $old) {
        $new = $after[$page] ?? null;
        if ($new !== null && ($old['ms'] >= SLOW_MS || $old['queries'] >= MANY_QUERIES)) {
            printf(
                "| %s | %d -> %d | %d -> %d | %d -> %d |\n",
                $page,
                $old['ms'],
                $new['ms'],
                $old['queries'],
                $new['queries'],
                $old['mb'],
                $new['mb']
            );
        }
    }
    exit(0);
}

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
ini_set('memory_limit', '2G');

global $DB, $CFG_GLPI;

/** @param list<array{page: string, ms: int, queries: int, mb: float|int}> $results */
$report = static function (array $results, string $file): void {
    usort($results, static fn (array $a, array $b): int => [$b['ms'], $b['queries']] <=> [$a['ms'], $a['queries']]);
    file_put_contents(
        $file,
        json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    $slow = array_filter($results, static fn (array $r): bool => $r['ms'] >= SLOW_MS || $r['queries'] >= MANY_QUERIES);
    foreach ($slow as $row) {
        printf("%6d ms %6d SQL %5d Mo %s %s\n", $row['ms'], $row['queries'], $row['mb'], $row['status'], $row['page']);
    }
    printf(
        "%d mesures, %d au-delà de %d ms ou %d requêtes, %d ms en tout\n",
        count($results),
        count($slow),
        SLOW_MS,
        MANY_QUERIES,
        array_sum(array_column($results, 'ms'))
    );
};
$questions = static fn (): int => (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];

if ($mode === 'crons') {
    // Dans une transaction annulée. Une tâche qui ouvre sa propre transaction valide quand même la première :
    // relancer seed.php avant de comparer. Aucun connecteur n'est réglé, rien ne part vers l'extérieur.
    $CFG_GLPI['notifications_mailing'] = 0;
    $results = [];
    foreach ($DB->request(['FROM' => 'glpi_crontasks', 'ORDER' => 'id']) as $row) {
        $method = 'cron' . $row['name'];
        if (
            !str_contains((string) $row['itemtype'], 'rcmanager') || !method_exists($row['itemtype'], $method)
            || (isset($argv[3]) && !preg_match('~' . $argv[3] . '~', $row['name']))
        ) {
            continue;
        }
        $task = new CronTask();
        $task->getFromDB((int) $row['id']);
        $status = 'ok';
        $DB->beginTransaction();
        // Le premier passage envoie les rappels et crée les tickets ; le second est celui de tous les jours.
        foreach (['', ' (2e passage)'] as $pass) {
            $before = $questions();
            $start = hrtime(true);
            memory_reset_peak_usage();
            try {
                ob_start();
                $status = (string) $row['itemtype']::$method($task);
            } catch (Throwable $error) {
                $status = $error::class . ' ' . $error->getMessage();
            } finally {
                ob_end_clean();
            }
            $results[] = [
                'page' => 'cron ' . $row['name'] . $pass, 'ms' => intdiv(hrtime(true) - $start, 1_000_000),
                'queries' => $questions() - $before - 1, 'mb' => round(memory_get_peak_usage() / 1_048_576),
                'status' => $status,
            ];
        }
        $DB->rollBack();
    }
    $report($results, $argv[2]);
    exit(0);
}

$base = rtrim(getenv('GRC_VOLUME_URL') ?: 'http://localhost', '/');
$jar = tempnam(sys_get_temp_dir(), 'grc');
$log = sys_get_temp_dir() . '/grc-probe.log';
$request = static function (string $path, ?array $post = null, string $probe = '') use ($base, $jar): CurlHandle {
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 600,
        CURLOPT_HTTPHEADER => array_merge(
            // Onglets : requête AJAX ; connexion : GLPI 11 cherche alors le jeton du formulaire ailleurs.
            $post === null ? ['X-Requested-With: XMLHttpRequest'] : [],
            $probe === '' ? [] : ["X-Grc-Probe: $probe"]
        ),
    ]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }

    return $curl;
};
preg_match('/name="_glpi_csrf_token" value="([^"]*)"/', (string) curl_exec($request('/')), $token);
curl_exec($request('/front/login.php', [
    'login_name' => $argv[2], 'login_password' => getenv('GRC_VOLUME_PASSWORD') ?: 'volume', 'noAUTO' => 1,
    'auth' => 'local', '_glpi_csrf_token' => $token[1] ?? '',
]));
$central = $request('/front/central.php');
curl_exec($central);
if (curl_getinfo($central, CURLINFO_RESPONSE_CODE) !== 200) {
    fwrite(STDERR, "Connexion impossible pour {$argv[2]}\n");
    exit(1);
}

// Pages sans paramètre : ni envoi de formulaire, ni page publique, ni point d'entrée d'une machine.
$pages = [];
$plugin = dirname(__DIR__, 3);
foreach (glob("$plugin/front/*.php") ?: [] as $file) {
    $name = basename($file, '.php');
    if (
        $name !== 'mcp'
        && !preg_match('/\.(form|public|send|ics|report|pdf|view|dossier|postmortem|stats|import|mine)$/', $name)
    ) {
        $pages[$name] = "/plugins/grcmanager/front/$name.php";
    }
}
foreach (
    ['auditevidencerequest.mine', 'accessreview.mine', 'reportedrisk.mine', 'control.report', 'risk.report'] as $name
) {
    $pages[$name] = "/plugins/grcmanager/front/$name.php";
}
// Fiches du jeu de données et chacun de leurs onglets, puis onglets du plugin sur les fiches de GLPI.
$first = static fn (string $table, array $where): int => (int) ($DB->request([
    'SELECT' => ['id'], 'FROM' => $table, 'WHERE' => $where, 'ORDER' => 'id', 'LIMIT' => 1,
])->current()['id'] ?? 0);
(new Auth())->login($argv[2], getenv('GRC_VOLUME_PASSWORD') ?: 'volume', true);
$entity = $first('glpi_entities', ['name' => 'Volume - filiale 1']);
foreach (
    [
        'Risk', 'Control', 'PluginGrcmanagerSecurityIncident', 'Policy', 'SupplierRisk', 'Audit', 'Nonconformity',
        'BusinessProcess', 'ProcessingActivity', 'ComplianceObligation', 'Objective', 'ContextItem', 'Waiver',
        'Training', Computer::class, Supplier::class, Software::class, User::class,
    ] as $type
) {
    $core = in_array($type, [Computer::class, Supplier::class, Software::class, User::class], true);
    $class = $core || str_starts_with($type, 'Plugin') ? $type : "GlpiPlugin\\Grcmanager\\$type";
    $item = new $class();
    $where = $item->isField('entities_id') && $type !== 'Software' ? ['entities_id' => $entity] : [];
    if ($type === 'User') {
        $where = ['name' => 'volume-filiale'];
    } elseif ($type === 'Control') {
        $where['code'] = 'A.5.19';
    } elseif ($core) {
        $where['name'] = ['LIKE', 'Vol%'];
    }
    $id = $first($item::getTable(), $where);
    if ($id === 0 || !$item->can($id, READ)) {
        continue;
    }
    $short = basename(str_replace('\\', '/', $type));
    if (!$core) {
        $pages["$short (fiche)"] = str_replace($CFG_GLPI['root_doc'], '', $item::getFormURLWithID($id, false));
        $pages["$short (fiche)"] = '/' . ltrim($pages["$short (fiche)"], '/');
    }
    foreach (array_keys($item->defineAllTabs()) as $tab) {
        if ($tab !== '-1' && $tab !== 'no_all_tab' && (!$core || str_contains((string) $tab, 'rcmanager'))) {
            $title = "$short > " . basename(str_replace('\\', '/', (string) $tab));
            $pages[$title] = '/ajax/common.tabs.php?' . http_build_query([
                '_target' => $item::getFormURL(), '_itemtype' => $class, '_glpi_tab' => $tab, 'id' => $id,
            ]);
        }
    }
}
foreach (array_keys((new Central())->defineAllTabs()) as $tab) {
    if (str_contains((string) $tab, 'rcmanager')) {
        $title = 'Central > ' . basename(str_replace('\\', '/', (string) $tab));
        $pages[$title] = '/ajax/common.tabs.php?' . http_build_query([
            '_target' => '/front/central.php', '_itemtype' => 'Central', '_glpi_tab' => $tab, 'id' => 0,
        ]);
    }
}
foreach (plugin_grcmanager_dashboard_cards([]) as $key => $card) {
    $pages["carte $key"] = '/ajax/dashboard.php?' . http_build_query([
        'action' => 'get_card', 'dashboard' => 'central', 'card_id' => $key, 'force' => 1,
        'args' => ['widgettype' => $card['widgettype'][0] ?? 'bigNumber', 'gridstack_id' => "$key-1"],
    ]);
}
if (isset($argv[4])) {
    $pages = array_filter(
        $pages,
        static fn (string $name): bool => (bool) preg_match("~$argv[4]~", $name),
        ARRAY_FILTER_USE_KEY
    );
}

$save = getenv('GRC_VOLUME_SAVE') ?: '';
@unlink($log);
foreach ($pages as $name => $path) {
    $body = (string) curl_exec($request($path, null, $name));
    if ($save !== '') {
        file_put_contents($save . '/' . preg_replace('/[^A-Za-z0-9_.-]+/', '_', $name) . '.html', $body);
    }
}
unlink($jar);
$results = array_map(
    static fn (string $line): array => json_decode($line, true),
    file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []
);
$report($results, $argv[3]);
