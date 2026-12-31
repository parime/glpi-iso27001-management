### Vérifier que vos connecteurs lisent toujours leurs outils

Un mot de passe expiré, un certificat changé, et une lecture automatique s'arrête sans bruit : la page garde les
anciennes données. GRC le dit maintenant à deux endroits.

1. Ouvrez une page dont les données viennent d'un outil, par exemple **Sécurité des actifs** ou **Virtualisation**. Si
   la dernière lecture a échoué, un encadré rouge l'annonce en haut : nom de l'outil, raison, et date de la dernière
   lecture réussie quand elle est connue.
2. Si vous avez le droit de configurer GRC, cliquez sur le nom de l'outil : le bloc de ses réglages s'ouvre. Sinon,
   transmettez la raison affichée à la personne qui administre GRC.
3. Corrigez le réglage, enregistrez, puis cliquez sur le bouton de test du bloc.
4. Pour voir tous les outils d'un coup, ouvrez **Configuration**, onglet **Connecteurs** : le tableau **État des
   connecteurs** est en haut. Les lectures en échec viennent en premier, puis les outils jamais lus. La dernière
   colonne dit quoi faire.

L'encadré disparaît à la prochaine lecture réussie. Un outil dont vous avez arrêté la lecture automatique reste dans le
tableau, mais n'est plus annoncé en haut des pages. Chacun ne voit que les outils des pages et des entités auxquelles il
a accès.

**Fichiers CSV.** Les imports reconnaissent les noms de colonnes en français comme en anglais, avec ou sans accents :
« Hôte », « hote » et « host » donnent le même résultat.
