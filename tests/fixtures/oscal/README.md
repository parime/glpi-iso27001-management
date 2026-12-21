# Exemples OSCAL officiels (NIST) pour les tests

Copies non modifiées d'exemples publiés par le NIST dans le dépôt usnistgov/oscal-content
(commit f0de6d8d8c059d374f15e0ae07508d82e370fc1d, téléchargés le 2026-12-08). Ils servent aux tests
de l'import d'un profil OSCAL (issues #1382 et #1432, `src/Services/Oscal/OscalProfileImport.php`) et sont
tous valides contre les schémas OSCAL 1.2.3 de `resources/oscal/v1.2.3`.

| Fichier | Source |
|---|---|
| `basic_select_with_id_profile.json` | https://github.com/usnistgov/oscal-content/blob/main/examples/profile/json/basic_select_with_id_profile.json |
| `basic_select_with_match_profile.json` | https://github.com/usnistgov/oscal-content/blob/main/examples/profile/json/basic_select_with_match_profile.json |
| `NIST_SP-800-53_rev5_LOW-baseline_profile.json` | https://github.com/usnistgov/oscal-content/blob/main/nist.gov/SP800-53/rev5/json/NIST_SP-800-53_rev5_LOW-baseline_profile.json |
| `basic_select_with_id_profile.xml` (issue #1432) | https://github.com/usnistgov/oscal-content/blob/main/examples/profile/xml/basic_select_with_id_profile.xml |
| `basic_select_with_id_profile.yaml` (issue #1432) | https://github.com/usnistgov/oscal-content/blob/main/examples/profile/yaml/basic_select_with_id_profile.yaml |
| `NIST_SP-800-53_rev5_LOW-baseline_profile.xml` (issue #1432) | https://github.com/usnistgov/oscal-content/blob/main/nist.gov/SP800-53/rev5/xml/NIST_SP-800-53_rev5_LOW-baseline_profile.xml |
| `NIST_SP-800-53_rev5_LOW-baseline_profile.yaml` (issue #1432) | https://github.com/usnistgov/oscal-content/blob/main/nist.gov/SP800-53/rev5/yaml/NIST_SP-800-53_rev5_LOW-baseline_profile.yaml |

`fictitious_catalog.json` n'est pas une copie : c'est un catalogue fictif qui reprend seulement la
structure de l'exemple officiel
https://github.com/usnistgov/oscal-content/blob/main/examples/catalog/json/basic_catalog.json
(identifiants des groupes, des mesures et des paramètres, auxquels les deux profils de démonstration
font référence), avec des textes fictifs : l'exemple officiel cite des extraits d'une norme ISO, qui
ne sont pas recopiés ici. Issue #1432 : `fictitious_catalog.xml` et `fictitious_catalog.yaml` sont le
même catalogue fictif écrit dans les deux autres formats officiels (mêmes exigences attendues).

Extraits (issue #1432, téléchargés le 2026-12-09, même commit) : `NIST_SP-800-53_rev5_catalog_excerpt.json`,
`.xml` et `.yaml` reprennent, de chacun des trois fichiers officiels
https://github.com/usnistgov/oscal-content/tree/main/nist.gov/SP800-53/rev5 (`json/`, `xml/`, `yaml/`
`NIST_SP-800-53_rev5_catalog.*`), les métadonnées et la seule famille AC réduite aux mesures AC-9 (avec
l'amélioration AC-9(1)) et AC-12 (avec AC-12(2)), sans l'annexe (back-matter). Le texte de ces mesures
n'est pas modifié ; seule la mise en forme des fichiers a été réécrite à l'extraction. Ils
vérifient qu'un même catalogue donne les mêmes exigences dans les trois formats.

Licence : domaine public (œuvre du gouvernement des États-Unis), voir
https://github.com/usnistgov/oscal-content/blob/main/LICENSE.md. Source reconnue comme demandé par
le NIST : National Institute of Standards and Technology.

Empreintes SHA-256 :

```
cfd4f5d9a192eb42dc04b745d82f95a85926a2a85a45418034a380a42bda9424  NIST_SP-800-53_rev5_LOW-baseline_profile.json
f45cdf597a7aaa63806a112b6d8a0231b6b2921a11da4444a83eba040ae81d84  basic_select_with_id_profile.json
00d9abb60baf850c3070f1323ad890abe3530a8367860c09e139f93b6a6be006  basic_select_with_match_profile.json
b9ff2393d3dc060f0332f849334c4897c9a09fd8735abb3af442f5fc4df0880d  NIST_SP-800-53_rev5_LOW-baseline_profile.xml
824350c19dc21a5d78bc1544973af253c822b5b3b3405845c056c575d877352f  NIST_SP-800-53_rev5_LOW-baseline_profile.yaml
6b1b14cf08073b1f783fa3f706a177a24620141fe70afb255ca8e0b9efd8c8cd  basic_select_with_id_profile.xml
97f553119515b8ea46bfee36d99b1729b666c98305545d75410d21eda0513197  basic_select_with_id_profile.yaml
```

Issue #1448 (lot 3) : `fictitious_mapping.json`, `.xml` et `.yaml` sont des tables de correspondance
fictives au format OSCAL Control Mapping (racine `mapping-collection`), écrites d'après la
documentation officielle https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-outline/
et le Metaschema
https://github.com/usnistgov/OSCAL/blob/v1.2.3/src/metaschema/oscal_mapping-common_metaschema.xml
(le NIST ne publie pas d'exemple de ce modèle dans usnistgov/oscal-content). Identifiants et
adresses inventés (domaine `.example`) ; elles sont valides contre `oscal_mapping_schema.json` et
`oscal_mapping_schema.xsd`. Le JSON couvre toutes les relations, une partie de texte (`statement`)
et une exigence inconnue ; le XML et le YAML reprennent ses deux premières entrées.
