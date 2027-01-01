### Check that your connectors still read their tools

A password expires, a certificate changes, and an automatic reading stops silently: the page keeps the old data. GRC now
says so in two places.

1. Open a page whose data comes from a tool, for example **Asset security** or **Virtualization**. If the last reading
   failed, a red box says so at the top: name of the tool, reason, and date of the last successful reading when it is
   known.
2. If you may configure GRC, click the name of the tool: the block of its settings opens. Otherwise, send the reason
   shown to the person who administers GRC.
3. Correct the setting, save, then click the test button of the block.
4. To see all the tools at once, open **Configuration**, tab **Connectors**: the **Status of the connectors** table is at
   the top. Failed readings come first, then the tools never read. The last column says what to do.

The box disappears at the next successful reading. A tool whose automatic reading you stopped stays in the table, but is
no longer announced at the top of the pages. Everyone only sees the tools of the pages and entities they have access to.

**CSV files.** The imports recognize column names in French as well as in English, with or without accents: "Hôte",
"hote" and "host" give the same result.
