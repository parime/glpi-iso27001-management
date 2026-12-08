# Schémas JSON officiels OSCAL 1.2.3 (NIST)

Copie non modifiée des schémas JSON publiés par le NIST avec la version OSCAL v1.2.3. Le plugin
s'en sert pour valider un catalogue OSCAL avant de l'importer (issue #1369,
`src/Services/Oscal/OscalSchemaValidator.php`) ; les tests valident aussi chaque export OSCAL
(issue #884) contre ces schémas.

| Fichier | Modèle |
|---|---|
| `oscal_catalog_schema.json` | catalogue (`catalog`) |
| `oscal_profile_schema.json` | profil (`profile`) |
| `oscal_ssp_schema.json` | plan de sécurité du système (`system-security-plan`) |
| `oscal_assessment-results_schema.json` | résultats d'évaluation (`assessment-results`) |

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
```

Différences entre 1.1.3 et 1.2.3 qui touchent les exports du plugin (notes de version
https://github.com/usnistgov/OSCAL/releases/tag/v1.2.0 à v1.2.3, et comparaison des schémas) :

- un import de profil et une sélection de mesures des résultats d'évaluation doivent désormais
  inclure des mesures (`include-all` ou `include-controls`) : profil refusé sans mesure retenue,
  `include-all` dans les résultats sans aucun test ;
- `system-implementation/users` devient facultatif (le plugin le garde) ;
- le type d'observation `finding` devient `implementation-issue` (le plugin utilise
  `control-objective`, inchangé) ;
- nouveau modèle de correspondance (Control Mapping), non utilisé ici.
