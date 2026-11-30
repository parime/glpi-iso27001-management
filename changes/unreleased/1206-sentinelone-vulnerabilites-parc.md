### Added

- **Vulnérabilités SentinelOne suivies dans « Vulnérabilités du parc »** (issue #1206). Dans Parc >
  Sécurité du parc > Vulnérabilités du parc, le cadre « Détectées sur les ordinateurs
  (SentinelOne) » remplace « Détectées par SentinelOne seulement » et suit chaque vulnérabilité
  applicative remontée par SentinelOne comme celles de la veille : date de première détection,
  criticité (CVSS, KEV, EPSS), échéance de la politique de délais de correction (classification de
  l'ordinateur et contexte compris), dérogation validée qui couvre la CVE, statut ouvert ou corrigé
  (une vulnérabilité que SentinelOne ne signale plus passe corrigée, et rouvre si elle revient), et
  ticket de remédiation lié à l'ordinateur, créé à la demande, un seul par vulnérabilité. Une ligne
  par ordinateur et CVE : la même CVE vue aussi par Wazuh ou trouvée par la veille sur le même
  ordinateur reste une seule ligne qui liste ses sources, et n'est plus répétée dans « Détectées par
  Wazuh seulement ». Les filtres « Prioritaires » et « En retard » s'appliquent au cadre. Le seuil de
  criticité minimale du connecteur (#1160) s'applique toujours avant l'enregistrement. À la mise à
  jour, les vulnérabilités SentinelOne déjà importées sont reprises, avec la date de leur dernière
  lecture comme première détection.
