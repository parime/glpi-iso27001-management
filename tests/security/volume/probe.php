<?php

/**
 * Issue 2042 : sonde de mesure (auto_prepend_file) d'une instance GLPI JETABLE, jamais ailleurs.
 *
 * Pour chaque requête qui porte l'en-tête X-Grc-Probe, écrit une ligne JSON dans grc-probe.log du dossier
 * temporaire : nom donné, durée (ms), requêtes SQL de la connexion (compteur de MariaDB) et mémoire (Mo).
 * Sans l'en-tête, ne fait rien. Voir README.md pour l'activer.
 */

(static function (): void {
    $name = $_SERVER['HTTP_X_GRC_PROBE'] ?? '';
    if ($name === '') {
        return;
    }
    $start = hrtime(true);
    register_shutdown_function(static function () use ($name, $start): void {
        $queries = -1;
        try {
            $queries = (int) ($GLOBALS['DB']->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1] ?? -1);
        } catch (Throwable) {
            // Page terminée sans base : nombre de requêtes inconnu.
        }
        $line = [
            'page' => $name, 'ms' => intdiv(hrtime(true) - $start, 1_000_000), 'queries' => $queries,
            'mb' => round(memory_get_peak_usage() / 1_048_576), 'status' => http_response_code(),
        ];
        file_put_contents(sys_get_temp_dir() . '/grc-probe.log', json_encode($line) . "\n", FILE_APPEND | LOCK_EX);
    });
})();
