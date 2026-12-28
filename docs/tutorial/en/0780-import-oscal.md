### Importing an OSCAL catalog as a custom framework

A framework published in the OSCAL format (NIST catalog, version 1.2.3, in JSON, XML or YAML) is imported directly,
without going through a spreadsheet: group, customer or sector requirements, or a catalog exported by
another instance of the plugin.

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Create or import a custom framework**
   block.
2. Choose the `.json`, `.xml` or `.yaml` file in **CSV or OSCAL file**: the format is recognised
   from the content. The name and version can stay empty: they are taken from the catalog. Click
   **Analyse the file**.
3. The file is first checked against the official NIST schema (XSD schema for XML, JSON schema for
   JSON and YAML): a non-compliant catalog is refused, with the deviations found, and nothing is
   saved. An XML file declaring a DOCTYPE or entities is refused. Otherwise the preview lists the requirements: each
   group gives the theme, each control a requirement (its label or identifier as code, its title, its
   statement as description, its links to Annex A controls). A parameter quoted in a text is replaced
   by its value; if the catalog leaves the value to be set, its label or the proposed choices are
   shown in brackets.
4. Click **Confirm the import**. The framework is then used like one imported from a CSV file; the
   import is recorded in the audit log.

For a new version of the catalog, click **New version** next to the framework: requirements are
matched by code and updated without duplicates, and those that disappeared are marked as removed with
their status kept. To keep only part of the controls (OSCAL profile, baseline), see
{{step:0792-profil-oscal}}.

**Large catalogs**: 16 MB at most in JSON or XML, 8 MB in YAML, and 2,000 requirements. The server may
accept less: the block says so, and its administrator then raises `upload_max_filesize` and
`post_max_size` in the PHP configuration. For a framework of more than 450 requirements, also raise
`max_input_vars` (1,000 by default in PHP, two fields per requirement), otherwise the last statuses
entered are not saved.
