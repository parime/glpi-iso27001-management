### Confier une compétence à un responsable et sortir le programme des tests de reprise

**Désigner le responsable d'une compétence** (article 7.2).

1. Ouvrez **Compétences**, puis **Catalogue des compétences**, et une compétence, par exemple « Administration
   sécurisée des systèmes et réseaux ». Choisissez son **Responsable**, puis enregistrez.
2. Ouvrez **Configuration > Notifications > Notifications**, puis « GRC Manager - Competence gaps without planned
   training ». Dans l'onglet **Destinataires**, ajoutez **Responsable de la compétence**. Sans cet ajout, rien de
   nouveau n'est envoyé.
3. Il reçoit les nouveaux écarts sur ses compétences, dans les entités qu'il peut lire. Une compétence sans
   responsable revient au responsable de la préparation à la certification, sinon au responsable de l'audit cible.

**Exporter le programme des tests de reprise** (mesure A.5.30). Ouvrez la liste des processus métier, puis **Programme
des tests de reprise**, et cliquez sur **Export CSV** : une ligne par processus, avec le résultat de chaque année, le
dernier test, le temps de reprise et la perte de données mesurés, et la prochaine échéance. Une carte de tableau de bord
compte aussi les processus dont le dernier test a dépassé le **RPO**.

**Licences affectées à des personnes** (mesure A.5.32, GLPI 12 seulement). La page **Licences logicielles** tient compte
des utilisateurs affectés à une licence :

- une licence expirée ou bientôt échue encore affectée à une personne est signalée, même si le logiciel n'est installé
  nulle part (un service en ligne, par exemple) ;
- les appareils d'une personne affectée comptent ensemble pour un seul poste. L'utilisateur d'un appareil est le champ
  **Utilisateur** de sa fiche dans GLPI ;
- seul le nombre de personnes est affiché, jamais leur nom.
