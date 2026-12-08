# Schémas JSON officiels OSCAL 1.1.3 (NIST)

Copie non modifiée des schémas JSON publiés par le NIST avec la version OSCAL v1.1.3, utilisée par
les tests de l'issue #884 pour valider chaque export OSCAL du plugin
(`tests/Unit/Services/Oscal/OscalSchema.php`).

| Fichier | Modèle |
|---|---|
| `oscal_catalog_schema.json` | catalogue (`catalog`) |
| `oscal_profile_schema.json` | profil (`profile`) |
| `oscal_ssp_schema.json` | plan de sécurité du système (`system-security-plan`) |
| `oscal_assessment-results_schema.json` | résultats d'évaluation (`assessment-results`) |

- Source : https://github.com/usnistgov/OSCAL/releases/tag/v1.1.3 (fichiers joints à la
  publication, téléchargés le 2026-12-08).
- Documentation des modèles : https://pages.nist.gov/OSCAL/ et
  https://pages.nist.gov/OSCAL-Reference/models/v1.1.3/
- Licence : domaine public (œuvre du gouvernement des États-Unis) et dédication CC0 1.0 pour le
  reste du monde, voir `LICENSE.md` (copie de https://github.com/usnistgov/OSCAL/blob/v1.1.3/LICENSE.md).
  Source reconnue comme demandé par le NIST : National Institute of Standards and Technology.

Empreintes SHA-256 :

```
d9e34757f0c12aff61f52b821f0b8f83ba0ba75b3a149a202b08ba82f82bc4c3  oscal_assessment-results_schema.json
5e120afbd14c480a9498ab6388857ef32b3b880e458525e966ff7c7f59333d90  oscal_catalog_schema.json
d14c99b4bc48cb1ef370cd27a78c23e04bab847e737e11f478b37714db30851b  oscal_profile_schema.json
da5f452b9e7bdf85246b79ed32475cd419321eb600e6928439ae67aef5a63e53  oscal_ssp_schema.json
```
