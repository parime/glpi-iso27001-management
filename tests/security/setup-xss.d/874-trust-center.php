<?php

/**
 * Issue #874 : page de confiance. Fragment inclus par tests/security/setup.php xss (données piégées).
 */

// Élément public publié au nom et au texte piégés, lien d'accès au destinataire piégé : page
// d'exploitation, page publique sans lien et avec ce lien.
$insert('trustcenteritems', [
    'entities_id' => (int) $ids['a'], 'kind' => 'certificate', 'name' => $canary, 'description' => $canary,
    'issuer' => $canary, 'audience' => 'public', 'is_published' => 1, 'public_key' => bin2hex(random_bytes(16)),
    'date_creation' => date('Y-m-d H:i:s'),
]);
// Insertion directe : l'ajout par le formulaire retire les balises, la page doit aussi échapper ce qui
// serait en base.
$out['trust_token'] = \GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules::generateToken();
$insert('trustcentertokens', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'nda_reference' => $canary,
    'token_hash' => hash('sha256', $out['trust_token']), 'users_id' => 2,
    'date_expiration' => date('Y-m-d H:i:s', strtotime('+7 days')), 'date_creation' => date('Y-m-d H:i:s'),
]);
