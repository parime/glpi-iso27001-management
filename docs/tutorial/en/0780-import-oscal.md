### Importing an OSCAL catalog as a custom framework

A framework published in the OSCAL format (NIST JSON catalog, version 1.2.3) is imported directly,
without going through a spreadsheet: group, customer or sector requirements, or a catalog exported by
another instance of the plugin.

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Create or import a custom framework**
   block.
2. Choose the `.json` file in **CSV or OSCAL file**. The name and version can stay empty: they are
   taken from the catalog. Click **Analyse the file**.
3. The file is first checked against the official NIST schema: a non-compliant catalog is refused,
   with the deviations found, and nothing is saved. Otherwise the preview lists the requirements: each
   group gives the theme, each control a requirement (its label or identifier as code, its title, its
   statement as description, its links to Annex A controls).
4. Click **Confirm the import**. The framework is then used like one imported from a CSV file; the
   import is recorded in the audit log.

For a new version of the catalog, click **New version** next to the framework: requirements are
matched by code and updated without duplicates, and those that disappeared are marked as removed with
their status kept. To keep only part of the controls (OSCAL profile, baseline), see
{{step:0790-profil-oscal}}.
