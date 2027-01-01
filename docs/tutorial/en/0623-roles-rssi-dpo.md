### Appoint the CISO and the DPO (ISMS roles)

Control A.5.2 asks for the information security roles to be defined and allocated. The plugin
knows two key roles, the **CISO** and the **DPO**; for each one, it keeps a GLPI group and a
generic e-mail address.

1. Each role needs a GLPI group, for example "CISO" and "DPO", with the holder and their
   substitute. Create it in **Administration > Groups**, or from the roles block (see below). Leave **Can be notified** set to Yes on the group
   (the default) so that it receives the e-mails.
2. Open **Setup > Plugins > GRC Manager**, **People and policies** tab, **ISMS roles** block. For
   each role, choose the group and enter the generic address (a shared mailbox or a list, for
   example `dpo@example.org`, never a personal address), then **Save**. An address with an
   invalid format is refused.
3. If you had entered the DPO in the former text field, the update took it over: the address found
   became the generic address, the rest (name, phone) appears in a **To be reworked** note. Choose
   the group, then tick **The note has been reworked: delete it**.
4. Check the result in **GRC & Compliance > ISMS organisation > Responsibility matrix**: both
   roles, the active members of their group and their addresses are at the top of the page and in
   the PDF of the matrix, to show to the auditor.

The CISO group reads the documents of all internal audits; the record of processing activities
and the register of data breaches show the DPO group, its members and the generic address. For
the **New data breach exposures** notification (**Setup > Notifications**), add the **DPO group
(GRC Manager)**, **DPO generic address (GRC Manager)** or **CISO generic address (GRC Manager)**
recipients if needed.

The roles offered follow the active standards (**General** tab, **Active standards** box): the
CISO with ISO/IEC 27001, the DPO with GDPR, and the **Management system manager** with ISO 9001,
ISO 14001, ISO 45001 or TAPA. The button that adds the default functions (competences page)
follows the same rule. A role that is no longer offered keeps its group and address: it comes back
unchanged if its standard is activated again.

Without ISO/IEC 27001 active (for example ISO 9001 alone), the CISO role is not offered: the group
that reads the documents of all internal audits is then chosen directly in the **Controls, audits
and evidence** tab, **Internal audits** box (**Group** list, then **Save**). It is the same
setting: the CISO role takes it over unchanged if ISO/IEC 27001 is activated.

#### Create the groups from the roles block

Under each role without a group, **Create the group** suggests a name, which you can change. **Create
the missing groups** shows the whole list before creating the ones you tick. Nothing is created
without your request, neither at installation nor when a standard is activated.

- You need the GLPI right to create groups; otherwise the block says whom to ask.
- If a group with the same name already exists in the entity, it is offered instead of creating a
  second one. A group already chosen is never replaced.
- From GLPI 12, GLPI asks for your password again before creating a group, then resumes the request.
- The group is created empty: follow the **Add members** link. As long as it has no active member, the
  block says so, because nobody would be warned.

If a recent version of Configuration GLPI Auto is installed and active, its assistant creates these
groups: the block leads to it with a link, without its own buttons. The start checklist (**General**
tab) keeps the **Choose the group of each role** step as long as one is missing.

#### A different manager for each standard

When several standards are active, the same block offers a group and a generic address for each of them
(quality, environment, energy, TAPA...). An empty field keeps the **Management system manager**;
ISO/IEC 27001 follows the CISO, and the GDPR follows the DPO. After an update, nothing changes until you
choose something.

With several entities, **A different manager for an entity** sets an exception, which also applies to its
sub-entities. A group or an address left empty comes from the parent entity.

The manager is shown at the top of the section of the standard, in the responsibility matrix and in its
PDF.

#### Warn the manager of a standard

In **Setup > Notifications**, the notifications about a standard (audits, nonconformities, policies,
obligations, evidence, calibrations...) offer two recipients:

- **Manager of the standard (group)**: the members of the group who may read the record;
- **Generic address of the standard (short message with a link)**.

Neither is added by default. The standard is the one of the **Standards** tab of the record; a record of
several standards warns all their managers, once each. A record without a standard warns the management
system manager, or the manager of the only active standard.

A generic address is not a GLPI account: its rights cannot be checked. It therefore only receives the
event, the number of items and a link, whatever template is chosen. Confidential notifications do not
offer it; those about data subject requests and data breaches only offer the address of the DPO, with the
same short message.

**Try a generic address** puts a test message in the GLPI mail queue, if its e-mails are active.
