### Alerter la cellule de crise et suivre les confirmations (mesure A.5.29)

1. Activez la fonction, désactivée par défaut : page de configuration du plugin, onglet **Risques et
   incidents**, cadre **Alertes de crise**. Réglez le délai laissé pour confirmer (15 minutes par
   défaut). Vérifiez que les notifications par courriel de GLPI fonctionnent : c'est GLPI qui envoie
   le message. **GLPI n'envoie ni SMS ni appel téléphonique** : gardez une procédure par téléphone
   pour le cas où la messagerie est elle-même en panne.
2. Préparez l'annuaire à l'avance : dans **Assistance > Crise et continuité**, onglet **Modèles de
   messages de crise**, la **Liste de diffusion** du modèle désigne chaque titulaire et ses
   suppléants. Les personnes doivent avoir un compte GLPI actif et un profil dans l'entité ; les
   autres sont écartées et comptées à l'écran.
3. Ouvrez la salle de crise d'un exercice ou d'une cellule de crise, ou l'onglet **Alertes de crise**
   d'un plan de continuité, puis cliquez sur **Préparer une alerte**. Rien n'est envoyé à cette étape.
4. Relisez l'objet et le message : toutes les personnes cochées les lisent, même sans droit sur
   l'incident. Décochez celles à ne pas appeler. Depuis un plan, dites s'il s'agit d'un exercice ou
   d'une alerte réelle ; un exercice est annoncé dans l'objet et au début de chaque message.
5. Cochez la confirmation et cliquez sur **Lancer l'alerte**. Chaque personne reçoit un courriel avec
   un lien. Elle se connecte à GLPI et répond **Je suis disponible**, **J'ai bien reçu l'alerte** ou
   **Je suis indisponible**. L'alerte apparaît aussi dans **Mon espace GRC**. Personne ne peut
   répondre à la place d'un autre.
6. Suivez les réponses sur la page de l'alerte, actualisée toutes les 30 secondes. Les numéros de
   téléphone viennent des fiches GLPI et ne sont montrés qu'aux personnes qui gèrent la crise.
7. Quand un titulaire se dit indisponible ou ne répond pas dans le délai, la ligne passe à
   « Suppléant à appeler » : cliquez sur **Appeler le suppléant maintenant**. Si vous avez coché la
   suite automatique au lancement, la tâche planifiée de GLPI s'en charge. Chaque personne n'est
   appelée qu'une fois.
8. Cliquez sur **Terminer l'alerte** quand la cellule est réunie. L'alerte se termine aussi avec la
   salle de crise, et au plus tard après 24 heures.
9. Le **délai de mobilisation** (moment où chaque ligne a au moins une confirmation) figure dans le
   rapport PDF de l'exercice et dans le journal de crise, sans nom ni numéro. Comparez-le d'un
   exercice à l'autre.
