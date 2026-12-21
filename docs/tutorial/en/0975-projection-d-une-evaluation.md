### Project an assessment onto another framework

Once a correspondence table is imported ({{step:0970-correspondances-entre-referentiels}}), the
assessment of a framework can be read in another one: for example the state of your ISO 27001
controls seen from NIS2, or from the security framework of your group.

1. Open **Regulations > Correspondences between frameworks**, **Project an assessment onto another
   framework** frame.
2. In **Assessment of**, choose the source: ISO 27001 (Statement of Applicability of the active
   entity, with its evidence) or a custom framework (its self-assessment). The other built-in
   frameworks have no assessment of their own: their state is already shown in **Assessment by
   framework**. In **Projected onto**, choose the target, then click **Preview**.
3. The badges count the requirements of the target by deduced level. A requirement is **met** only
   if a source requirement that fully covers it (equivalent, or broader) is implemented; it is
   **partially met** if a linked requirement is done or in progress without covering it fully. The
   **Deduced from** column gives, for each requirement, the source requirements, their relationship,
   their state and the table used; **No correspondence** flags the requirements that no table links.
   The preview changes nothing.
4. If the target is a custom framework you can edit, check the requirements to fill in (only those
   not yet assessed can be checked) and click **Copy the checked levels into the assessment**. An
   existing assessment is never replaced; the comment of each copied requirement names the source,
   and the copy is written to the audit log.
