### Added

- **Page de confiance (Trust Center) servie par GLPI, désactivée par défaut** (issue #874) : une page
  publique où les clients et prospects lisent ce que l'organisation choisit de partager, élément par
  élément : certificats (organisme, date de validité, fichier), résumé de la SoA par thème (mesures
  applicables, mises en œuvre, exclues), politiques approuvées (titre, version, date d'approbation),
  réponses validées de la bibliothèque des questionnaires clients (#544) en questions fréquentes, et
  documents. Chaque élément est créé non publié et réservé ; un élément « réservé » n'est que nommé
  sur la page, son contenu s'ouvre avec un lien d'accès personnel accordé après un accord de
  confidentialité (expirant, révocable, limité à l'entité qui l'accorde et à ses sous-entités).
  Une politique qui n'est plus approuvée, une réponse retirée ou un certificat expiré disparaît seul
  de la page. Exploitation : GRC > Organisation du SMSI, onglet « Page de confiance » (éléments,
  liens d'accès, consultations) ; réglages : Configuration > onglet Général (activation, adresse
  publique, nom affiché, durée par défaut des liens).

### Security

- Page publique sans session GLPI sur le modèle du lien sécurisé des fournisseurs (#865) : jeton de
  32 octets dont seule l'empreinte SHA-256 est gardée, recherche par index puis comparaison en temps
  constant, téléchargements par clé aléatoire (aucun identifiant à énumérer), lecture seule,
  en-têtes de sécurité (CSP sans script, pas de cadre ni de référent, pas d'indexation), débit
  limité par adresse IP et par lien, aucune entité ni utilisateur affiché, chaque consultation faite
  avec un lien journalisée (table dédiée et journal d'audit sécurité, avec l'adresse IP). Ouvrir la
  page exige le droit de configuration de GLPI en plus du droit du plugin.
