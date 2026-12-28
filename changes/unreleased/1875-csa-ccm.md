### Added

- **CSA Cloud Controls Matrix et CAIQ : réponses d'un fournisseur cloud** (issue #1875). Référentiel
  facultatif, désactivé par défaut (Configuration > Référentiels).
  - La licence de la Cloud Security Alliance ne permet pas de livrer la CCM ni le CAIQ : GRC n'en contient
    aucun numéro ni aucun texte. L'organisation importe elle-même le catalogue OSCAL officiel en référentiel
    personnalisé, confirme qu'elle a le droit de l'utiliser, puis le choisit.
  - Chaque entité qui propose un service (IaaS, PaaS, SaaS) tient son registre (Politiques et procédures >
    Réponses CAIQ) : réponse à chaque question, qui met en œuvre la mesure (fournisseur, client, sous-traitant,
    partagé), justification, part du client, responsable, échéance, notes et documents.
  - Export CSV sans le texte des questions, à recopier dans le questionnaire officiel. Rien n'est envoyé au
    registre STAR et GRC ne certifie rien.
  - Côté fournisseurs : création d'un modèle de questionnaire fournisseur existant, pour les domaines choisis,
    avec les seuls numéros des questions.
  - Une nouvelle version du fichier garde les réponses. Évaluation par référentiel et carte du tableau de bord.
