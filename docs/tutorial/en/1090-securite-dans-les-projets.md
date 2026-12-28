### Build security into a project

The **Security** tab of a GLPI project (Tools > Projects) shows the level of security it needs, what
remains to be done and whether the CISO agreed. It is the evidence for control A.5.8.

1. Open the project, **Security** tab, and answer the questions. Click **Compute the level of security**:
   the most demanding answer gives the level (none, light or full).
2. Click **Create project tasks**. Each requirement of the level becomes a task of the project, to assign
   and plan like the others. Running it again only creates the missing tasks.
3. According to your answers, link the **application**, the **supplier** or the **processing activity**:
   the tab shows whether they are approved or assessed. **Open a DPIA for this project** creates the
   processing activity in the register, then its DPIA.
4. **Add a risk of this project to the register** creates the risk in the entity of the project; the
   project becomes an action of its treatment plan.
5. At each gate (framing, design, before go-live), a member of the CISO group signs off, signs off with
   reservations or refuses. When tasks of the gate are not finished, only a sign-off with reservations or
   a refusal is possible, with a reason. Gates ready to be signed off appear in **My GRC space**.

Once a gate is signed off, the answers are locked; the CISO can reopen the last sign-off, and the original
decision stays in the list. When the CISO is absent, the substitute declared in GLPI signs off instead if
"Security sign-off of projects" is one of the decisions that can be delegated.

The project types concerned, the questions and the requirements are set in **Setup > Plugins > GRC
Manager**, **Controls, audits and evidence** tab, **Security in projects** box. The CISO group is chosen
in the ISMS roles. You need the right to view the project and the plugin right on the asset security
section; without the right to update, the tab is read-only.
