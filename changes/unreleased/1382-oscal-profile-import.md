### Added

- **Application d'un profil OSCAL à un référentiel personnalisé** (issue #1382, suite de #1369).
  Un profil OSCAL 1.2.3 (JSON), par exemple une ligne de base NIST SP 800-53 LOW, MODERATE ou HIGH,
  s'applique au référentiel importé depuis son catalogue : onglet **Référentiels** de la
  configuration, bloc **Appliquer un profil OSCAL**. Le profil est contrôlé par rapport au schéma
  officiel du NIST, puis un aperçu montre les mesures retenues, les mesures exclues proposées « non
  applicables » (justification à écrire), les paramètres fixés et ce qui est ignoré (mesures absentes
  du référentiel, modifications de texte). Rien n'est enregistré avant la confirmation ; l'application
  est tracée dans le journal d'audit. Un statut déjà évalué ou une justification déjà écrite ne sont
  jamais remplacés. La fiche du référentiel affiche le profil appliqué, la sélection et les paramètres
  de chaque exigence.
- L'import d'un catalogue OSCAL garde désormais l'identifiant OSCAL de chaque mesure, de sa mesure
  parente et de ses paramètres ; un profil envoyé par erreur à la place d'un catalogue est reconnu.
