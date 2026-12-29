### Added

- **Effacement des données GLPI à échéance** (RGPD, issue #1907), désactivé par défaut et jamais automatique :
  documents d'une rubrique mis à la corbeille de GLPI, comptes désactivés anonymisés avec le moteur des
  demandes d'effacement. Un droit dédié est nécessaire, accordé à aucun profil à l'installation, en plus des
  droits de GLPI sur chaque élément et chaque entité. L'aperçu montre la liste exacte, l'échéance de chaque
  élément et ce qui est gardé avec la raison ; après confirmation, seule cette liste est traitée, 25
  documents ou 10 comptes à la fois. Un élément modifié depuis, protégé par une exception, ou cité par un
  registre, une approbation, un incident ou une violation est écarté. Un document utilisé par un autre plugin, ou
  joint à un ticket, un problème ou un changement non clos, est gardé aussi ; l'aperçu montre à quoi chaque
  document est encore joint, quels autres plugins mentionnent un compte et dans combien de prises de connaissance
  ou de formations il figure. Si ces vérifications échouent, rien
  n'est effacé.
- **Procès-verbal** de chaque effacement : auteur, date, ligne appliquée, résultat de chaque élément,
  identifiants techniques sans aucun nom. Une opération interrompue est signalée avec les éléments non traités et
  ne peut pas être relancée ; l'opération figure aussi au journal d'audit. La mesure A.5.34
  montre la part des échéances traitées dans les 90 jours.
- Les tickets restent en lecture seule : GLPI ne sait pas les anonymiser sans perdre leurs statistiques.

### Fixed

- **Anonymisation d'un compte** (RGPD, demandes d'effacement comprises) : l'identifiant de connexion et les anciens
  noms de la personne restaient dans l'historique d'autres objets, et l'identifiant dans le journal des
  événements de GLPI. Ils sont maintenant remplacés, seulement là où GLPI les écrit lui-même.
- **Demandes d'exercice des droits** : sous GLPI 12, le mot de passe est redemandé avant d'exporter les données d'une
  personne ou d'anonymiser son compte, comme pour ouvrir sa fiche. Le droit de lire les comptes de GLPI est demandé
  en plus de celui sur les demandes ; sans lui, l'onglet « Exécution dans GLPI » l'indique.

### Changed

- L'anonymisation d'un compte supprime ses adresses de courriel par l'objet de GLPI, et non plus directement
  dans la table.
