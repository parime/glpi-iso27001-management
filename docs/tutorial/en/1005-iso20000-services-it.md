### Following ISO/IEC 20000-1 (IT services) with the evidence of GLPI

ISO/IEC 20000-1 is the standard for the IT service management system: catalogue, service levels,
incidents, requests, problems, changes, releases, assets and configuration. GLPI already manages all
these items: the plugin relies on them to bring the evidence of clause 8. The framework is disabled by
default.

1. In the plugin configuration, **Frameworks** tab, open the **ISO standards** family. Tick
   **ISO/IEC 20000-1:2018**, then click **Save**.
2. Open the **Reference frameworks** page: the **ISO/IEC 20000-1:2018: IT service management** card
   lists the requirements of clauses 4 to 10, those of clause 8 grouped by process (service portfolio,
   relationships and commitments, design and changes, resolution and fulfilment, service assurance).
   Each row shows the related ISO 27001 Annex A controls, when the link is obvious, and the modules of
   the plugin that help meet it (audits, management reviews, nonconformities, risks, suppliers).
3. Below the card, **ISO/IEC 20000-1: evidence drawn from GLPI** computes one indicator per process on
   the data of your entities: incidents and requests opened and the share solved within the time to
   resolve, problems in progress with a documented cause, approved changes, changes with a deployment
   plan and a backup plan (GLPI has no release object of its own), SLAs and OLAs defined, catalogue
   categories and forms, assets in the inventory and applications linked to assets. Choose the
   **period** (1, 3 or 12 months), then click **Update**.
4. The **See in GLPI** link of each row opens the matching GLPI search, for example the incidents whose
   time to resolve is exceeded. Keep the result as evidence for the audit.

The indicators are computed read only: nothing is written in GLPI. A row whose items your profile
cannot read (all tickets, problems or changes) shows a padlock instead of a figure. The state of each
requirement linked to Annex A also appears in the assessment by framework and in the rate by framework
of the dashboard.

The standard is protected by copyright: the plugin only uses the clause numbers and summaries written
by the project. To work with the exact text your organisation bought, import it as a custom framework
({{step:0580-import-custom-framework}}).
