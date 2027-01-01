# GLPI GRC Manager

[![License: GPLv3](https://img.shields.io/badge/license-GPLv3-blue)](LICENSE) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)](composer.json) [![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11%20%7C%2012-green)](setup.php) [![CI](https://img.shields.io/github/actions/workflow/status/parime/glpi-iso27001-management/ci.yml?branch=dev&label=CI)](https://github.com/parime/glpi-iso27001-management/actions/workflows/ci.yml) [![Version](https://img.shields.io/github/v/release/parime/glpi-iso27001-management?label=version)](https://github.com/parime/glpi-iso27001-management/releases/latest) [![Downloads](https://img.shields.io/github/downloads/parime/glpi-iso27001-management/total?label=downloads)](https://github.com/parime/glpi-iso27001-management/releases) [![PHPStan level 6](https://img.shields.io/badge/PHPStan-level%206-brightgreen)](phpstan.neon.dist) [![Quality Gate](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Coverage](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=coverage)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Security](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Reliability](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Maintainability](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=sqale_rating)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parime/glpi-iso27001-management/badge)](https://scorecard.dev/viewer/?uri=github.com/parime/glpi-iso27001-management)

<p align="center"><img src="logo.png" alt="GLPI GRC Manager" width="180"></p>

> Run your ISO 27001 ISMS and your NIS2, GDPR or DORA compliance right inside GLPI: risks, SoA,
> evidence, audits, incidents and vulnerabilities tied to your real inventory.

[🇫🇷 Français](README.md) | 🇬🇧 **English**

## Where to start?

Pick your role: each guide is a few steps, with the exact menus ([all guides](docs/ROLES.en.md)).

| You are... | You want to... | Guide |
|---|---|---|
| GLPI administrator | Install the plugin, grant rights, configure it | [Plugin administrator](docs/ROLES.en.md#plugin-administrator) |
| CISO, ISMS manager | Keep the risks and each entity's SoA, prepare the management review | [CISO](docs/ROLES.en.md#ciso-or-isms-manager) |
| Control or risk owner | See what is waiting for you and handle it | [My GRC space](docs/ROLES.en.md#control-or-risk-owner) |
| Auditor | Run an audit, request and review evidence | [Auditor](docs/ROLES.en.md#auditor) |
| Top management | Approve the SoA and policies, follow the dashboard | [Top management](docs/ROLES.en.md#top-management) |

To explore the whole plugin screen by screen: [tutorial](docs/TUTORIAL.md#-english).

## The problem

GLPI knows exactly which hardware, software, contracts and suppliers make up your organization.
What it does not tell you is what a CISO or an ISO 27001 auditor asks:

> **What are our risks, not just the technical ones, who accepted them and why, which controls
> are in place, and where is the evidence?**

Those answers often live in spreadsheets and shared folders that go stale the day after the
audit. **GLPI GRC Manager** puts them in GLPI, next to the data that proves them: risks are linked
to real assets, evidence comes from tickets and the inventory, and every deadline becomes a
ticket or a notification for the right person.

## At a glance

| You want to... | The plugin gives you |
|---|---|
| Decide on up-to-date risks | Risk register linked to GLPI assets, configurable matrix, heat map, treatment plans, EBIOS RM studies, Monte Carlo simulation, supplier risks with a questionnaire sent through a secure link |
| Prove your compliance | SoA of the 93 Annex A controls approved and frozen by management; more than 25 standards and frameworks to activate: NIS2 and its French (ReCyF), Italian (ACN) and Portuguese versions, ANSSI, NIST CSF 2.0, CIS Controls v8, DORA, ISO 27701, ISO 22301, ISO 42001, PCI DSS, SOC 2, AI Act, HDS, or your own frameworks (CSV, OSCAL); one assessment projected onto several standards |
| Keep several standards in one place | ISO 9001, ISO 14001, ISO 45001, TAPA and GDPR (processing, DPIA, data subject requests, breaches) next to ISO 27001 |
| Face the audit calmly | Dated evidence with reminders, evidence requests to the teams, time-limited auditor access, consistency checks, ZIP evidence pack, OSCAL export |
| Keep management informed | CISO and Management dashboards, maturity score, management review file as PDF and PowerPoint |
| React fast to an incident | ITIL security incident with NIS2, GDPR, DORA, CRA and AI Act deadlines, crisis team, exercises, post-incident report |
| Reduce the fleet's exposure | CVEs of installed software (NVD, KEV, EPSS, CERT-FR), one ticket per software, remediation deadlines, EDR and backup coverage, access reviews, network flow matrix |
| Let everyone know what to do | "My GRC space" lists what is waiting for each person, sorted by due date |

The plugin never changes a status, a right or an assignment on its own: it creates the ticket or
the notification, and the team decides. Optional frameworks and connectors are disabled by
default. Free software (GPL), self-hosted, with no per-user subscription.

<p align="center"><img src="docs/screenshots/catalogue/01-tableau-de-bord-rssi.png" alt="CISO dashboard: risks, controls, incidents and deadlines" width="720"></p>

## What the plugin brings (see ROADMAP.md)

**Risks**
- **Generic risk register**: category (people/process/physical/third-party/technical),
  probability, impact, computed risk level, treatment decision (accept/mitigate/transfer/avoid),
  owner, justification, review date; administrable probability x impact matrix and interactive
  heatmap.
- **CVSS, OWASP and DREAD rating methods**: levels proposed on your matrix, explained calculation,
  never applied without your agreement.
- **Supplier/third-party risk register**, with a **security assessment questionnaire** (score,
  the supplier's GLPI contracts, evidence, reassessment ticket when due).

**Compliance**
- **Statement of Applicability (SoA)**: the 93 ISO 27001:2022 Annex A controls (clause 6.1.3),
  PDF export.
- **Control attributes (ISO/IEC 27002:2022)**: control type, security properties, cybersecurity
  concepts, operational capabilities and security domains delivered for the 93 controls (editable
  on the control form), filters and columns in the SoA, an "implementation rate by attribute"
  summary above the list, an "Implementation by function" dashboard card, attributes in the CSV and
  PDF exports.
- **Management approval of the SoA**: frozen, dated version (PDF kept in GLPI documents with its
  SHA-256 fingerprint), designated approvers who approve from GLPI, version history; any later
  change to the SoA requires a new version.
- **ISMS requirements (clauses 4 to 10)**: the 30 sub-clauses 4.1 to 10.2, with status, owner,
  evidence (linked GLPI documents), a link to the module that already covers them and a
  completeness rate, included in the PDF export.
- **NIS2** (Directive (EU) 2022/2555) and the **ANSSI IT hygiene guide** frameworks, mapped to
  Annex A.
- **DORA** framework (Regulation (EU) 2022/2554, financial sector), optional and disabled by
  default: requirements of 20 key articles (5 to 45) summarised, mapped to Annex A, references shown on the
  controls and DORA compliance rate.
- **DORA testing programme** (issue #1893, articles 24 to 27): yearly tests by critical or important function,
  findings followed as nonconformities, and TLPT cycle for the designated entities, under a dedicated right.
- **ISO/IEC 27701:2025 privacy**, optional and disabled by default: Annex A objectives by role
  (PII controller, PII processor, shared security) summarised, mapped to ISO 27001 Annex A and to the
  GDPR modules of the plugin (record of processing, DPIA, data subject requests, incidents,
  suppliers), references shown on the controls and ISO 27701 compliance rate.
- **ISO 22301:2019 business continuity**, optional and disabled by default: main requirements of
  clauses 4 to 10 summarised, mapped to ISO 27001 Annex A and to the plugin modules (risks, crisis
  exercises, incidents, suppliers, audits, management review), references on the controls and
  ISO 22301 compliance rate.
- **ISO/IEC 42001:2023 AI management**, optional and disabled by default: the nine control groups of
  Annex A (A.2 to A.10) summarised and gathered by theme, mapped to ISO 27001 Annex A and to the
  plugin modules (typical AI risks, DPIA, record of processing, incidents, suppliers), references on
  the controls and ISO 42001 compliance rate. Complements ISO/IEC 27090 (AI security).
- **ISO/IEC 23894:2023 AI risks**, optional and disabled by default: a method of 23 clauses summarised and
  mapped to ISO 27001 Annex A, and a grid per AI system that links the risks of the register to what can cause
  them and what they can affect, with no second register and no computed rating.
- **PCI DSS v4.0.1 payment cards**, optional and disabled by default: the twelve principal
  requirements summarised and gathered by objective, mapped to ISO 27001 Annex A and to the plugin
  modules (network flows, account hygiene, vulnerabilities, access reviews, policies, trainings,
  suppliers, risks, incidents), references on the controls and PCI DSS rate.
- **SOC 2 (Trust Services Criteria 2017)**, optional and disabled by default: common criteria CC1 to
  CC9 and additional criteria (availability, confidentiality, processing integrity, privacy)
  summarised, mapped to ISO 27001 Annex A and to the modules that produce the evidence, references
  on the controls and SOC 2 rate.
- **AI Act (Regulation (EU) 2024/1689)**, optional and disabled by default: consolidated version of
  27/07/2026 (digital omnibus 2026/1744 included), obligations by role (any organisation, deployers,
  providers of high-risk systems) with their application date, mapped to ISO 27001 Annex A and to the
  plugin modules, references on the controls and AI Act rate. Each high-risk AI system has its own
  follow-up: provider and deployer obligations with a justified status, owner, due date and evidence.
- **AI system impact assessments (AI Act, article 27; ISO/IEC 42001)**: tabs of the system sheet, guided
  questions, reference to the DPIA instead of copying it, conclusion chosen by the person, approved versions
  frozen as PDF with their SHA-256 fingerprint, gaps shown in the consistency checks.
- **HDS v2.0 (French health data hosting)**, optional and disabled by default: the 31 requirements
  of the certification framework (ISMS, customer contract clauses, data sovereignty), mapped to ISO
  27001 Annex A and to the plugin modules, "HDS EXI n" badges on the controls and HDS rate.
- **MonServiceSécurisé (ANSSI), ETSI EN 319 401 and Secure Controls Framework**, optional and
  disabled by default: the 135 measures of the MonServiceSécurisé v2 framework in 29 themes, clauses
  5 to 7 of ETSI EN 319 401 V3.2.1 (trust service providers) and the 34 SCF domains, linked to ISO
  27001 Annex A and to the plugin modules, badges on the controls and rate per framework.
- **Custom frameworks**: a framework that is not built in (group requirements, a customer security
  assurance plan) is imported from a spreadsheet saved as CSV, from a downloadable template, with a
  report of the rejected lines. It can be enabled like the others, is measured through the Annex A
  controls it cites, and each requirement can be self-assessed; a new version of the file updates it
  without losing the statuses already entered.
- **Models and datasets of AI systems (ISO/IEC 42001)**: provenance, licence, versions, verifications and
  validations kept without any later change, quality and bias checks, link to the record of processing; the
  same model or dataset serves several systems.
- **Security of AI systems (ISO/IEC 27090:2026)**: sections of the standard mapped to Annex A, and
  typical AI risks (public AI services, prompt injection, data leaks, supply chain, poisoning,
  model theft, unlisted AI systems) to import into the register from the risk catalog.
- **Evidence with an expiry date**: renewal owner, reminder before the due date, "Renew the
  evidence" ticket on expiry.

**Audit and improvement**
- **Internal audit program**: non-conformities, corrective and preventive actions (CAPA).
- **Management reviews.**

**People and access**
- **Security awareness training tracking**, including the assessment pass rate.
- **Periodic access review**: campaigns approved by managers, one ticket per requested change or
  removal, PDF report archived on control A.5.18.
- With the [assetsign](https://github.com/parime/assetsign-glpi) plugin: signed equipment
  handovers and returns as evidence for controls A.5.9 to A.5.11, and the IT charter signature
  rate on A.5.10 and A.6.3.
- With the [Wazuh](https://github.com/initiativa/wazuh) plugin (optional, read only): active agents
  and share of computers covered as evidence for controls A.8.16 and A.8.7, and a "Wazuh coverage"
  dashboard card. Without the plugin, nothing changes.
- With the [Docker Inventory](https://github.com/parime/glpi-docker-inventory) plugin (optional,
  read only): services, stacks, nodes and the last successful import of each connection on A.5.9;
  version gaps and Harbor image vulnerabilities on A.8.8; service configuration and share of images
  coming from a controlled registry on A.8.9; version changes of the last 90 days on A.8.32; with
  version 0.34.0 or later, licenses of the image components (SBOM) on A.5.32 and Falco runtime
  alerts on A.8.16. The
  vulnerable images (critical or high) also appear on the park vulnerabilities page. You only see
  what you see in the Docker inventory (rights, active entities). Without the plugin, nothing
  changes.
- With the [Configuration GLPI Auto](https://github.com/parime/Configuration-glpi-auto) plugin 1.30.0
  or later (optional, read only): latest audit of the GLPI configuration (hardening score, passed
  and failed checks, drift from the Blueprint) as evidence for controls A.5.17, A.8.2, A.8.5, A.8.9,
  A.8.15 and A.8.32, among others. The mapping and the validity period can be changed. Without the
  plugin, nothing changes.
- With the [FinOps](https://github.com/parime/glpi-finops) plugin (optional, read only, a version that
  provides the cost reading API): cloud cost of the last 12 complete months, per currency, on a
  supplier (with its share of the spending) and on the dependencies of a business process. You only
  see what you see in FinOps. Without the plugin, nothing changes.

**Security incidents**
- A full ITIL object in the Assistance menu (actors, workflow, tasks, notifications, CVE
  tracking), with ISO 27001 classification (category, severity, root cause/lessons learned
  required at closure) merged onto it (Annex A A.5.24-27).
- Turning a ticket into a security incident, and **NIS2 (24 h, 72 h, 1 month) and GDPR (72 h)
  notification deadlines** tracked by a scheduled task.
- **Guided DORA classification** (issue #1894), a tab of the incident when the DORA framework is
  enabled: plain questions, thresholds of Delegated Regulation (EU) 2024/1772, a proposal explained
  criterion by criterion, the reasoned decision of the person and its history; report contents
  prefilled as CSV and PDF (Implementing Regulation (EU) 2025/302). Nothing is sent.
- Each part of the module can be enabled/disabled independently (Configuration > Plugins).

**Vulnerabilities and continuity**
- **Fleet vulnerabilities**: CVEs of installed software, firmware and operating systems (NVD),
  real-world exploitation (CISA KEV,
  FIRST EPSS), CERT-FR advisories, one update ticket per software (automatic creation off by
  default), "Vulnerabilities" tab on computers.
- **Remediation deadlines** by level (exploited, critical, high, medium, low; off by default,
  shorter for assets classified high in C/I/A): due date and delay of each vulnerability, waivers
  taken into account, share fixed on time, mean time to remediate, on the page, the dashboard and the
  report by email.
- EPSS/KEV tracking of incident CVEs, and an **action plan (CAPA) proposed** from a CVE.
- **Outage impact** (GLPI impact analysis), single points of failure, **RTO/RPO** recovery
  objectives and an export for the business continuity plan.
- **Evidence coverage**: which assets must have which document.
- **Physical security of the sites (A.7.1 to A.7.14)**: assessment checklist per GLPI location
  (state, finding, evidence, corrective action), zones and access controls, yearly reassessment
  reminder, comparison of the sites and PDF report of the assessment for the auditor.
- **Supplier security watch** (CERT-FR advisories naming the supplier), **typical infrastructure
  risk catalogue**, **domino effect** between risks and incidents, **security exemptions**.
- **CSV import of a risk register kept in a spreadsheet**: downloadable template, dry-run analysis
  (rejected lines with their reason, planned changes), re-import without duplicates thanks to the
  external reference, export in the same format for the round trip with the spreadsheet.
- **Business processes and business impact analysis (BIA)**: owner, criticality, MTPD, RTO, RPO,
  impact by duration of interruption, GLPI items and other processes each process depends on,
  assets and processes slower than the process reported, linked risks (and a risk proposed for a
  slow asset), recovery strategy and measured tests, dependency map (exportable as a PNG, JPEG or SVG image for
  a document or a presentation), reminders of BIAs to review
  and recovery tests due, dashboard indicators, business continuity plan as PDF and CSV export.
- **Crisis exercises** (ransomware, data leak, outage): fictitious incident, timed steps, exercise
  report archived as evidence (A.5.29, A.5.30).
- **Crisis team** on a real incident: response plan, recovery of affected items against their RTO,
  crisis log and report.
- **Post-incident report** as a PDF (timeline, NIS2/GDPR notifications, lessons learned), archived as
  evidence (A.5.27).

**Steering**
- Default ISMS dashboard and KPIs to add to GLPI dashboards, including compliance by framework
  (ISO 27001, NIS2, ANSSI, NIST CSF, CIS Controls, and DORA, ISO 27701, ISO 22301, ISO 42001, PCI DSS, SOC 2, AI Act, HDS, MonServiceSécurisé, ETSI EN 319 401, SCF when enabled), deadlines within 90 days, access review progress and NIS2 / GDPR
  deadlines at risk; GRC & Compliance > Dashboard menu, ISMS and Management views, monthly trend.
- **Scored trainings**, in one or several sessions (trainer, location, score, pass threshold, retake,
  PDF report with attendance sheet, each participant's quiz copy restricted to the participant, the
  trainer and the CISO), and **internal audits** with findings, working notes, audit team, documents
  restricted to the team (downloads logged) and a PDF report archived on closure.
- **Network flow matrix**: import of a Stormshield policy export and of a pfSense backup (named
  zones, port forwards linked to their rule, IPsec tunnels as site-to-site flows), zone by zone
  matrix view, partner networks conflicting with an internal
  network, PDF report for the auditor.
- **My GRC space**: a personal page with everything waiting for the logged-in user (risks and
  treatment actions, control tests, evidence to renew, nonconformities, periodic and access reviews,
  policies, trainings, SoA approvals...), sorted by due date, overdue items highlighted, number of
  waiting items in the menu. Nothing the user is not allowed to see.
- **Audit evidence requests**: list of the evidence requested by the auditor (entered or imported
  from CSV), assignee and due date, submission from "My evidence requests" without any right on
  the plugin, review (accepted or to complete with a reason), reminders, progress; read-only access
  for an auditor limited to one audit and in time, submitted documents only, downloads recorded.
- **DORA register of information** (DORA framework enabled): the register of contracts with ICT
  third-party service providers required by Article 28(3) of Regulation (EU) 2022/2554, built from
  GLPI contracts, suppliers and business processes without duplicating them. "DORA register" tab on
  the contract (type of arrangement, services S01 to S19, notice periods, governing law, storage and
  processing locations, sensitiveness, reliance, substitutability, exit plan, supported functions,
  subcontracting chain with computed ranks), on the supplier (LEI or other code, headquarters,
  group) and on the business process (critical or important function, licensed activity; RTO, RPO
  and impact taken from the BIA). Required fields are checked before the export, with a link to the
  record to complete. **Export**: one CSV per template of Implementing Regulation (EU) 2024/2956
  (B_01.01 to B_99.01), c0010... headers, UTF-8, comma, in a `reports/` archive as in an xBRL-CSV
  package. **Still to do by hand**: branches (B_01.03), intra-group arrangements (B_02.03, B_03.03)
  and group entities (B_01.02 only holds the entity maintaining the register, B_04.01 declares no
  branch), internal definitions of B_99.01, conversion of closed lists (written with their official
  English wording) into EBA taxonomy codes and the package files (report.json, parameters, filing
  indicators), by your reporting tool. Sources:
  [Regulation (EU) 2022/2554](https://eur-lex.europa.eu/eli/reg/2022/2554/oj),
  [Implementing Regulation (EU) 2024/2956](https://eur-lex.europa.eu/eli/reg_impl/2024/2956/oj).
- **Policy acknowledgement**: target audience (groups, profiles, entities) and response deadline on
  each approved policy, one campaign per version, confirmation by each person from their
  preferences or My GRC space, rate per policy and per entity, weekly reminders, list of latecomers
  (CSV, PDF) archived as evidence on control A.5.1.
- **Approval of policies by management** (to enable): designated approvers and approval rule,
  version frozen as a PDF with a SHA-256 fingerprint, approval or reasoned rejection from My GRC
  space, content frozen after approval (new version), exportable history and approval record
  archived as evidence on control A.5.1.
- Cyber **maturity score** (0 to 100) with the calculation details and its monthly history.
- **ISMS consistency checks before an audit**: 22 rules (risk without an owner, implemented control
  without evidence nor test, expired evidence, policy not reviewed, nonconformity closed without
  action...) with severity, link to the item to fix, score, monthly trend, CSV/PDF export and
  dashboard card; configurable rules and thresholds, read only.
- **Assessment by framework**: for each enabled framework, implementation rate, evidence rate
  (unexpired documents attached to the controls) and score of the controls both done and proven,
  with the list of gaps leading to each control.
- **Record of processing activities (GDPR, article 30)**: one entry per processing (purpose, legal basis,
  data subjects and data, recipients, transfers outside the EU, retention, security measures), linked to GLPI
  applications, assets and suppliers and to SoA controls, with its gaps, a yearly review and a PDF or CSV
  export for the supervisory authority. Dedicated right "Personal data protection" (plus read on the general
  right to see the menu entry).
- **Retention periods (GDPR, article 5.1.e)**: adjustable schedule with no upper limit (days, months, years),
  starter set with its sources, link to the processing activities, read-only list of the closed tickets, disabled
  accounts and documents past their period, justified exceptions (litigation, legal hold). Optional disposal, disabled by default: preview,
  confirmation by a person and report (trash for documents, anonymization of disabled accounts).
- **Legitimate interest assessments (GDPR, article 6.1.f)**: tab of the processing activity in three steps
  (purpose, necessity, balancing), opinion of the DPO, conclusion chosen by the person, approved versions
  frozen as PDF with their SHA-256 fingerprint, gaps shown in the register and the consistency checks.
- **Data protection impact assessments (DPIA, GDPR article 35)**: one per processing, frozen once
  approved, and **data subject requests** (articles 15 to 22) with their response deadline; same right
  as the record of processing.
- **Register of data disclosures to third parties and authorities (ISO/IEC 27701)**: request, recipient,
  ground, data, decision and who made it, people and customer informed or the reason why not, tab on the
  original ticket, PDF and CSV export, adjustable retention period; same right, no legal conclusion.
- **Register of personal data breaches (GDPR, article 33.5)**: every breach is documented, notified or
  not (facts, nature, people and data concerned, processing activities, consequences, measures), with the
  72 h deadline, the reasoned decision to notify the supervisory authority or not (reasons for any delay
  beyond 72 h), the decision to inform the people concerned (article 34) and the DPO opinion. Created from
  the security incident flagged as a breach (prefilled proposal, the incident is never changed), linked from
  the remediation plan step, PDF or CSV export for the authority. Same "Personal data protection" right as
  the record of processing.
- **Automated technical checks**: ISO 27001, NIS2 and GDPR score from GLPI data (antivirus,
  encryption, inventory, change validation, accounts) and one remediation ticket per check.
- Every menu screen explains what it is for and what is expected. Screens that belong to the same
  task are grouped into sections (one menu entry, shared tabs), in the order of the ISMS cycle.

**Common principle**: the plugin never changes a status, a right or an assignment by itself. It
creates the ticket or the notification, and the team decides.

## SentinelOne connector (read only)

Besides importing an EDR / XDR CSV file, the plugin can read the SentinelOne console directly
(Management API v2.1), from **Setup > Plugins > GRC Manager**, card "SentinelOne connector".

- **Alerts and threats**: the "sentinelone" automatic action (hourly, **disabled** until the
  connector is enabled) reads what is new since the last reading (last 30 days the first time).
  They are **proposed** on the EDR import screen, section "SentinelOne alerts to review": each one
  becomes an incident only if you tick it, or can be set aside. No duplicate (SentinelOne
  identifier, including an alert already imported from a CSV file), no status or assignment changed
  automatically.
- **Computers**: each agent is matched with a GLPI computer by serial number, then exact name; never
  by a similar name. Unmatched agents are listed on the configuration card. A proposal takes the
  entity of its computer (otherwise the entity chosen in the configuration): everyone only sees and
  handles the alerts of their entities.
- **Application vulnerabilities** (if the licence provides them): added to the "Fleet
  vulnerabilities" page, section "Detected by SentinelOne only", or as a badge on a CVE already
  tracked. Agent coverage is shown on controls A.8.16 and A.8.7.
- **Strictly read only**: only GET requests are sent, on a closed list of paths; no action
  (isolation, resolution, status change) is ever sent. Errors 401, 403, 404 and 429 do not block
  anything: they are shown on the configuration card and the reading resumes at the next run.

**Minimum rights of the API token**: create a dedicated **service user** in SentinelOne with the
**Viewer** role (read only), restricted to the accounts or sites to monitor, and generate its API
token. No other role is needed. The token is encrypted with the GLPI key, never displayed again nor
logged; the "Test the connection" button warns about an accepted token that sees nothing.

**Trend Vision One** has its own optional read-only connector (Workbench alerts proposed as security
incidents, endpoints matched with the computers, coverage as evidence of A.8.7 and A.8.16).

## Menu layout

The **GRC & Conformité** menu has six sections, in the order of the ISMS cycle. Each section opens
its first page; the other pages of the section are reached through the tab bar at the top of the
page and through the breadcrumb. Right after the dashboard, **My GRC space** shows the number of
items waiting for the user.

| Section | Pages |
|---|---|
| Dashboard | Dashboard, Maturity score, Assessment by framework, Compliance calendar, Consistency checks |
| Risks | Risks, Supplier risks, Impact analysis, Domino effect, Waivers |
| Compliance | Annex A controls (SoA), Reference frameworks, ISMS requirements, Obligations, Record of processing activities, Policies, Evidence, Evidence coverage, Physical security |
| Audits and improvement | Internal audits, Non-conformities, ISMS objectives, Management reviews |
| Operations | Access reviews, Account hygiene, Periodic reviews, Trainings, Crisis exercises, Business processes |
| Technical security | Automated technical checks, Fleet vulnerabilities, Most exposed machines, Software to watch, Software licenses, Products, Network flow matrix |

Security incidents live in **Assistance**, next to tickets. Plugin rights are granted to any profile
from the **GRC Manager** tab of Administration > Profiles.

The menu follows the **active standards** (**General** tab of the plugin configuration). Without
ISO/IEC 27001 (ISO 9001 alone, for instance), the ISMS screens are no longer offered (Statement of
Applicability, evidence pack, OSCAL export, HDS) and the common screens speak of the "management
system" instead of the ISMS.

## Sensitive registers

The risk register, fleet vulnerabilities and network flow matrix describe the organisation's weak
points: an ideal map for an attacker. The plugin protects them at its own level:

- a **dedicated right**, "Registres sensibles", separate from the general ISMS right: give it to the
  CISO and risk owners only (Administration > Profiles, GRC Manager tab). Without it, these registers
  appear nowhere, neither in other records nor in the dashboard;
- **history** of risk changes, and a **trace of register exports** in GLPI's event log;
- **e-mails without details** by default ("Risk no. X" and the link to the record).
## Perimeters (GLPI entities)

The ISMS can be split along GLPI entities (issue #536). **Risks** and their **treatment actions**,
**SoA controls** and the **approved SoA versions**, **internal audits** and **non-conformities** belong
to an entity. So do **supplier risks**, **trainings**, **management reviews**, **objectives**,
**obligations**, **waivers**, **network flows** and **EBIOS RM studies**. A user only sees and changes the ones of the
entities of their profile, everywhere (lists, forms, exports, dashboard, API, notifications,
consistency checks).

- **Shared data**: reference frameworks, the Annex A catalogue, the requirements of clauses 4 to 10
  and policies stay shared by every entity. The common SoA sits in the root entity and is readable from sub-entities.
- **One SoA per entity**: in a subsidiary, the control list (Compliance > Annex A controls) shows
  which SoA applies and offers **Create the SoA of this entity**. The copy keeps the applicability
  and justifications; every control has to be reviewed and implemented again in the subsidiary. Its
  sub-entities follow that SoA. Management approval and version numbers are specific to each SoA.
- **Consolidated view**: in a parent entity, in tree view, Dashboard > **Perimeters** shows for each
  child entity the SoA it follows, its implementation rate, its last approved version and its open
  risks by level and its open non-conformities by severity.
- **Audits**: a treatment action follows the entity of its risk, a non-conformity the entity of its
  audit. Team members, people providing evidence and invited auditors must have a profile in the
  entity of the audit; an auditor limited to one entity sees nothing of another.
- **After the update**, existing data is in the root entity (the SoA recursive), except treatment
  actions (entity of their risk) and non-conformities whose audit or incident points without
  ambiguity to another entity. Trainings, management reviews, objectives and obligations stay
  visible from sub-entities. Move each register into its entities with a massive update (column
  "Entity").
- **Related items**: the measurements of an objective, the actions of a management review and the
  elements of an EBIOS study follow their parent. A risk created from an EBIOS study goes to the
  entity of the study, and the file of a review covers the entity of the review.

## Project status

**Stable**, published and installable right now, for GLPI 11 and 12: see the
[latest release](https://github.com/parime/glpi-iso27001-management/releases/latest) and the
[CHANGELOG](CHANGELOG.md) for the full history. Next steps: see [ROADMAP.md](ROADMAP.md).

## Installation

**1. Get the code** into your GLPI's `plugins/` directory, under the name **`grcmanager`** (GLPI
derives the plugin key from it):

- From a [release](https://github.com/parime/glpi-iso27001-management/releases) (recommended, no
  dependency to install - `vendor/` is already bundled in the ZIP): download
  `glpi-iso27001-management-X.Y.Z.zip`, extract it into `plugins/`, then rename the extracted
  folder to `grcmanager`.
- Or for development, from source:

```bash
cd /var/www/glpi/plugins
git clone https://github.com/parime/glpi-iso27001-management.git grcmanager
cd grcmanager
composer install --no-dev
```

**2. Install and enable it**, from the UI (**Setup > Plugins**, "GLPI GRC Manager") or from the
command line:

```bash
php bin/console plugin:install grcmanager
php bin/console plugin:activate grcmanager
```

**Data backup**: before each update, the plugin tables are copied (rollback possible); before
uninstalling, its data is exported to `files/_plugins/grcmanager/backups/`, and the uninstallation
is refused if the export fails. These files hold personal data and follow your retention policy.
See [docs/DATA_BACKUP.en.md](docs/DATA_BACKUP.en.md) (restore, rollback, SQL procedure).

## Documentation

Rules shared by all parime plugins, to read before contributing: [common plugin charter](https://github.com/parime/glpi-plugin-template/blob/main/CHARTE.md) (in French).

📖 **[See the full tutorial](docs/TUTORIAL.md)**: the plugin's whole flow, from activation to the
dashboard, through the risk register, the probability x impact matrix, the SoA and audits/CAPA,
with a real screenshot for every step (available in French and English).

| Document | Content |
|---|---|
| [docs/ROLES.en.md](docs/ROLES.en.md) | Guides by role: administrator, CISO, owner, auditor, top management |
| [docs/INTEGRATION.en.md](docs/INTEGRATION.en.md) | Read-only integration surface for third-party plugins: classes, rights, stable fields and values |
| [docs/DATA_BACKUP.en.md](docs/DATA_BACKUP.en.md) | Data backup before uninstalling and updating, restore, rollback |
| [docs/ACCESSIBILITY.en.md](docs/ACCESSIBILITY.en.md) | Accessibility statement: target level (RGAA 4.1, WCAG 2.2 AA), known defects, method |
| [docs/design/DEVELOPMENT_PLAN.md](docs/design/DEVELOPMENT_PLAN.md) | Sprint-by-sprint development plan |
| [ROADMAP.md](ROADMAP.md) | Public roadmap by version |
| [CHANGELOG.md](CHANGELOG.md) | Change history |

## Target compatibility

- GLPI 11.x and GLPI 12.x (a single package for both versions)
- PHP per the compatibility matrix of the GLPI version in use (PHP 8.2 minimum)
- User interface in 6 languages: French, English, German, Spanish, Italian and Brazilian
  Portuguese. Annex A control titles in languages other than French and English are this
  project's translation, not the text of the national editions of the standard.

## Disclaimer: ISO 27001 and third-party frameworks

**This project is not affiliated with, endorsed by or certified by ISO (International
Organization for Standardization), IEC or AFNOR.** The "ISO 27001" wording in the repository name
and documentation only identifies the framework the plugin helps you track.

- **What the plugin contains**: only the **references** of the 93 ISO/IEC 27001:2022 Annex A
  controls (A.5.1 to A.8.34), their theme and a **short title** per control, plus the numbers of
  sub-clauses 4.1 to 10.2 with a short title written by this project.
- **What it does not contain**: the control text, the ISO/IEC 27002 implementation guidance, or
  the text of the requirements (clauses 4 to 10). Justification and implementation fields are
  written by your organisation.
- **The standard must be purchased** from [ISO](https://www.iso.org/standard/27001) or your
  national standards body (e.g. [AFNOR](https://www.boutique.afnor.org/)): the official text of
  ISO/IEC 27001 (requirements) and ideally ISO/IEC 27002 (implementation guidance) is required to
  implement an ISMS and seek certification.
- **The plugin does not grant any certification**: certification is issued by an accredited
  certification body. The plugin helps you prepare for the audit, nothing more.

**Additional reference frameworks viewable in the plugin:**

- **CIS Critical Security Controls® v8**: the titles of the 18 controls and 153 Safeguards are
  reproduced unmodified, in English, from the publication of the
  [Center for Internet Security, Inc.](https://www.cisecurity.org/controls), licensed under
  [Creative Commons Attribution-NonCommercial-NoDerivatives 4.0 International (CC BY-NC-ND 4.0)](https://creativecommons.org/licenses/by-nc-nd/4.0/).
  © Center for Internet Security, Inc. CIS Controls® and CIS Critical Security Controls® are
  trademarks of the Center for Internet Security, Inc. This project is not affiliated with or
  endorsed by CIS. This excerpt is not covered by the plugin's GPLv3 license and may not be reused
  for commercial purposes. The mapping between the 18 controls and ISO 27001 Annex A, used for the
  CIS score, is indicative and made by this project: it is not taken from CIS.
- **NIST Cybersecurity Framework (CSF) 2.0**: published by the
  [National Institute of Standards and Technology](https://www.nist.gov/cyberframework)
  (U.S. federal government), in the public domain.
- **Directive (EU) 2022/2555 "NIS2"**: articles 20, 21(2) and 23(4). The ten measures of
  article 21(2) are reproduced from the official French and English language versions published
  on [EUR-Lex](https://eur-lex.europa.eu/eli/dir/2022/2555/oj); articles 20 and 23 are
  summarised. © European Union, https://eur-lex.europa.eu/ - reuse authorised (Commission
  Decision 2011/833/EU). Only the version published in the Official Journal of the EU is
  authentic. The mapping to ISO 27001 Annex A is indicative and made by this project.
- **TISAX / VDA ISA** (optional framework): VDA ISA questionnaire version 2027.1 of 30 September 2026,
  © ENX Association, published by the VDA under the CC BY-ND 4.0 licence
  ([official page](https://enx.com/en-US/TISAX/ISA/)). Only the question numbers are taken from it;
  the short labels and the mappings (ISO 27001, ISO 27701, GDPR) are written by this project, which is
  neither affiliated with nor approved by ENX or the VDA. Only the official questionnaire is
  authentic. TISAX is a registered trademark of the ENX Association.
- **NIS2 Portugal** (optional national implementation): Decree-Law 125/2025 of 4 December 2025
  ([Diário da República](https://diariodarepublica.pt/dr/detalhe/decreto-lei/125-2025-962603401),
  1st series, no. 234), which approves the Regime Jurídico da Cibersegurança, and CNCS Regulation
  756/2026 ([Diário da República](https://diariodarepublica.pt/dr/detalhe/regulamento/756-2026-1134399056),
  2nd series, no. 118). Catalogue of 34 requirements proposed by
  [spyki77](https://github.com/spyki77) (issue #1255): Portuguese texts, source articles, QNRCS
  references and indicative mapping to ISO 27001 Annex A. English and French translations and the
  mapping to NIS2 are made by this project. Only the text published in the Diário da República is
  authentic.
- **Regulation (EU) 2022/2554 "DORA"**: titles of 20 key articles (5 to 45) from the official French and
  English language versions published on
  [EUR-Lex](https://eur-lex.europa.eu/eli/reg/2022/2554/oj); the requirements are summarised by this
  project, not reproduced. © European Union, https://eur-lex.europa.eu/ - reuse authorised
  (Commission Decision 2011/833/EU). Only the version published in the Official Journal of the EU is
  authentic. The mapping to ISO 27001 Annex A is indicative and made by this project.
- **DORA incident classification and reports**: Delegated Regulation (EU) 2024/1772 (criteria and
  thresholds, summarized by this project) and Implementing Regulation (EU) 2025/302 (official field
  titles of Annexes I and III). © European Union, https://eur-lex.europa.eu/ - reuse authorized
  (Commission Decision 2011/833/EU). Only the version published in the Official Journal of the EU is
  authentic.
- **ISO/IEC 27701:2025**: standard protected by copyright (© ISO/IEC). Only the table and
  objective numbers of Annex A are used; their purpose is summarised by this project and the mapping
  to ISO 27001 Annex A is indicative. This project is not affiliated with ISO or IEC:
  [iso.org](https://www.iso.org/standard/27701).
- **ISO 22301:2019**: standard protected by copyright (© ISO). Only the clause numbers are used;
  their purpose is summarised by this project and the mapping to ISO 27001 Annex A is indicative.
  This project is not affiliated with ISO: [iso.org](https://www.iso.org/standard/75106.html).
- **ISO/IEC 42001:2023**: standard protected by copyright (© ISO/IEC). Only the Annex A group
  numbers are used; themes and summaries are written by this project and the mapping to ISO 27001
  Annex A is indicative. This project is not affiliated with ISO or IEC:
  [iso.org](https://www.iso.org/standard/81230.html).
- **IEC 62443-2-1:2024 and 62443-3-3:2013** (optional framework): paid standard, © IEC and ISA. Only the
  official numbers are used; the titles and the mapping to ISO 27001 Annex A are written by this project,
  which is affiliated with neither IEC nor ISA:
  [webstore.iec.ch](https://webstore.iec.ch/publication/7033), [isa.org](https://www.isa.org/standard/isa-62443-2-1).
- **IT-Grundschutz (BSI)** (optional framework): no BSI text is shipped. The Grundschutz++ catalog, which you
  import yourself, is published by the BSI under the CC BY-SA 4.0 licence; its source and licence are shown in the
  plugin. This project is not affiliated with the BSI:
  [Stand-der-Technik-Bibliothek](https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek).
- **ISO/IEC 23894:2023**: standard protected by copyright (© ISO/IEC). Only clause and annex numbers are used;
  titles, summaries and mappings are written by this project, which is not affiliated with ISO or IEC:
  [iso.org](https://www.iso.org/standard/77304.html).
- **PCI DSS v4.0.1**: standard protected by copyright (© PCI Security Standards Council). Only the
  numbers of the twelve requirements are used; summaries and grouping are written by this project
  and the mapping to ISO 27001 Annex A is indicative. This project is not affiliated with the PCI SSC:
  [pcisecuritystandards.org](https://www.pcisecuritystandards.org/document_library/).
- **Regulation (EU) 2024/1689 "AI Act"**: official article titles from the consolidated version
  published on [EUR-Lex](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:02024R1689-20260727);
  obligations are summarised by this project. © European Union, https://eur-lex.europa.eu/ - reuse
  authorised (Commission Decision 2011/833/EU). Only the version published in the Official Journal of
  the EU is authentic. The mapping to ISO 27001 Annex A is indicative.
- **HDS certification framework v2.0**: published by the French Digital Health Agency
  ([esante.gouv.fr](https://esante.gouv.fr/offres-services/hds/certification-hebergeur-de-donnees-de-sante)),
  approved by the order of 26 April 2024, public document. Requirement numbers are the official
  ones; requirements are summarised by this project and the mapping to ISO 27001 Annex A is
  indicative. Only the framework published by the ANS is authentic.
- **MonServiceSécurisé**: measures framework (version 2) published by ANSSI in the source code of the
  service ([github.com/betagouv/mon-service-securise](https://github.com/betagouv/mon-service-securise)),
  under the [Apache 2.0](https://www.apache.org/licenses/LICENSE-2.0) licence; GDPR measures from the
  CNIL. Measure identifiers are reused, themes are summarised by this project and the mapping to ISO
  27001 Annex A is indicative. This project is not affiliated with ANSSI.
- **ETSI EN 319 401 V3.2.1 (2026-01)**: standard protected by copyright (© ETSI, all rights
  reserved), free download from [etsi.org](https://www.etsi.org/deliver/etsi_en/319400_319499/319401/03.02.01_60/).
  Only clause numbers are used; summaries and the mapping to ISO 27001 Annex A are written by this
  project, which is not affiliated with ETSI.
- **Secure Controls Framework (SCF)**: identifiers and names of the 34 domains, © SCF Council,
  licensed under [CC BY-ND 4.0](https://creativecommons.org/licenses/by-nd/4.0/), reproduced without
  modification and untranslated ([securecontrolsframework.com](https://securecontrolsframework.com/)).
  The mapping to ISO 27001 Annex A is indicative and written by this project (it does not reuse the
  SCF one); this project is not affiliated with or endorsed by the SCF Council.
- **SOC 2 / Trust Services Criteria**: criteria protected by copyright (© AICPA). Only their
  identifiers are used; summaries are written by this project and the mapping to ISO 27001 Annex A
  is indicative (it does not reuse the AICPA one). This project is not affiliated with the AICPA:
  [aicpa-cima.com](https://www.aicpa-cima.com/topic/audit-assurance/audit-and-assurance-greater-than-soc-2).
- **ANSSI IT hygiene guide (42 measures)**: titles of the 42 measures and 10 themes reproduced
  from the guide "Renforcer la sécurité de son système d'information en 42 mesures", version 2.0
  of September 2017, published by
  [ANSSI](https://cyber.gouv.fr/publications/guide-dhygiene-informatique) (French national
  cybersecurity agency) under the
  [Licence Ouverte / Open Licence (Etalab)](https://www.etalab.gouv.fr/licence-ouverte-open-licence/).
  The English translation and the Annex A mapping are indicative and made by this project; this
  project is not affiliated with or endorsed by ANSSI.
- **ISO/IEC 27090:2026** (security of AI systems): copyrighted document (© ISO/IEC 2026). Only
  its section numbers are used; the summary of each section, the typical AI risks and the mapping
  to ISO 27001 Annex A are written by this project, which is not affiliated with ISO or IEC. The
  text of the standard is available from [ISO](https://www.iso.org/standard/27090) or from your
  national standards body.

## Translations

The plugin is translated into French, English, German, Spanish, Italian, Polish and Portuguese
(Brazil). **Translation contributions are welcome on [Hosted Weblate](https://hosted.weblate.org/engage/glpi-iso27001-management/)**: fixing a term,
improving domain vocabulary or adding a language is done directly in the browser, without Git.
Weblate then proposes the translations through a Pull Request, reviewed before being merged.

## Reuse and citation

This project is licensed under **GPL-3.0-or-later**. If you reuse code, even partially and without
forking the repository: keep the copyright headers and the [NOTICE](NOTICE) file, keep the same
licence with the source code, state your changes and credit the original project
(https://github.com/parime/glpi-iso27001-management). To cite the project, see [CITATION.cff](CITATION.cff) (GitHub "Cite this repository"
button). Coding assistants will find these rules in [AGENTS.md](AGENTS.md).

## License

Distributed under the [GNU GPLv3](LICENSE) license. Free, community-driven project, with no
mandatory paid feature. Excerpts of third-party frameworks (CIS Controls, NIST CSF, NIS2, DORA, ANSSI guide) remain under
their original license: see the disclaimer above.

## Contributing

Contributions are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md),
[CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) and [GOVERNANCE.md](GOVERNANCE.md).

## Security

To report a vulnerability, **do not open a public issue**: see the procedure described in
[SECURITY.md](SECURITY.md).

## Support

See [SUPPORT.md](SUPPORT.md) for help and discussion channels.
