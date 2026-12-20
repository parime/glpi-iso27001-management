### Added

- **Rapport de preuve des sauvegardes par groupe de processus (PDF)** (issue #1645, mesures A.8.13 et
  A.5.30, suite de #1637). Sur la page **Couverture des sauvegardes**, le cadre **Rapport de preuve
  des sauvegardes (PDF)** produit, pour une catégorie de processus métier (#1644), toutes ou quelques
  processus choisis, un rapport regroupé par catégorie : actifs concernés utilisés par chaque
  processus, état de leurs sauvegardes au regard du RPO, conformité au profil attendu (#1646),
  dernier test de reprise du processus au regard du RTO et du RPO, présence d'une preuve jointe
  (#1647) et synthèse chiffrée par processus, par catégorie et pour tout le périmètre. Deux
  versions : **interne** (noms des actifs, dernière sauvegarde, travail et outil, écarts au profil,
  noms des fichiers de preuve) et **externe** pour un auditeur ou un client (chiffres seulement : ni
  noms d'actifs, ni noms d'hôtes, ni adresses IP, ni travaux, ni outils, ni noms de fichiers de
  preuve, ni nom de la personne qui génère le rapport ; les noms des processus et des catégories
  restent). Droits : lecture de la couverture des sauvegardes (rubrique Sécurité du parc et lecture
  des ordinateurs) et lecture des processus métier ; processus lisibles et actifs des entités de la
  session seulement. Rapport produit à la demande, jamais conservé, export tracé dans le journal.
