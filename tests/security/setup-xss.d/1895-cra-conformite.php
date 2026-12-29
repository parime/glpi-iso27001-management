<?php

/**
 * Issue #1895 : mise en conformité piégée du produit CRA piégé de 1809-cra.php (textes, décision, point de la
 * documentation technique). Fragment inclus par tests/security/setup.php xss.
 */

$insert('craconformities', [
    'plugin_grcmanager_craproducts_id' => $out['craproduct_xss'], 'category' => 'III.II.2',
    'core_functionality' => $canary, 'class_reason' => $canary, 'standards_references' => $canary,
    'conformity_procedure' => 'bc', 'procedure_reason' => $canary,
    'notified_body_number' => mb_substr($canary, 0, 16), 'certificate_number' => mb_substr($canary, 0, 100),
    'product_type' => $canary, 'declaration_object' => $canary, 'manufacturer_name' => $canary,
    'manufacturer_address' => $canary, 'other_acts' => $canary, 'additional_information' => $canary,
    'issue_place' => $canary, 'signatory_name' => $canary, 'signatory_function' => $canary,
]);
$insert('cradecisions', [
    'plugin_grcmanager_craproducts_id' => $out['craproduct_xss'], 'kind' => 'class', 'value' => 'III.II.2',
    'detail' => $canary, 'reason' => $canary,
]);
$insert('cradocsections', [
    'plugin_grcmanager_craproducts_id' => $out['craproduct_xss'], 'code' => 'VII.1.c',
    'status' => 'not_applicable', 'justification' => $canary,
]);
