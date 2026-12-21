### Read the virtualization in Proxmox VE and vCenter (controls A.5.9 and A.8.14)

The plugin reads **in read only** the hosts, clusters and virtual machines (VMs) of Proxmox VE and
vCenter, to compare them with the GLPI inventory, report the old snapshots and check the high
availability of the critical VMs. Nothing is ever started or changed in the hypervisors. The native ESX
inventory of the GLPI agent is not replaced.

1. In Proxmox VE, menu **Datacenter > Permissions > API Tokens**, add a token to a user (**Privilege
   Separation** checked), then in **Datacenter > Permissions** give this token the **PVEAuditor** role
   on the path `/`. In vCenter (vSphere 7.0 Update 2 or later), create a user with the **Read-only**
   role on the inventory.
2. In GLPI, open Setup > Plugins > GRC Manager, **Connectors** tab, frame **Virtualization: Proxmox VE
   and vCenter (read only)**, and click **Add a Proxmox VE server** or **Add a vCenter server**. Name
   the connection (for example "Proxmox site A"), enter the address (for example
   `https://pve.example.test:8006`), the token ID (`user@realm!name`) and its secret, or the vCenter user
   and its password, then **Add the connection** and **Test the connection**. The secret and the
   password are encrypted and never displayed again. A hypervisor on an internal address must be
   allowed in **Outgoing connections**. Add one connection per standalone Proxmox VE server or per
   unlinked vCenter: each one has its test button, the summary of its last reading and, if needed, its
   own entity. **Delete the connection** also deletes the hosts and VMs read from it.
3. Open **Assets > Asset security**, **Monitoring** group, **Virtualization** tab, and click **Read
   now**. The module only appears once a hypervisor is configured.
4. The **Missing from GLPI** frame lists the VMs that no computer represents (matched by the SMBIOS
   identifier, then by the name, the host name or the IP address): install the GLPI agent in them or
   declare them.
5. The **Old snapshots** frame lists the Proxmox VE VMs whose oldest snapshot is older than the maximum
   age, set in the **Assets** tab of the configuration (7 days by default). The REST API of vCenter does
   not give the snapshots: they are shown as "Not available".
6. A VM is critical when its computer has a high classification or is published on the Internet. The
   **Critical VMs without high availability** and **Groups of VMs on a single host** (same business
   process, or critical VMs of a cluster) frames show the gaps of control A.8.14.
7. On a computer form, the **Virtualization** tab shows the matching VM or, for a host, the VMs it runs.
8. For regular readings, tick **Read automatically every day**: the automatic action `virtualization`
   is disabled after the installation. Three risk indicators are offered: VMs missing from GLPI, VMs
   with an old snapshot, critical VMs without high availability.
