<?php

/**
 * Issue #1825 : usages d'IA reperes sur le parc. Fragment inclus par tests/security/setup.php (jeu de
 * donnees). Un logiciel fictif dont le nom contient un terme du catalogue livre (« Ollama ») est
 * installe sur l'ordinateur de chaque entite : la page des usages d'IA reperes montre celui de A aux
 * profils de A, jamais celui de B.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $aiSoftware = $add(new Software(), ['name' => 'Ollama securite ' . $suffix, 'entities_id' => $entity]);
    $add(new Item_SoftwareVersion(), [
        'itemtype' => Computer::class, 'items_id' => $ids['computer_' . $suffix], 'entities_id' => $entity,
        'softwareversions_id' => $add(new SoftwareVersion(), [
            'name' => '0.5', 'softwares_id' => $aiSoftware, 'entities_id' => $entity,
        ]),
    ]);
    $ids['aisoftware_' . $suffix] = $aiSoftware;
}
