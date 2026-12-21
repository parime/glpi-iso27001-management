# SBOM et VEX de fournisseur (issue #1443)

Documents fictifs construits d'après les spécifications officielles, sans champ inventé :

- `acme-erp-4.2.cdx.xml` : CycloneDX 1.6 en XML, https://cyclonedx.org/docs/1.6/xml/ (schéma
  https://github.com/CycloneDX/specification/blob/master/schema/bom-1.6.xsd) ;
- `acme-erp-4.2.spdx.json` : SPDX 2.3 en JSON, https://spdx.github.io/spdx-spec/v2.3/ ;
- `acme-erp-4.2.csaf-vex.json` : CSAF 2.0, profil VEX (section 4.5),
  https://docs.oasis-open.org/csaf/csaf/v2.0/os/csaf-v2.0-os.html, sur le modèle des exemples
  officiels https://github.com/oasis-tcs/csaf/tree/master/csaf_2.0/examples/csaf/csaf_vex ;
- `acme-erp-4.2.openvex.json` : OpenVEX 0.2.0,
  https://github.com/openvex/spec/blob/main/OPENVEX-SPEC.md.

Le fournisseur « Example Supplier », son produit « Acme ERP » et les identifiants sont fictifs ;
les CVE citées sont réelles (log4j, OpenSSL) pour que la veille du parc puisse les connaître.
