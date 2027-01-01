# Mesures sur un gros jeu de données / Large data set measurements

À lancer **à la main**, jamais en CI, sur une instance GLPI **jetable** : le générateur crée des milliers de
fiches fictives et deux comptes au mot de passe connu.

| Script | Rôle |
|---|---|
| `seed.php [facteur\|purge]` | insère par lots le jeu de données (facteur 1 par défaut, `0.1` pour un essai rapide) ; relancé, il retire d'abord ce qu'il avait créé ; `purge` ne fait que retirer |
| `probe.php` | relevé côté serveur : durée, nombre de requêtes SQL, mémoire ; ne fait rien sans l'en-tête `X-Grc-Probe` |
| `measure.php` | ouvre les pages et les onglets avec un compte, ou lance les tâches planifiées ; compare deux relevés |

```sh
# 1. Le relevé, chargé avant chaque page (puis redémarrer le serveur web)
echo "auto_prepend_file=$PWD/plugins/grcmanager/tests/security/volume/probe.php" > /usr/local/etc/php/conf.d/zz-probe.ini

# 2. Le jeu de données, depuis la racine de GLPI, avec l'utilisateur du serveur web
php plugins/grcmanager/tests/security/volume/seed.php

# 3. Les pages avec chacun des deux comptes, puis les tâches planifiées
cd plugins/grcmanager/tests/security/volume
php measure.php pages volume-admin /tmp/avant-admin.json
php measure.php pages volume-filiale /tmp/avant-filiale.json
php measure.php crons /tmp/avant-taches.json

# 4. Après la correction, sur la MÊME instance : relancer seed.php, mesurer, comparer
php measure.php compare /tmp/avant-admin.json /tmp/apres-admin.json
```

- Un dernier argument (expression régulière) limite la mesure à quelques pages ou tâches.
- `GRC_VOLUME_URL` (défaut `http://localhost`), `GRC_VOLUME_PASSWORD` (défaut `volume`), `GRC_VOLUME_SAVE`
  (dossier où garder les réponses, pour comparer le contenu affiché avant et après).
- À corriger : ce qui dépasse 2 secondes ou 300 requêtes. Le garde-fou de la CI est ailleurs :
  `tests/Integration/LargeVolumeBatchTest.php` vérifie que le nombre de requêtes de plusieurs écrans n'augmente
  pas avec le nombre de fiches, sans dépendre de la vitesse de la machine.

## English

Run **by hand**, never in CI, on a **disposable** GLPI instance. `seed.php` inserts the fictitious data in batches
(run it again to start afresh, `purge` to remove it), `probe.php` records the time, SQL queries and memory of each
page that carries the `X-Grc-Probe` header, and `measure.php` opens the pages with one of the two accounts, runs the
scheduled tasks, or compares two records. Commands and variables: see above. Fix whatever takes more than 2 seconds
or 300 queries; the CI guard is `tests/Integration/LargeVolumeBatchTest.php`, which does not depend on machine speed.
