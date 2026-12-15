### Give a profile access to the risks, the suppliers, the audits, the nonconformities, the policies, the controls, the regulations, the accounts, the assets, the ISMS organisation or the steering only (clauses 5.2, 6.1.2, 6.1.3, 8.2, 9.2, 10 and controls A.5.18, A.5.19 and A.8.8)

A risk owner or a risk committee does not need to see the audits, the training or the fleet
vulnerabilities. The **Risks** section has its own right, which also opens the **Risk analyses**
section.

1. Open **Administration > Profiles**, choose the profile, then the **GRC Manager** tab.
2. Tick the line **Risks (register, reported risks, appetite, risk indicators, risk analyses, EBIOS
   RM, loss events)**: **Read** to consult; **Create** and **Update** to assess and treat the risks;
   **Put in trashbin** and **Delete permanently** for the risk manager.
3. Leave **GRC plugin administration (settings)**, **Supplier security** and **Sensitive registers** unticked
   if the profile must see the risks only: the sensitive registers open the fleet vulnerabilities,
   the network flows and the Active Directory audit.
4. Save. The people of this profile see the **Risks** and **Risk analyses** sections, **My space**
   and the risk cards of the dashboard in the menu; any other page of the plugin is refused. The
   change applies without logging in again, at most five minutes after saving. To see the dashboard,
   the profile also needs the GLPI right **All dashboards** (read), in the **Setup** tab of the profile.

Nothing changes on upgrade: each profile receives, for the **Risks** line, the boxes it had for
**Sensitive registers**, which the risk register required until now. The ready-made risk management
profiles (Setup > Plugins > GRC Manager, Risks tab) receive this line instead of the sensitive
registers.

Same principle for the person who follows the third parties: the **Supplier security** line opens
the supplier risks, the assessments, the questionnaires, the posture and the supplier reports, as
well as the security tab of the supplier form. Also give them, in the **Management** tab of the
profile, read access to the **Suppliers**. On upgrade, this line also takes the boxes of the
**Sensitive registers**.

For an internal auditor, the **Audits** line opens the audits, the audit programme, the auditors'
evidence requests and the certification sampling; the certification findings also need
**Nonconformities and improvement**, and the evidence of the controls **Security controls**. Without the **People and
awareness** line, the audit programme shows the qualification of each auditor, without the details
of their training. On upgrade, this line takes the boxes of **GRC plugin administration (settings)**.

For the quality manager, the **Nonconformities and improvement** line opens the nonconformities
and their corrective actions, the gap stock, the security objectives and the management reviews.
Without it, the findings of an audit and the nonconformities linked to a checklist, a physical
check or a control test are no longer shown elsewhere either. On upgrade, this line takes the boxes
of **GRC plugin administration (settings)**.

For the policy writer, the **Policies and procedures** line opens the policies, their templates
and approvals, the acknowledgement campaigns, the operating procedures and the approved
applications. Approvers and people asked to acknowledge a policy do not need it. On upgrade, this
line takes the boxes of **GRC plugin administration (settings)**.

For the person who keeps the Statement of Applicability, the **Security controls** line opens the
Annex A controls, the scoping and the versions of the SoA, the control tests and blockers, the
waivers, the evidence of the controls and the DORA register of information, with the SoA cards of
the dashboard. On upgrade, this
line takes the boxes of **GRC plugin administration (settings)**.

For the compliance officer, the **Regulations** line opens the frameworks page, the assessment of
the other frameworks, the national NIS2 registers (ReCyF, ACN, DL 125/2025) and the custom
frameworks, the AI systems register and the accreditations, without the state of the SoA. On upgrade, this line takes the boxes of
**GRC plugin administration (settings)**.

For the identity administrator, the **Access and accounts** line opens the access reviews, the
periodic reviews, the account hygiene, the MFA coverage and the privileged vault; also give them
read access to the **Users**. The file share accesses also need the **Sensitive registers**. On
upgrade, this line takes the boxes of **GRC plugin administration (settings)**.

For the IT department and the administrators, the **Asset security** line opens the section of
the same name: products, scanner reports, end of life, patches, hardening, monitoring, backups,
attack surface, physical security and secure development, with the **Decide on releases** box.
Also give them read access to the **Computers**, the **Appliances** or the **Changes**, depending
on the screens. The fleet vulnerabilities and the network flows also need the **Sensitive
registers**. On upgrade, this line takes the boxes of **GRC plugin administration (settings)**, release
decisions included.

For the ISMS manager, the **ISMS organisation** line opens the context, the requirements of
clauses 4 to 10, the responsibility matrix, the delegation log, the official contacts, the
obligations and the trust center. The official contacts shown in the continuity plans and the
crisis scenarios also follow this line. On upgrade, it takes the boxes of **GRC plugin administration
(settings)**.

For the management, the **Steering** line opens the maturity, the compliance calendar, the
consistency checks and the certification and NIS2 readiness. The **Dashboard** opens to every
profile that has at least one section line: each one sees only the cards of its sections, and a
message explains when no card is allowed. On upgrade, the **Steering** line takes the boxes of
**GRC plugin administration (settings)**.

The crisis message templates and their distribution lists have their own line, **Crisis message
templates**: the crisis communication of an incident offers them to whoever can run it, but only
this line opens the library to read or change it. On upgrade, it takes the boxes of **GRC plugin
administration (settings)**.

The **GRC plugin administration (settings)** line (formerly "Security governance (ISMS)") now
covers only:

- the plugin settings: the **Setup** page and its tabs, the import and export of the settings file,
  the active standards, the rating scales, the ready-made profiles, and the **Settings** links of
  the screens (custom framework activation, end of life, Dependency-Track and SBOM, EDR alert
  imports, delegations and the VPN tunnel policy, with the GLPI or section rights they also need);
- the screens without a line of their own: C/I/A classification of assets, customer questionnaires
  and their answers, remediation playbooks and their steps;
- the notes of these screens (**Read notes** and **Update notes** boxes of the line).

The dashboard opens with this line or with any section line. Give it to the plugin administrators
only.
