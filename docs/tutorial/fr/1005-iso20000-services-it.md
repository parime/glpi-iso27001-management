### Suivre ISO/IEC 20000-1 (services informatiques) avec les preuves de GLPI

ISO/IEC 20000-1 est la norme du système de management des services informatiques : catalogue,
niveaux de service, incidents, demandes, problèmes, changements, mises en production, actifs et
configuration. GLPI gère déjà tous ces objets : le plugin s'appuie sur eux pour apporter les preuves
de l'article 8. Le référentiel est désactivé par défaut.

1. Dans la configuration du plugin, onglet **Référentiels**, ouvrez la famille **Normes ISO**.
   Cochez **ISO/IEC 20000-1:2018**, puis cliquez sur **Enregistrer**.
2. Ouvrez la page **Référentiels** : la carte **ISO/IEC 20000-1:2018 : gestion des services
   informatiques** liste les exigences des articles 4 à 10, celles de l'article 8 regroupées par
   processus (portefeuille des services, relations et engagements, conception et changements,
   résolution et réalisation, assurance des services). Chaque ligne montre les mesures de l'Annexe A
   d'ISO 27001 reliées, quand le rapprochement est évident, et les modules du plugin qui y répondent
   (audits, revues de direction, non-conformités, risques, fournisseurs).
3. Sous la carte, **ISO/IEC 20000-1 : preuves tirées de GLPI** calcule un indicateur par processus
   sur les données de vos entités : incidents et demandes ouverts et part résolue dans le délai de
   résolution, problèmes en cours dont la cause est décrite, changements approuvés, changements avec
   un plan de déploiement et un plan de retour arrière (GLPI n'a pas d'objet propre aux mises en
   production), SLA et OLA définis, catégories et formulaires du catalogue, matériels du parc et
   applications reliées au parc. Choisissez la **période** (1, 3 ou 12 mois) puis cliquez sur
   **Mettre à jour**.
4. Le lien **Voir dans GLPI** de chaque ligne ouvre la recherche GLPI correspondante, par exemple les
   incidents dont le délai de résolution est dépassé. Gardez le résultat comme preuve pour l'audit.

Les indicateurs sont calculés en lecture seule : rien n'est écrit dans GLPI. Une ligne dont votre
profil ne peut pas lire les objets (tous les tickets, problèmes ou changements) affiche un cadenas
au lieu d'un chiffre. L'état de chaque exigence reliée à l'Annexe A apparaît aussi dans l'évaluation
par référentiel et dans le taux par référentiel du tableau de bord.

La norme est protégée par le droit d'auteur : le plugin ne reprend que les numéros des articles et
des résumés rédigés par le projet. Pour travailler avec le texte exact acheté par votre
organisation, importez-le en référentiel personnalisé ({{step:0580-import-custom-framework}}).
