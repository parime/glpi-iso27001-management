# Exemples OSCAL officiels (NIST) pour les tests

Copies non modifiées d'exemples publiés par le NIST dans le dépôt usnistgov/oscal-content
(commit f0de6d8d8c059d374f15e0ae07508d82e370fc1d, téléchargés le 2026-12-08). Ils servent aux tests
de l'import d'un profil OSCAL (issue #1382, `src/Services/Oscal/OscalProfileImport.php`) et sont
tous valides contre les schémas OSCAL 1.2.3 de `resources/oscal/v1.2.3`.

| Fichier | Source |
|---|---|
| `basic_select_with_id_profile.json` | https://github.com/usnistgov/oscal-content/blob/main/examples/profile/json/basic_select_with_id_profile.json |
| `basic_select_with_match_profile.json` | https://github.com/usnistgov/oscal-content/blob/main/examples/profile/json/basic_select_with_match_profile.json |
| `NIST_SP-800-53_rev5_LOW-baseline_profile.json` | https://github.com/usnistgov/oscal-content/blob/main/nist.gov/SP800-53/rev5/json/NIST_SP-800-53_rev5_LOW-baseline_profile.json |

`fictitious_catalog.json` n'est pas une copie : c'est un catalogue fictif qui reprend seulement la
structure de l'exemple officiel
https://github.com/usnistgov/oscal-content/blob/main/examples/catalog/json/basic_catalog.json
(identifiants des groupes, des mesures et des paramètres, auxquels les deux profils de démonstration
font référence), avec des textes fictifs : l'exemple officiel cite des extraits d'une norme ISO, qui
ne sont pas recopiés ici.

Licence : domaine public (œuvre du gouvernement des États-Unis), voir
https://github.com/usnistgov/oscal-content/blob/main/LICENSE.md. Source reconnue comme demandé par
le NIST : National Institute of Standards and Technology.

Empreintes SHA-256 :

```
cfd4f5d9a192eb42dc04b745d82f95a85926a2a85a45418034a380a42bda9424  NIST_SP-800-53_rev5_LOW-baseline_profile.json
f45cdf597a7aaa63806a112b6d8a0231b6b2921a11da4444a83eba040ae81d84  basic_select_with_id_profile.json
00d9abb60baf850c3070f1323ad890abe3530a8367860c09e139f93b6a6be006  basic_select_with_match_profile.json
```
