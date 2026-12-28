### Added

- **Criticité inhérente des fournisseurs et registre de leurs certifications** (issue #1867, mesures
  A.5.19 à A.5.22).
  - L'onglet Sécurité de la fiche Fournisseur classe le fournisseur (critique, élevé, moyen, faible)
    avant toute évaluation : données confiées, accès au système d'information, criticité des processus
    soutenus (reprise de la BIA), facilité de remplacement, localisation et sous-traitance ultérieure
    (reprises du registre des sous-traitants ultérieurs). Un niveau imposé à la main exige un motif ;
    son auteur et sa date sont affichés, et le journal d'audit garde chaque changement.
  - Le niveau propose le modèle de questionnaire, les pièces à demander et la fréquence de
    réévaluation. **Aucune échéance existante ne change toute seule** : les nouvelles dates sont
    proposées, et appliquées aux seuls risques fournisseurs que vous cochez.
  - Registre des certifications et pièces de sécurité (ISO 27001, HDS, rapport SOC 2, plan d'assurance
    sécurité, assurance...) : périmètre, organisme, numéro, dates, fichier joint. Un périmètre qui ne
    couvre pas le service acheté est signalé, et un ticket est ouvert 30 jours avant l'échéance.
  - Nouvelle page Gestion > Sécurité des fournisseurs > Fournisseurs par niveau : réévaluations en
    retard et pièces à demander ; preuve automatique sur les mesures A.5.19 et A.5.22.
  - La grille (poids, seuils, exigences de chaque niveau) se règle dans la configuration du plugin,
    onglet Risques et incidents.

### Fixed

- Évaluation d'un fournisseur : une évaluation terminée et son score ne changent plus que par les actions prévues (terminer, rouvrir, répondre), quelles que soient les valeurs envoyées (#1867).
