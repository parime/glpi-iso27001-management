### Suivre la sensibilisation et l'hameçonnage de Mantra (exigence 7.3, mesure A.6.3)

Si vos collaborateurs suivent leurs modules de sensibilisation et reçoivent leurs simulations
d'hameçonnage dans Mantra (LibraCyber), GLPI peut en reprendre les résultats, en lecture seule.

1. Demandez à Mantra un identifiant et un secret de client de son API publique.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connexion à Mantra**,
   saisissez-les, choisissez l'entité des formations et campagnes créées (seuls ses utilisateurs
   sont rapprochés), puis **Enregistrer** et **Tester la connexion**. Si l'identifiant donne accès à
   plusieurs sociétés, le message les liste : saisissez la bonne dans **Identifiant de la société**.
3. Pour une synchronisation automatique, cochez l'interrupteur et choisissez la **fréquence** (une
   fois par jour par défaut).
4. Ouvrez Personnes et sensibilisation > **Sensibilisation (Mantra)** et cliquez sur
   **Synchroniser maintenant**. Chaque leçon devient une formation en ligne (note sur 100, seuil de
   réussite de Mantra), avec la progression de chaque personne ; les simulations d'hameçonnage
   deviennent une campagne par mois, avec les taux d'ouverture, de clic, d'informations
   communiquées et de signalement.
5. Le cadre **Personnes à accompagner** liste celles qui ont décroché ou pas commencé ; le cadre des
   **adresses Mantra sans utilisateur GLPI** signale les adresses à corriger dans GLPI.
6. Sur la fiche d'un utilisateur, l'onglet **Sensibilisation (Mantra)** montre son avancement, ses
   leçons et, avec le droit des registres sensibles, ses résultats aux simulations.
7. Les cartes du tableau de bord (taux de réalisation et de réussite des formations, tendance de
   l'hameçonnage, décrochages Mantra) et la preuve de la mesure A.6.3 comptent ces données.
