### Fixed

- **Filtres des registres** : « Statut », « Traitement », « Niveau de risque », « Catégorie » et une soixantaine
  d'autres critères (risques, mesures, audits, non-conformités, politiques, traitements de données, formations...)
  se choisissent maintenant dans une liste. Avant, il fallait taper un mot comparé au code enregistré : « contient
  Ouvert » ne trouvait rien. Choisir « Aucune décision » ou « Pas encore classé » filtre aussi la liste, au lieu de
  tout afficher.
- **Nombres avec une virgule** : la mesure d'un objectif saisie « 12,5 » était enregistrée 12. Une saisie illisible
  (seuil d'un indicateur, énergie, environnement) est maintenant refusée avec un message, au lieu d'être effacée.
- **Saisie trop longue ou impossible** : un texte trop long est coupé avec un avertissement ; un nombre trop grand ou
  une date qui n'existe pas est refusé avec un message. Avant, une page d'erreur s'affichait et toute la saisie était
  perdue.
- **Page « Satisfaction des clients »** : elle ne finit plus en erreur pour une personne rattachée à une entité
  fille. Les cartes ouvrent la liste de la période affichée.
- **Actions énergie** : trier ou filtrer la liste par lieu n'affiche plus une page d'erreur (une action n'a pas de
  lieu).
- **Produit canonique** : un nom trop long saisi deux fois est signalé comme doublon, sans page d'erreur.
- **Incidents de sécurité** : le bouton « Kanban » est retiré, il ouvrait un formulaire vide au lieu d'une vue.
- **Liens vers une page refusée** : un ticket, un incident, un document, une mesure ou un réglage n'est plus proposé
  en lien à une personne qui n'a pas le droit de l'ouvrir ; son numéro reste affiché.
- **Boutons sans réponse** : les enregistrements qui rechargeaient la page sans rien dire confirment maintenant
  « Enregistré. ». Ajouter sans avoir rien choisi (équipe d'intervention, registre DORA, dépendances d'un plan de
  continuité) affiche ce qu'il faut choisir.
- **Noms « N/A »** dans les titres et les messages : un produit canonique, un alias, une référence CPE, une exigence
  ou une exposition à une fuite porte maintenant un nom lisible.
- **Textes** : gravité des vulnérabilités traduite (« Élevée » au lieu de « high »), mois des graphiques dans la
  langue de la page, présentation à jour des normes ISO 9001, ISO 45001 et TAPA.

### Changed

- Un contrôle de la CI suit les liens proposés à un compte limité et remplit chaque formulaire d'ajout avec des
  textes trop longs, des nombres énormes et des dates impossibles, puis deux fois la même saisie
  (`tests/security/everyday-use.py`). Un test d'intégration affiche et trie chaque colonne de chaque liste.
