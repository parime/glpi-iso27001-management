# Schémas officiels OSCAL 1.2.3 (NIST)

Copie non modifiée des schémas JSON (et, depuis l'issue #1432, des schémas XML XSD du catalogue et
du profil) publiés par le NIST avec la version OSCAL v1.2.3. Le plugin
s'en sert pour valider un catalogue OSCAL avant de l'importer (issue #1369,
`src/Services/Oscal/OscalSchemaValidator.php`) ; les tests valident aussi chaque export OSCAL
(issue #884) contre ces schémas.

| Fichier | Modèle |
|---|---|
| `oscal_catalog_schema.json` | catalogue (`catalog`) |
| `oscal_profile_schema.json` | profil (`profile`) |
| `oscal_ssp_schema.json` | plan de sécurité du système (`system-security-plan`) |
| `oscal_assessment-results_schema.json` | résultats d'évaluation (`assessment-results`) |
| `oscal_catalog_schema.xsd` | catalogue au format XML (issue #1432) |
| `oscal_profile_schema.xsd` | profil au format XML (issue #1432) |
| `oscal_mapping_schema.json` | table de correspondance (`mapping-collection`, issue #1448) |
| `oscal_mapping_schema.xsd` | table de correspondance au format XML (issue #1448) |

- Source : https://github.com/usnistgov/OSCAL/releases/tag/v1.2.3 (fichiers joints à la
  publication du 2026-08-07, téléchargés le 2026-12-08).
- Documentation des modèles : https://pages.nist.gov/OSCAL/ et
  https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/
- Licence : domaine public (œuvre du gouvernement des États-Unis) et dédication CC0 1.0 pour le
  reste du monde, voir `LICENSE.md` (copie de https://github.com/usnistgov/OSCAL/blob/v1.2.3/LICENSE.md).
  Source reconnue comme demandé par le NIST : National Institute of Standards and Technology.

Empreintes SHA-256 :

```
4034e2032332dbf597e59e0646ec16c2c31df992962490371e91f47b219ff42c  oscal_assessment-results_schema.json
ab95836e9e8dfeb6fde80007f6cc76fa3192f595d427c751a3f3923c3f474fc2  oscal_catalog_schema.json
7c5ff5a92683b6a80ce6a3474dea04e0ea8680a4ecb60702ffa08ebfc677e6cb  oscal_profile_schema.json
99b1bee2df5604a7d4f1faeab43148e0bd4c4a1f513cd0d2d0c7896aa216a1e7  oscal_ssp_schema.json
07e8131af5efb67be209cd5403a9eaaf4650b9ffb73d7a1d9a6ccdac388525be  oscal_catalog_schema.xsd
02b8c7a08547b40da9448a7810ad403d5e7b7a4c11ec95c77875976a1c1e56f3  oscal_profile_schema.xsd
ed28b68c8e56cc7d39f0c6076a5d7da3e8100fbe25abf5bb731120bd34f8817e  oscal_mapping_schema.json
b27bc05adaccdd90922095e2cdf02cc0c060da210a5ae8681dd2dbe190c68449  oscal_mapping_schema.xsd
```

Différences entre 1.1.3 et 1.2.3 qui touchent les exports du plugin (notes de version
https://github.com/usnistgov/OSCAL/releases/tag/v1.2.0 à v1.2.3, et comparaison des schémas) :

- un import de profil et une sélection de mesures des résultats d'évaluation doivent désormais
  inclure des mesures (`include-all` ou `include-controls`) : profil refusé sans mesure retenue,
  `include-all` dans les résultats sans aucun test ;
- `system-implementation/users` devient facultatif (le plugin le garde) ;
- le type d'observation `finding` devient `implementation-issue` (le plugin utilise
  `control-objective`, inchangé) ;
- nouveau modèle de correspondance (Control Mapping) : importé depuis l'issue #1448 en table de
  correspondance entre deux référentiels (schémas JSON et XSD téléchargés le 2026-12-21).
