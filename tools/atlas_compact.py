#!/usr/bin/env python3
# -------------------------------------------------------------------------
# GLPI GRC Manager plugin for GLPI
# Copyright (C) 2026 Vincent GUILLOTTE
# https://github.com/parime/glpi-grc-manager
# -------------------------------------------------------------------------
# LICENSE
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version. See LICENSE for the full text.
# -------------------------------------------------------------------------
"""Issue #880 : extrait le catalogue MITRE ATLAS embarqué (resources/mitre-atlas.json).

Source unique : le fichier officiel publié par MITRE dans https://github.com/mitre-atlas/atlas-data
(dist/v6/ATLAS-<version>.yaml ; dist/ATLAS.yaml est déclaré obsolète par MITRE depuis le format 6).
Données ATLAS : Copyright 2021-2026 MITRE, licence Apache 2.0 (fichier LICENSE du dépôt officiel),
voir resources/mitre-atlas-LICENSE.txt.

Ne garde que les tactiques (ordre de la matrice), les techniques et sous-techniques (tactiques
« achieves », parent « specializes », plateformes, maturité) et les mesures d'atténuation (catégories,
phases, techniques « mitigates » avec la précision de MITRE pour chacune). Modifications apportées
(Apache 2.0, section 4 b) : études de cas, entités et logiciels retirés ; liens Markdown des
descriptions ramenés à leur texte, renvois bibliographiques « [[...]] » retirés. Aucune donnée
n'est ajoutée.

Usage : python3 tools/atlas_compact.py <ATLAS-<version>.yaml> [resources/mitre-atlas.json]
Dépendance : PyYAML (outil de maintenance, pas utilisé par le plugin).
"""

import hashlib
import json
import re
import sys

import yaml

SOURCE_URL = 'https://github.com/mitre-atlas/atlas-data'
NOTICE = (
    'MITRE ATLAS(TM) data, Copyright 2021-2026 MITRE, licensed under the Apache License, Version 2.0 '
    '(resources/mitre-atlas-LICENSE.txt, http://www.apache.org/licenses/LICENSE-2.0). '
    'Changes by GRC Manager: tactics, techniques and mitigations only; Markdown links turned into plain text, '
    'citation markers removed.'
)
LINK = re.compile(r'\[([^\]]+)\]\([^)]*\)')
# Renvois aux références bibliographiques de MITRE (« [[gemini-phishing]] »), non repris ici.
CITATION = re.compile(r'[ \t]*\[\[[^\]]+\]\]')


def plain(text):
    """Texte d'une description, liens Markdown ramenés à leur libellé, sans renvois bibliographiques."""
    return CITATION.sub('', LINK.sub(r'\1', (text or '').strip())).strip()


def main(source, target):
    with open(source, 'rb') as handle:
        raw = handle.read()
    data = yaml.safe_load(raw.decode('utf-8'))
    collection = data['collection']
    relations = data['relationships']

    order = sorted(relations['ATLAS-matrix']['sequences'], key=lambda rel: rel['position'])
    tactics = []
    for rel in order:
        tactic = data['tactics'][rel['target']]
        tactics.append({
            'id': tactic['id'],
            'name': tactic['name'],
            'description': plain(tactic['description']),
        })

    techniques = []
    for tid in sorted(data['techniques']):
        technique = data['techniques'][tid]
        rel = relations.get(tid, {})
        parents = [r['target'] for r in rel.get('specializes', [])]
        techniques.append({
            'id': tid,
            'name': technique['name'],
            'parent': parents[0] if parents else '',
            'tactics': [r['target'] for r in rel.get('achieves', [])],
            'platforms': technique.get('platforms', []),
            'maturity': technique.get('maturity', ''),
            'description': plain(technique['description']),
        })

    mitigations = []
    for mid in sorted(data['mitigations']):
        mitigation = data['mitigations'][mid]
        mitigations.append({
            'id': mid,
            'name': mitigation['name'],
            'categories': mitigation.get('categories', []),
            'phases': mitigation.get('lifecycle-phases', []),
            'description': plain(mitigation['description']),
            'techniques': [
                {'id': r['target'], 'how': plain(r.get('description', ''))}
                for r in relations.get(mid, {}).get('mitigates', [])
            ],
        })

    out = {
        'source': 'MITRE ATLAS ' + str(collection['version']),
        'version': str(collection['version']),
        'date': str(collection['modified-date']),
        'format_version': str(data['format-version']),
        'url': SOURCE_URL,
        'file': 'dist/v6/ATLAS-' + str(collection['version']) + '.yaml',
        'sha256': hashlib.sha256(raw).hexdigest(),
        'license': 'Apache-2.0',
        'notice': NOTICE,
        'tactics': tactics,
        'techniques': techniques,
        'mitigations': mitigations,
    }
    with open(target, 'w', encoding='utf-8', newline='\n') as handle:
        json.dump(out, handle, ensure_ascii=False, indent=1)
        handle.write('\n')
    print(f"{out['source']} ({out['date']}) : {len(tactics)} tactiques, {len(techniques)} techniques, "
          f"{len(mitigations)} mesures -> {target}")


if __name__ == '__main__':
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2] if len(sys.argv) > 2 else 'resources/mitre-atlas.json')
