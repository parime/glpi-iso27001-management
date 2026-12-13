### Fixed

- Correct the signed integer type of the three security-incident template references on GLPI entities, ITIL categories, and profiles. The installer changes only columns that need migration and stops with an explicit error if negative references are found. Closes #1512.
