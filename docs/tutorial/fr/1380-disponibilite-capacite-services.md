### Suivre la disponibilité et la capacité d'un service

Pour ISO/IEC 20000-1, un service est une **application** de GLPI (Parc > Applications). Son onglet
**Disponibilité et capacité** apparaît quand le référentiel ISO/IEC 20000-1 est activé.

1. **Objectif et heures de service** : saisissez l'objectif (par exemple 99,5 %), choisissez un calendrier
   de GLPI ou « Jour et nuit », et le responsable du service.
2. **Arrêts** : enregistrez chaque arrêt avec son début et sa fin. Choisissez un ticket d'incident lié à
   l'application et laissez les dates vides pour reprendre les siennes. Cochez **Arrêt planifié** pour une
   maintenance annoncée. Sans date de fin, l'arrêt est en cours.
3. **Disponibilité par mois** : quand un mois est terminé et que ses arrêts sont tous saisis, cliquez sur
   **Arrêts complets : confirmer**. Si votre outil de supervision donne déjà le taux, saisissez-le avec le
   nom de l'outil et du rapport.
4. **Plan de capacité** : ajoutez les ressources du service (personnes, stockage, licences...), puis une
   mesure de temps en temps. Pour une licence de GLPI, **Lire la licence GLPI maintenant** compte les
   postes attribués. Notez l'action prévue avant la saturation et enregistrez la **revue du plan**.

**Comment le taux est calculé.** Disponibilité = (temps de service convenu - arrêts non planifiés) /
temps de service convenu x 100. Le temps convenu est l'ensemble des heures de service du mois, moins les
arrêts planifiés qui tombent pendant ces heures. Des arrêts qui se chevauchent comptent une seule fois.

**Mois inconnu.** L'absence d'arrêt enregistré ne prouve pas qu'il n'y en a pas eu : un mois que personne
n'a confirmé reste « inconnu ». Si vous modifiez ensuite un de ses arrêts, le mois est à confirmer de
nouveau. Changer l'objectif ne change pas les mois déjà confirmés.

**Saturation prévue.** La date prolonge la tendance des mesures des douze derniers mois. Il faut au moins
trois mesures sur trente jours ; c'est une estimation, pas une certitude.

La page **Réglementations > Référentiels externes** montre tous les services suivis sous les preuves ISO/IEC
20000-1. Les revues à faire apparaissent dans **Mon espace GRC** du responsable. La période affichée, les
seuils et les délais se règlent dans **Configuration > Plugins > GRC Manager**, onglet **Référentiels**.

Il faut le droit de lire l'application et le droit du plugin sur la rubrique des réglementations. Un
ticket ou un changement lié que vous ne pouvez pas voir n'est pas nommé.
