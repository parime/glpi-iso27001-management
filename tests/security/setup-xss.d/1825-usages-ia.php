<?php

/**
 * Issue #1825 : outil d'IA pieges dans le catalogue (nom, editeur, termes), reconnu dans le logiciel
 * « Ollama securite A » du jeu de donnees (terme plus long que celui du catalogue livre) : page des
 * usages d'IA reperes et onglet Parc de la configuration. Fragment inclus par
 * tests/security/setup.php xss.
 */

$aiToolXss = ['name' => $canary];
if (countElementsInTable('glpi_plugin_grcmanager_aitools', $aiToolXss) === 0) {
    $out['aitool_xss'] = $insert('aitools', $aiToolXss + [
        'vendor' => $canary, 'kind' => 'agent',
        'terms' => (string) json_encode(['Ollama securite', $canary]), 'is_active' => 1,
    ]);
}
