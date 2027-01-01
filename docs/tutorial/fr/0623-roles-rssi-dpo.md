### Désigner le RSSI et le DPO (rôles du SMSI)

La mesure A.5.2 demande que les rôles de la sécurité de l'information soient définis et attribués.
Le plugin connaît deux rôles clés, le **RSSI** et le **DPO** ; pour chacun, il garde un groupe GLPI
et une adresse e-mail générique.

1. Il faut un groupe GLPI par rôle, par exemple « RSSI » et « DPO », avec le titulaire et son
   suppléant. Créez-le dans **Administration > Groupes**, ou depuis le bloc des rôles (voir plus
   bas). Laissez **Peut être notifié** à Oui sur le
   groupe (valeur par défaut) pour qu'il reçoive les e-mails.
2. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**, bloc
   **Rôles du SMSI**. Pour chaque rôle, choisissez le groupe et saisissez l'adresse générique
   (une boîte partagée ou une liste, par exemple `dpo@example.org`, jamais une adresse
   personnelle), puis **Sauvegarder**. Une adresse au format invalide est refusée.
3. Si vous aviez saisi le DPO dans l'ancien champ texte, la mise à jour l'a repris : l'adresse
   trouvée est devenue l'adresse générique, le reste (nom, téléphone) apparaît dans une note
   **À reprendre**. Choisissez le groupe, puis cochez **La note a été reprise : la supprimer**.
4. Vérifiez le résultat dans **GRC & Conformité > Organisation du SMSI > Matrice des
   responsabilités** : les deux rôles, les membres actifs de leur groupe et leurs adresses sont en
   tête de la page et dans le PDF de la matrice, à présenter à l'auditeur.

Le groupe RSSI lit les documents de tous les audits internes ; le registre des traitements et le
registre des violations affichent le groupe DPO, ses membres et l'adresse générique. Pour la
notification **Nouvelles expositions à des fuites de données** (**Configuration >
Notifications**), ajoutez si besoin les destinataires **Groupe DPO (GRC Manager)**, **Adresse
générique du DPO (GRC Manager)** ou **Adresse générique du RSSI (GRC Manager)**.

Les rôles proposés suivent les normes actives (onglet **Général**, encadré **Normes actives**) : le
RSSI avec ISO/IEC 27001, le DPO avec le RGPD, et le **Responsable du système de management** avec
ISO 9001, ISO 14001, ISO 45001 ou TAPA. Le bouton qui ajoute les fonctions par défaut (page des
compétences) suit la même règle. Un rôle qui n'est plus proposé garde son groupe et son adresse :
il revient tel quel si sa norme est réactivée.

Sans ISO/IEC 27001 active (par exemple ISO 9001 seule), le rôle RSSI n'est pas proposé : le groupe
qui lit les documents de tous les audits internes se choisit alors directement dans l'onglet
**Contrôles, audits et preuves**, encadré **Audits internes** (liste **Groupe**, puis
**Sauvegarder**). C'est le même réglage : il est repris tel quel par le rôle RSSI si ISO/IEC 27001
est activée.

#### Créer les groupes depuis le bloc des rôles

Sous chaque rôle sans groupe, **Créer le groupe** propose un nom, que vous pouvez changer.
**Créer les groupes manquants** montre la liste complète avant de créer ceux que vous cochez. Rien
n'est créé sans votre demande, ni à l'installation ni à l'activation d'une norme.

- Il faut le droit GLPI de créer des groupes ; sinon, le bloc dit à qui demander.
- Si un groupe du même nom existe déjà dans l'entité, il est proposé au lieu d'en créer un second.
  Un groupe déjà choisi n'est jamais remplacé.
- Depuis GLPI 12, GLPI redemande votre mot de passe avant de créer un groupe, puis reprend la demande.
- Le groupe est créé vide : suivez le lien **Ajouter des membres**. Tant qu'il n'a aucun membre
  actif, le bloc le signale, car personne ne serait prévenu.

Si une version récente de Configuration GLPI Auto est installée et active, c'est son assistant qui crée
ces groupes : le bloc y mène par un lien, sans ses propres boutons. La liste de démarrage (onglet
**Général**) garde l'étape **Choisir le groupe de chaque rôle** tant qu'il en manque un.

#### Un responsable différent pour chaque norme

Quand plusieurs normes sont actives, le même bloc propose pour chacune (qualité, environnement,
énergie, TAPA...) un groupe et une adresse générique. Un champ vide garde le **Responsable du système
de management** ; ISO/IEC 27001 suit le RSSI, et le RGPD suit le DPO. Après une mise à jour, rien ne
change tant que vous ne choisissez rien.

Avec plusieurs entités, **Un autre responsable pour une entité** règle une exception, valable aussi
pour ses sous-entités. Un groupe ou une adresse laissé vide vient de l'entité parente.

Le responsable est affiché en tête de la rubrique de la norme, dans la matrice des responsabilités et
dans son PDF.

#### Prévenir le responsable d'une norme

Dans **Configuration > Notifications**, les notifications qui concernent une norme (audits,
non-conformités, politiques, obligations, preuves, étalonnages...) proposent deux destinataires :

- **Responsable de la norme (groupe)** : les membres du groupe qui ont le droit de lire la fiche ;
- **Adresse générique de la norme (message court avec un lien)**.

Aucun n'est ajouté d'office. La norme est celle de l'onglet **Normes** de la fiche ; une fiche de
plusieurs normes prévient tous leurs responsables, une seule fois chacun. Une fiche sans norme prévient
le responsable du système de management, ou celui de la seule norme active.

Une adresse générique n'est pas un compte GLPI : ses droits ne peuvent pas être vérifiés. Elle ne reçoit
donc que l'événement, le nombre d'éléments et un lien, quel que soit le modèle choisi. Les
notifications confidentielles ne la proposent pas ; celles des demandes et des violations de données
proposent seulement l'adresse du DPO, avec ce même message court.

**Essayer une adresse générique** met un message d'essai dans la file d'attente de GLPI, si ses
courriels sont actifs.
