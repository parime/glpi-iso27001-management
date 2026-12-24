### Importing a CISO Assistant library as a custom framework

The open source tool CISO Assistant publishes several hundred framework libraries in YAML (CyFun,
BSI C5, IEC 62443, CMMC, Essential Eight, NIST CSF...). A file you have obtained yourself is
imported without conversion. The plugin downloads and ships no library.

1. Get the `.yaml` file of the framework from the public CISO Assistant repository
   (https://github.com/intuitem/ciso-assistant-community/tree/main/backend/library/libraries) and
   read its licence (`copyright` field at the top of the file). Some libraries reproduce the text of
   protected standards (ISO, IEC...): you must be entitled to use that content.
2. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Create or import a custom
   framework** block. Choose the file in **CSV, OSCAL or CISO Assistant file** (5 MB at most). The
   name and version can stay empty: they are taken from the library.
3. Optional: in **CISO Assistant mapping to ISO/IEC 27001:2022**, add the mapping file of the same
   library to ISO 27001:2022 (for example `mapping-nist-csf-2.0-to-iso27001-2022.yaml`): the
   requirements are linked to Annex A controls, which gives their compliance rate.
4. Click **Analyse the file**. The preview shows the provider, the publication date, the **licence
   and copyright** of the library, the number of sections used as themes and what is not imported
   for lack of an equivalent (risk matrices, threats, reference controls, implementation groups,
   questions). Each assessable node becomes a requirement: its reference as code, its name and its
   description, in your language when the library translates it.
5. Click **Confirm the import**. The licence stays displayed on the framework page.

For a new version of the library, click **New version** next to the framework: requirements are
matched by code, without duplicates. A CISO Assistant mapping between two frameworks of the plugin
is imported in the **Correspondences between frameworks** block
({{step:0970-correspondances-entre-referentiels}}).
