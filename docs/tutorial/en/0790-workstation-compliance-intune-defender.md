### Read the workstation compliance in Intune and Defender for Endpoint (controls A.8.1, A.8.7, A.8.8)

The plugin reads, **in read only**, the devices managed by Microsoft Intune (compliance with your
policies, encryption, last synchronisation) and the machines of Microsoft Defender for Endpoint
(sensor state, exposure level, vulnerabilities), and matches them with the GLPI computers. Nothing is
ever started or changed in Intune or Defender.

1. Use the Microsoft Entra ID application already declared for the MFA coverage (see
   {{step:0590-asset-security-in-assets-menu}} for where the screens are) or create one in the Entra
   admin center (**App registrations**).
2. In **API permissions**, add the Microsoft Graph application permission
   **DeviceManagementManagedDevices.Read.All** for Intune; for Defender, **APIs my organization uses >
   WindowsDefenderATP**, application permissions **Machine.Read.All** and **Vulnerability.Read.All**.
   Grant admin consent. Intune requires an active Intune licence for the tenant; the vulnerabilities,
   Defender for Endpoint Plan 2.
3. In Setup > Plugins > GRC Manager, **Connectors** tab, **Microsoft Entra ID and Microsoft Graph**
   block, tick **Read Microsoft Intune** and/or **Read Microsoft Defender for Endpoint**, then **Save**
   and **Test the connection**: the prerequisites table shows, for each reading, whether the permission
   or the licence is missing.
4. Open **Assets > Asset security**, **Hardening** group, **Workstation compliance** tab, and click
   **Read now**. The tab only appears once a reading is ticked.
5. The **Workstations to deal with** frame lists the workstations not compliant, not encrypted, not
   synchronised for more than 30 days, highly exposed, with a critical vulnerability or an inactive
   sensor. The **GLPI computers missing from Intune / Defender** frames list the unmanaged computers:
   put the servers that do not need them in a status excluded from the compliance audit.
6. On a computer, the **Security 360°** view shows its Intune and Defender state. Controls A.8.1,
   A.8.7, A.8.8 and A.8.24 show the matching evidence.
7. For regular readings, tick **Read them automatically every day**: the `endpointcompliance`
   automatic action is disabled after installation.
