### Give a competence an owner and export the recovery test programme

**Choose the owner of a competence** (clause 7.2).

1. Open **Competences**, then **Competence catalogue**, and a competence, for example "Secure administration of systems
   and networks". Choose its **Owner**, then save.
2. Open **Setup > Notifications > Notifications**, then "GRC Manager - Competence gaps without planned training". In the
   **Recipients** tab, add **Owner of the competence**. Without this, nothing new is sent.
3. They receive the new gaps on their competences, in the entities they can read. A competence without an owner goes to
   the owner of the certification readiness, or else to the owner of the target audit.

**Export the recovery test programme** (control A.5.30). Open the list of business processes, then **Recovery test
programme**, and click **Export CSV**: one line per process, with the result of each year, the last test, the measured
recovery time and data loss, and the next due date. A dashboard card also counts the processes whose last test exceeded
the **RPO**.

**Licenses assigned to people** (control A.5.32, GLPI 12 only). The **Software licenses** page takes into account the
users assigned to a license:

- a license that has expired or is about to expire and is still assigned to a person is reported, even if the software
  is not installed anywhere (an online service, for example);
- the devices of an assigned person count together for one seat. The user of a device is the **User** field of its form
  in GLPI;
- only the number of people is shown, never their names.
