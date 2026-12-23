### Assess occupational hazards and risks (ISO 45001)

With ISO 45001 active (plugin configuration, **General** tab, active standards), the GRC menu has a
**Health and safety (ISO 45001)** section. Its first page, **Occupational hazards and risks**, is the
register of the risks to the health and safety of workers (clause 6.1.2 of the standard). In France,
it can serve as the single risk assessment document: the CSV or PDF export of the list gives the
inventory by work unit.

1. Give the right to your health and safety manager: **Administration > Profiles**, **GRC Manager**
   tab, row **Health and safety, ISO 45001**, and the **Access** box of the row **Standard: ISO
   45001**. At installation, only the Super-Admin has this right. The row is only offered when ISO
   45001 is active.
2. Click **Record a risk**. Describe the **risk** (for example "Fall when carrying boxes down the
   stairs"), the **work unit** (a team, a workshop, a trade or a work situation), the GLPI location if
   needed, the **type of hazard**, the **exposure situation** and the number of **people exposed**.
3. Rate the risk without taking the measures in place into account: **severity** and **probability**
   from 1 to 4. The score (severity x probability) gives the level: high from 9, medium from 4. This
   grid is a default choice: the employer chooses the method.
4. Describe the **measures in place**, then the **residual rating** (the risk that remains with these
   measures). It cannot exceed the initial rating; the current level follows it once it is given.
5. Plan the prevention **actions** with their **type**, from the most to the least effective following
   the general principles of prevention: avoid the risk, combat it at source, replace what is
   dangerous, collective protection, organisation and instructions, and last personal protective
   equipment. Give the **due date** and the **person in charge**, then set the status to **Actions in
   progress**. A risk is **Controlled** when the measures in place and the residual rating are given.
   A high risk treated only by personal protective equipment is flagged on the form.
6. Give the date of the **last update**: the assessment is reviewed at least once a year, and after
   any significant change or accident, with the workers concerned. If a measure is missing or an action
   was not carried out, **Create the nonconformity** attaches it to ISO 45001 (clause 6.1.2).

Above the list, one card per current level filters the list; two counters show the actions past their
due date and the risks not updated for more than 12 months. The **High occupational risks** card can
be added to the dashboard. Nothing changes automatically: the status is always chosen by the user.
Public sources (in French): INRS,
[occupational risk assessment](https://www.inrs.fr/demarche/evaluation-risques-professionnels),
[single risk assessment document](https://www.inrs.fr/demarche/document-unique) and
[general principles of prevention](https://www.inrs.fr/demarche/principes-generaux).
