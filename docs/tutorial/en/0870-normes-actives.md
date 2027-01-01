### Choose the standards handled by the plugin

Not every organisation needs every standard: some only run their ISMS (ISO/IEC 27001), others add
the GDPR or quality (ISO 9001). The plugin only shows the standards you activate.

1. Open **Setup > Plugins > GRC Manager**, **General** tab, **Active standards** box. It is shown
   with the right to read the plugin configuration; saving needs the right to update it.
2. Each standard has its box, with an **Active** or **Not active** badge: ISO/IEC 27001 (ISMS),
   ISO 9001 (quality), ISO 14001 (environment), ISO 45001 (occupational health and safety), TAPA
   (supply chain security) and GDPR (personal data protection).
3. Tick the standards to handle, then click **Save**. Keep at least one: with no box ticked,
   nothing is changed and a message says so.

The setting applies to the whole installation. Deactivating a standard deletes no data: activating
it again brings back all its records. After an update nothing changes: the ISMS stays active, and
the GDPR too as soon as its register holds a record.

When the GDPR is not active, the **Privacy (GDPR)** section leaves the menu, with its screens and
its tabs on other records; an old address of one of its pages shows a message that names the
standard and says where to activate it. The **Personal data protection** right is no longer shown
in the **GRC Manager** tab of the profiles, and is not changed. Everyone
sees the new menu on the next page they open, without signing in again.

The **Dashboard** and the **Reference frameworks** page name the **Other standards available**, those
that are not active. With the right to update the plugin configuration, **Activate a standard** opens
the setting; otherwise the line says to ask the administrator. **Hide** removes it on your browser,
until the list changes. To hide it for everyone, untick **Name the standards that are not active** in
the **Active standards** box.

Without ISO/IEC 27001 (ISO 9001 alone, for example), the scoping and the approvals of the Statement
of Applicability are no longer offered, the start checklist no longer asks to scope the SoA, and
the labels specific to the ISMS become neutral: the common right is called **Governance, risks and
compliance**, the section **Management system organisation**, the dashboard view **Overview**.
Risks, controls, audits, nonconformities and documents stay available. The controls section is then
called **Security controls**: the header of the list no longer cites the Statement of Applicability
and the **Management approval** button is no longer shown. **My GRC space** and the e-mail digest
no longer offer to approve a pending version of the SoA.

The organisation screens follow the same rule: the **ISMS roles** block of the **People and
policies** tab becomes **Management system roles**, the responsibility matrix (page, PDF, archive
and acknowledgement e-mail) speaks of **management system activities**, the competences page of
**management system functions**, and **My GRC space** shows **My responsibilities in the
management system**. The help of these pages cites clauses 5.3 and 7.2 of the ISO management
system standards instead of ISO/IEC 27001. With ISO/IEC 27001 active, these screens still speak of
the ISMS.

The audit screens too: the audit checklist offers the **management system requirements (clauses 4
to 10)**, the coverage page and the audit programme speak of the requirements and processes of the
management system, like the certification sampling and the coverage rules. The group that reads the
documents of all audits (**Internal audits** block of the **Controls, audits and evidence** tab of the configuration, **Team** and **Audit
checklist** tabs of an audit) is called **Group with access to all audits** instead of **CISO
group**. The help of the audit, programme and sampling pages cites clauses 9.2 and 9.2.2 of the ISO
management system standards and ISO/IEC 17021-1 instead of ISO/IEC 27001 and 27006-1.

The dashboard follows the active standards. ISO 9001, ISO 14001, ISO 45001, TAPA and GDPR each have
three cards (open nonconformities, internal audits by status, objectives by status) that only count
the items linked to the standard; they are placed on the overview, one row per active standard. The
Statement of Applicability cards are only placed when ISO/IEC 27001 is active. Common cards (risks,
nonconformities, actions, audits) always stay. Activating a standard adds its cards in a free spot;
deactivating it removes nothing from your dashboard: its cards are only hidden.

Without ISO/IEC 27001, the steering screens also speak of the management system: the dashboard is
called **GRC Manager - Overview** and its cards **Management system consistency gaps** and
**Management system objectives by status**; the page and PDF report of the **Management system
consistency checks**; on the **Maturity score** page, the components **Applicable controls
implemented** and **Management system requirements (clauses 4 to 10) met** and the chart **Control
implementation by theme**; the management review preparatory file (PDF) and the context report
(columns **Effect on the management system**, **Requirements retained by the management system**,
**Links with the management system**). The effectiveness test reminders and the escalation of
automated tests warn the **group with access to all audits** instead of the **CISO group**. The
dashboard takes its new name when you save the active standards, unless you renamed it yourself.
In that case, the **Frameworks** tab of the configuration no longer offers ISO/IEC 27001 Annex A:
its box is greyed out, marked **Standard not active**, with a link to the **Active standards** box.
It keeps its state, and the controls already created stay with their data. NIS2, DORA and custom
frameworks stay available.

