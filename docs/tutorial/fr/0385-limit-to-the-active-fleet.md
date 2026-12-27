### Limiter la sécurité du parc au matériel actif

Par défaut, les pages de Parc > Sécurité du parc reprennent tout l'inventaire de GLPI, y compris le
matériel en stock, retiré ou perdu. Vous pouvez les limiter au matériel réellement en service, selon
un ou plusieurs statuts GLPI. Il faut le droit de modifier la rubrique Sécurité du parc.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Matériel actif**.
2. Dans **Statuts du matériel actif**, choisissez un ou plusieurs statuts (par exemple « En
   service »). Un statut parent englobe tous ses sous-statuts, y compris ceux créés plus tard :
   choisir « En service » retient aussi « En service > Prêt ».
3. La case **Compter aussi le matériel sans statut** est cochée par défaut : une machine tout juste
   inventoriée n'a souvent pas encore de statut et reste ainsi visible. Décochez-la si tout votre
   matériel en service porte un statut.
4. Enregistrez. Les vulnérabilités du parc, les machines les plus exposées, les logiciels à
   surveiller, la fin de vie et les garanties, les contrôles techniques, le chiffrement, les
   correctifs, la journalisation, la supervision, les contrôleurs de gestion, les sauvegardes, la
   couverture EDR, la conformité des postes et la virtualisation, ainsi que leurs indicateurs, ne
   comptent plus que ce matériel. Ces pages affichent « Parc limité aux statuts : ... », avec un
   lien vers le réglage pour qui peut le modifier.
5. Sur la fiche d'un matériel hors du parc actif, l'onglet **Sécurité 360°** reste complet et le
   signale. Pour revenir à tout l'inventaire, videz la liste des statuts.
