### Connect a read-only AI assistant (MCP)

An AI assistant of your choice can query GRC Manager to answer questions such as "which high risks
have no treatment decision?", "which open audit findings are past their due date?", "which critical
suppliers must be reviewed?" or "which recovery plans have not been tested for a year?". It uses the
MCP protocol (Model Context Protocol). The assistant only
reads what you already see in GLPI (same rights, same entities) and cannot change anything. The
server stays disabled until an administrator enables it.

1. Open **Setup > Plugins > GRC Manager**, **Connectors** tab, **AI assistant (MCP)** block.
2. An administrator ticks **Enable the MCP server** and chooses the **Data exposed**: risks,
   statement of applicability and compliance by framework, evidence (document names and validity
   dates, never the files), security incidents (not exposed by default), audits (programme, audits,
   findings and corrective actions), suppliers (criticality, assessments, review dates, external
   posture) and business continuity (impact analyses, plans, recovery tests). These last three
   domains are offered by default on a new installation; on a server already set up, tick them. They
   can also set the number of calls per minute and the maximum validity of tokens, then save.
3. Click **Test the server**: the block shows the tools available with your own rights.
4. In **My tokens**, name the token (for example "assistant on my laptop"), choose its duration and
   click **Create a token**. Copy it at once: it is shown only once.
5. In your assistant, add an MCP server of type "HTTP" with the address shown in the block, and the
   `Authorization` header with the value `Bearer` followed by your token. The block shows a generic
   configuration example.

What the assistant can read, depending on the domains exposed and your rights:

| Domain | Tools | GLPI right needed |
|---|---|---|
| Audits | `grc_audit_programme`, `grc_list_audits`, `grc_get_audit`, `grc_list_findings` | read audits |
| Suppliers | `grc_list_suppliers`, `grc_get_supplier` | read supplier risks and suppliers |
| Continuity | `grc_list_business_processes`, `grc_get_business_process`, `grc_list_continuity_plans`, `grc_get_continuity_plan` | read business continuity |

Each tool describes the exact shape of its answer (output schema). Lists are paginated (at most 50
records per call). For assistants that read MCP **resources** instead of calling tools, the same
data is offered at `grcmanager://` addresses: `grcmanager://audits/programme`,
`grcmanager://audits/open-findings`, `grcmanager://suppliers`,
`grcmanager://continuity/business-impact`, `grcmanager://continuity/plans`, and one record per id
(`grcmanager://audits/12`, `grcmanager://suppliers/7`, `grcmanager://continuity/business-impact/3`,
`grcmanager://continuity/plans/5`).

When you stop using an assistant, click **Revoke** next to its token; an administrator sees and can
revoke every token. Each call (who, which tool or resource, when, how many results) and each refusal is written
in **Administration > Logs**.