Without ISO/IEC 27001, the CISO group keeps its role: it reads all audits and receives the alerts
(expected backups, data breaches, fleet vulnerabilities, risk indicators, process recovery tests).
It is then called **Group with access to all audits** and is chosen in the **Internal audits** block
of the **Controls, audits and evidence** tab of the configuration. The help
of these alerts, the copies of training quizzes and the recipients of GLPI notifications use this
name. The start checklist does not require it.

The other ISO/IEC 27001 screens follow the same rule: without the standard, the **evidence pack**
for the auditor, the **OSCAL export** of the Statement of Applicability and the **HDS** framework
(whose certification relies on ISO/IEC 27001: its box is greyed out like the Annex A one) are no
longer offered, and their old addresses are refused. Clauses 4 to 10, common to the management
system standards, stay offered as **Management system requirements (clauses 4 to 10)**. The
help of the common pages (context, compliance obligations, policies, objectives, competences,
trainings, management review, nonconformities) cites the clauses of the ISO management system
standards instead of ISO/IEC 27001; the dashboard, the maturity score, the consistency checks, the
certification readiness and the scanner and cloud imports speak of the **management system**.

## Granting access to a standard

In **Administration > Profiles**, **GRC Manager** tab, each active standard has a line
**Standard: ...** with a single **Access** box. It limits the profile to the screens and data of the
ticked standards; what it can do there (read, create, update, delete) still follows the section
lines. For example, a profile that has the **Security controls (SoA)** section without access to the
ISMS sees the controls, but not the Statement of Applicability, which belongs to ISO/IEC 27001. GDPR
keeps its **Personal data protection** line.

On update, each profile that already had access to the module receives access to the ISMS; no other
standard is granted, except to the Super-Admin. Tick the ISO 9001 access for your quality manager,
for example.

Audits, nonconformities, objectives, management reviews and policies are shared by several
standards, as are the issues and interested parties of the context of the organisation and the
legal, regulatory and contractual obligations. An item linked to a standard is only visible to the profiles that can access it; an item
without any link is visible to every profile that can access at least one standard.

To link one of these items, open its **Standards** tab, tick the standards concerned among those you
can access, then click **Save**. The standards you cannot see stay linked. A linked item always keeps
at least one standard.

To link several at once, tick them in their list, then **Actions** > **Link to a standard**: choose
the standard and **Add this standard** or **Remove this standard**. Only the items you can update
change; an item that would lose its last standard is left unchanged.

To filter by standard:

- in a list, add the **Standards** criterion (**is**, **is not**, **contains**); it is also shown as
  a column and follows the CSV, PDF and ODS exports. **Standards is ISO 9001** only keeps the items
  linked to ISO 9001; the **No standard linked** value finds those without any standard;
- on the dashboard, add the **Standard** filter: the cards of audits, nonconformities and actions,
  objectives, management reviews, policies and obligations then only count the items of that
  standard and those without any link, which belong to every standard.

Only the active standards your profile can access are offered: the filter never shows more than
what you already see.

The same rule applies wherever these items appear: dashboard cards, **My space** and its email
digest, the PDF audit programme report, the management review file and the assistant (MCP). Email
reminders (overdue corrective action, policy review due, audit evidence submitted) only go to people
who can access one of the standards of the item; for an item without any link, nothing changes.
Interested parties and obligations also follow it in the compliance calendar, the official contacts
and crisis communication, the log coverage and their review reminders.

Computed indicators follow the same rule: the maturity score, NIS2 and ISO 27001 readiness, the
consistency check and the gap stock only count the items of your standards, plus those without any
standard. A quality manager alone therefore does not see an audit or a nonconformity linked only to
the ISMS counted there.

## Management review and reports per standard

A management review linked to one or more standards (**Standards** tab of the review) prepares its
file for those standards only. The **Preparatory file** tab shows the standards of the review; the
archived PDF, the PowerPoint slides, the actions of previous reviews and the **Objectives
discussed** list of the form only include the items of those standards, plus those without any
link, always within your rights and the entities of the review. Without ISO/IEC 27001 among the
standards of the review, the ISMS sections (risk indicators and security incidents, risks,
Statement of Applicability, maturity and consistency) are left out. A review without any link
keeps the usual file.

Three reports can also be produced for a chosen standard:

- **Gap backlog**: choose the **Standard** in the filters, then **Apply**; the screen, the CSV and
  PDF exports and the archive as evidence only count the gaps of that standard and those without
  any link;
- **Certification readiness**: choose the **Standard** at the top of the page; the steps, the score
  and the PDF are those of that standard (without the SoA and the crisis exercise, specific to the
  ISMS, for ISO 9001 for instance);
- **Audits**: the **Export PDF** button of the list offers **All my standards** or one standard; the
  audit programme report then only includes its audits and findings.

The choice only appears with at least two accessible standards; without a choice, the reports are
unchanged. A standard that is inactive or that your profile cannot access is refused.

With ISO 9001 alone, these screens speak of the management system, with no ISMS-specific label:
**Objectives**, **Objectives discussed**, **Retained by the management system** in the context,
and Annex A controls are no longer offered on an audit form. The "What is this page for?" box no
longer refers to ISO/IEC 27001 clauses when your profile cannot access the ISMS.
