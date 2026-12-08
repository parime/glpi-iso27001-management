<?php

/**
 * Issue #832 : VPN d'acces a distance avec ses parametres cryptographiques (entites A et B), pour
 * que le bloc VPN de la fiche du flux et ses controles soient parcourus. Objets nommes pour ce
 * fragment (aucun objet partage remplace). Fragment inclus par tests/security/setup.php.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['flow_vpn_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\NetworkFlow(), [
        'name' => 'Flux VPN securite ' . $suffix, 'flow_type' => 'remote_access',
        'source_label' => 'Nomades securite ' . $suffix, 'destination_label' => '10.0.2.0/24',
        'protocol' => 'any', 'ports' => '443', 'justification' => 'Teletravail', 'entities_id' => $entity,
        '_vpn' => [
            'present' => 1, 'technology' => 'ipsec', 'auth_method' => 'psk', 'has_mfa' => 0,
            'ike_version' => 'ikev1_aggressive', 'encryption' => ['3des', 'aes256gcm'], 'integrity' => ['sha1'],
            'dh_groups' => [2, 19], 'pfs' => 'no', 'lifetime_phase1' => 86400, 'lifetime_phase2' => 28800,
        ],
    ]);
}
