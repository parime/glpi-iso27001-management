### Read Graylog, Elastic / OpenSearch and Splunk without a CSV file

Follow-up of {{step:0410-check-assets-send-logs.md}}: instead of exporting the list of hosts of each
log platform, GLPI can read it itself, read-only and only when you click.

1. In Setup > Plugins > GRC Manager, **Connectors** tab, block **Read the log platforms directly**,
   fill in for each platform you use the address of the server (name or IP address, then the port)
   and the secret: Graylog access token, Elastic API key or OpenSearch account and password, Splunk
   authentication token. Give this account only the right to search the logs. The secret is
   encrypted and never displayed again.
2. For Elastic or OpenSearch, enter the indices (for example `logs-*,filebeat-*`) and the host field
   (`host.name` by default); for Splunk, the indices read by the search `| metadata type=hosts`.
   Click **Test the connection**: the message gives the number of hosts seen, nothing is saved.
3. Open Assets > Fleet security > **Logging coverage**. In **Log sources**, click **Read now from
   Graylog** (or the platform you want). The result replaces the import of this platform in the
   current entity, with the **Read by API** badge. A reading that fails replaces nothing: the
   previous import stays and the page shows the error.
4. A host known without a date (active Wazuh agent when the Wazuh plugin does not give the last
   contact, export without a date column) is counted as sending logs, with the **Date unknown**
   badge.
5. The dashboard offers the card **Critical assets without logging**, and the certification
   readiness flags the critical assets that do not send their logs and the platforms whose retention
   is shorter than the policy.
