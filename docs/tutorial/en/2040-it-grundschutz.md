### Applying the BSI IT-Grundschutz to your applications, processes and devices

IT-Grundschutz is the method of the German Federal Office for Information Security (BSI). Since 2026 its
requirements are published in German, in a free OSCAL catalog called Grundschutz++, under the CC BY-SA 4.0
licence. The plugin neither contains nor downloads this catalog: you import it yourself.

**Importing the catalog**

1. Download the file `Grundschutz++-resolved_catalog.json` from the
   [BSI library](https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek), folder
   `control_layer/Grundschutz++`.
2. Import it as explained in {{step:0780-import-oscal}}. The preview shows **BSI catalog (IT-Grundschutz)**, its
   source and its licence. The obligation (MUSS, SOLLTE, KANN), the security level and the object categories of
   each requirement are kept.
3. Open the framework and click **Enable**. The screen **GRC & Compliance > Regulations > National guides >
   IT-Grundschutz** then appears.

Was the catalog already imported with an earlier version of the plugin? Click **Import a new version** and
choose the same file: the levels and categories are filled in, and your assessments are kept.

**Describing your target objects**

4. Click **Create the target object of the whole organisation**: it gets the requirements without category,
   which concern the organisation and the management of security.
5. Click **Add a target object** and name an important item, or a group of similar items: "Mail server",
   "Office workstations". Ten identical workstations are checked once.
6. Tick the categories that describe it, **and also the more general ones**: a mail server is a mail application
   (E-Mail), an application (Anwendungen) and a system (IT-Systeme). The link in the form opens the BSI list
   with the parent categories.
7. Choose the **security level**: normal, or high if a failure or a leak would have serious consequences. The
   high level adds requirements and calls for a risk analysis.
8. In the **GLPI items** tab, attach the computers, software, processes, locations or suppliers concerned.
   Each of them then shows an **IT-Grundschutz target objects** tab that leads back here.

**Checking the requirements**

9. In the **Verification** tab, click the number of a requirement to read its text, then give its status, an
   owner, a due date and the evidence (a GLPI document). **Not applicable** requires a justification. If an
   expected requirement (SOLLTE) is not met, explain why.
10. To go faster, filter by module, tick several requirements and use **Apply to the ticked requirements**: only
    the fields you fill in are changed.
11. The **Risk analysis** tab lists the requirements not met. **Create the risk of this object** copies them into
    a new risk of the register, for you to assess.
12. For an auditor, **Export CSV** and **Export PDF**, at the top of the **Verification** tab, list every
    requirement of the object, assessed or not, with the source and the licence of the catalog. Keep these
    mentions if you share the file: the titles of the requirements are those of the BSI.

The target objects page gives the compliance rate of each object and the total; the same value exists as a card
for GLPI dashboards. Compliant counts 1, partially compliant 0.5, not assessed 0. Not applicable requirements are
left out, and an optional requirement (KANN) only counts once assessed. These checks do not change the general
assessment of the framework. This is a tracking aid, not a certification.
