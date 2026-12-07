### Changed

- **Contrôles de sécurité communs v1.13.0 : pages de calcul sous le seuil de 3 s en CI** (issue #1149). Le
  parcours des pages installait le plugin sans ses traductions compilées (les `.mo` ne sont pas
  versionnés, #985) : chaque libellé traduit réécrivait alors le cache des traductions de GLPI, et
  la préparation à la certification, le calendrier de conformité ou les mesures bloquées mettaient
  5 à 9 s au lieu de 0,1 à 0,2 s. Les contrôles communs compilent désormais les traductions avant le
  parcours, comme dans l'archive publiée ; les 18 exceptions de lenteur du parcours sont retirées.
  Les utilisateurs n'étaient pas concernés : l'archive publiée contient les `.mo`.
  Le contraste des liens est aussi contrôlé souris hors de la page : le pointeur laissé par un clic
  faisait mesurer un lien survolé (échec intermittent sur la gestion des serveurs).
