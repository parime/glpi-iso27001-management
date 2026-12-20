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
"""Issue #1446 : extrait la liste des licences SPDX embarquée (resources/spdx/license-list.json).

Source unique : les fichiers officiels json/licenses.json et json/exceptions.json d'une version
publiée du dépôt https://github.com/spdx/license-list-data (liste affichée sur
https://spdx.org/licenses/ et https://spdx.org/licenses/exceptions-index.html).

Ne garde, pour chaque licence et chaque exception, que l'identifiant court, le nom complet et
l'indicateur « identifiant obsolète » (isDeprecatedLicenseId). Aucune donnée n'est ajoutée ; aucun
texte de licence n'est copié. Le plugin ne télécharge jamais cette liste : on la met à jour ici, à
la main, avec une nouvelle version publiée.

Usage : python3 tools/spdx_compact.py <licenses.json> <exceptions.json> [resources/spdx/license-list.json]
"""

import json
import sys


def block(items, key):
    rows = []
    for item in sorted(items, key=lambda x: x[key].lower()):
        value = [item['name'], 1 if item.get('isDeprecatedLicenseId') else 0]
        rows.append(json.dumps(item[key], ensure_ascii=False) + ':' + json.dumps(value, ensure_ascii=False))
    return '{\n' + ',\n'.join(rows) + '\n}'


def main() -> int:
    if len(sys.argv) < 3:
        print(__doc__)
        return 2
    with open(sys.argv[1], encoding='utf-8') as handle:
        licenses = json.load(handle)
    with open(sys.argv[2], encoding='utf-8') as handle:
        exceptions = json.load(handle)
    version = licenses['licenseListVersion']
    text = (
        '{\n"source":' + json.dumps('https://github.com/spdx/license-list-data/tree/v' + version + '/json')
        + ',\n"licenseListVersion":' + json.dumps(version)
        + ',\n"releaseDate":' + json.dumps(str(licenses.get('releaseDate', ''))[:10])
        + ',\n"licenses":' + block(licenses['licenses'], 'licenseId')
        + ',\n"exceptions":' + block(exceptions['exceptions'], 'licenseExceptionId')
        + '\n}\n'
    )
    json.loads(text)
    target = sys.argv[3] if len(sys.argv) > 3 else 'resources/spdx/license-list.json'
    with open(target, 'w', encoding='utf-8', newline='\n') as handle:
        handle.write(text)
    print(f'{target}: SPDX {version}, {len(licenses["licenses"])} licences, {len(exceptions["exceptions"])} exceptions')
    return 0


if __name__ == '__main__':
    sys.exit(main())
