### Mettre les politiques à disposition dans « Mes politiques »

« Mes politiques » (onglet des préférences de chaque utilisateur, à côté de **Politiques à lire**)
est la bibliothèque en lecture des politiques approuvées : chacun y retrouve, à tout moment, celles
qui lui sont destinées, dans leur version en vigueur, sans aucun droit sur le plugin.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Personnes**, bloc **Types de politiques
   dans « Mes politiques »**, cochez les types qui vous servent et ajoutez les vôtres, un par ligne.
2. Sur la fiche de chaque politique, choisissez son **Type de politique**, et donnez-lui un **Code**
   court (par exemple POL-SI-001) pour la retrouver facilement.
3. Choisissez sa **Confidentialité** :
   - **Publique** : toute personne connectée de l'entité la voit, même sans diffusion (charte,
     politique de sécurité générale, santé et sécurité au travail) ;
   - **Interne** (par défaut) : seules les personnes de son public la voient, une fois la politique
     diffusée ;
   - **Restreinte** : les personnes de son public, son responsable et les personnes qui peuvent modifier les
     politiques.
4. Pour une politique sensible, cochez **Journaliser les consultations** : chaque ouverture est
   alors notée (qui, quand, quelle version) dans l'onglet **Journal de consultation** de la
   politique. Ce sont des données personnelles : informez-en les lecteurs ; la page de lecture le
   leur rappelle.
5. Réglez la **durée de conservation** de ce journal dans le même bloc de la configuration
   (365 jours par défaut, 0 pour sans limite, 3650 jours au plus). Chaque jour, l'action
   automatique **policyconsultationretention** supprime les entrées plus anciennes, et les entrées
   d'un utilisateur purgé de GLPI disparaissent avec lui. Inscrivez ce traitement dans votre
   registre des traitements : finalité « prouver que les lecteurs ont eu accès aux politiques
   sensibles », personnes concernées « lecteurs des politiques », données « identifiant, date et
   version consultée », destinataires « gestionnaires des politiques », durée « celle réglée ici ».

Dans « Mes politiques », les lecteurs cherchent par code, par nom ou par un mot du texte (sans
tenir compte des majuscules ni des accents) et filtrent par type. Un extrait montre le passage
trouvé. Seules les politiques qui leur sont destinées sont cherchées : une politique réservée à la
direction n'apparaît jamais, ni en résultat ni dans les compteurs.

Le public (groupes, profils et entités de l'onglet **Prise de connaissance**) est celui du moment :

- une personne qui entre dans le groupe après le lancement de la campagne lit la politique et la
  confirme ; elle reçoit la demande le lendemain au plus tard, avec le même délai compté depuis son
  arrivée ;
- une personne qui en sort ne peut plus ouvrir ni le texte ni les documents. Ses confirmations
  restent enregistrées ; si elle n'avait pas confirmé, elle n'est plus comptée dans le taux ni
  relancée ;
- pour retirer l'accès à une politique, il suffit donc de modifier son public.

Un document joint à une politique peut être un fichier ou un **lien web** (champ **Lien web** de la fiche du
document, adresse commençant par http:// ou https://) : le lien s'ouvre dans un nouvel onglet et sa
consultation est notée comme celle d'un fichier. Si un fichier n'est plus sur le serveur, les lecteurs voient
**Document non disponible** avec la personne à prévenir, et la fiche de la politique le signale à qui peut la
modifier.
