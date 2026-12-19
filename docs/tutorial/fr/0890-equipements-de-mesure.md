### Suivre l'étalonnage des équipements de mesure (ISO 9001)

Avec ISO 9001 active, le menu GRC a une rubrique **Qualité (ISO 9001)**. Sa première page,
**Équipements de mesure**, suit les instruments dont les mesures doivent être fiables (exigence 7.1.5
de la norme) : balances, thermomètres, analyseurs, bancs de test...

1. Donnez le droit à votre responsable qualité : **Administration > Profils**, onglet **GRC Manager**,
   ligne **Qualité, ISO 9001** (lecture, création, modification, suppression), et la case **Accès**
   de la ligne **Norme : ISO 9001**. À l'installation, seul le Super-Admin a ce droit. La ligne n'est
   proposée que si ISO 9001 est active.
2. Ouvrez la fiche d'un périphérique, d'un matériel réseau, d'un ordinateur ou d'un équipement passif,
   onglet **Étalonnage**. Le parc n'est pas recopié : un matériel devient un équipement de mesure quand
   il a un plan d'étalonnage. Indiquez la **périodicité** (en mois), le **délai d'alerte** avant
   l'échéance, le **responsable** et, si besoin, une première échéance, puis cliquez sur **Suivre comme
   équipement de mesure**.
3. Ajoutez le certificat dans l'onglet **Documents** du matériel, puis, dans l'onglet **Étalonnage**,
   enregistrez l'étalonnage ou la vérification : date, résultat (**Conforme**, **Ajusté, puis
   conforme**, **Non conforme**), organisme ou personne, référence et document du certificat.
   L'échéance suivante est la date plus la périodicité, sauf si vous en saisissez une autre.
4. Un résultat **Non conforme** propose le bouton **Créer une non-conformité** : la non-conformité est
   rattachée à ISO 9001, avec l'exigence 7.1.5, pour vérifier les mesures faites depuis le dernier
   étalonnage conforme.

La page **Qualité (ISO 9001) > Équipements de mesure** liste les équipements de vos entités : ceux
dont le dernier étalonnage est **Non conforme : ne pas utiliser** d'abord, puis en retard, bientôt
dus, à jour et sans échéance ; une carte par statut filtre la liste. La
tâche automatique **calibrationdue** prévient chaque jour le responsable d'un équipement qui entre
dans le délai d'alerte ou passe en retard, puis une fois par mois tant qu'il le reste. Le courriel
ne part qu'aux personnes qui ont la rubrique **Qualité** et l'accès à ISO 9001 dans l'entité de
l'équipement ; d'autres destinataires peuvent être ajoutés à la notification **Équipement de mesure
à étalonner**. Quand ISO 9001 n'est pas active, la rubrique, l'onglet et l'alerte disparaissent, sans
perte de données.
