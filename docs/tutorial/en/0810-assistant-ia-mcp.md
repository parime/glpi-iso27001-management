### Connect a read-only AI assistant (MCP)

An AI assistant of your choice can query GRC Manager to answer questions such as "which high risks
have no treatment decision?". It uses the MCP protocol (Model Context Protocol). The assistant only
reads what you already see in GLPI (same rights, same entities) and cannot change anything. The
server stays disabled until an administrator enables it.

1. Open **Setup > Plugins > GRC Manager**, **Connectors** tab, **AI assistant (MCP)** block.
2. An administrator ticks **Enable the MCP server** and chooses the **Data exposed**: risks,
   statement of applicability and compliance by framework, evidence (document names and validity
   dates, never the files), security incidents (not exposed by default). They can also set the
   number of calls per minute and the maximum validity of tokens, then save.
3. Click **Test the server**: the block shows the tools available with your own rights.
4. In **My tokens**, name the token (for example "assistant on my laptop"), choose its duration and
   click **Create a token**. Copy it at once: it is shown only once.
5. In your assistant, add an MCP server of type "HTTP" with the address shown in the block, and the
   `Authorization` header with the value `Bearer` followed by your token. The block shows a generic
   configuration example.

When you stop using an assistant, click **Revoke** next to its token; an administrator sees and can
revoke every token. Each call (who, which tool, when, how many results) and each refusal is written
in **Administration > Logs**.
