### See the cloud cost of a supplier and of a business process

With the **FinOps** plugin active on the same GLPI, GRC Manager shows what your hosting providers cost. This helps to
assess the dependency on a supplier (controls A.5.19, A.5.22 and A.5.23) and to rank continuity priorities. You need a
version of FinOps that provides its cost reading API, and the FinOps read right in your profile.

1. In **Management > FinOps > Costs > Provider dependency**, link each cloud provider to its GLPI supplier, for
   example "cloud-demo" to "Example Hosting (fictitious)".
2. In FinOps, **Resources** page, attach the billed resources to your computers, appliances or network equipment.
3. Open the supplier, **Security** tab: the **Cloud costs (FinOps)** box gives the cost of the last 12 complete months
   and its share of the imported spending.
4. Open a business process, **Dependencies** tab: the same box, below the table, gives the cost of the linked items per
   cloud provider, then with the indirect dependencies.
5. **Open in FinOps** leads to the details.

Fictitious example: the "Invoicing" process depends on two servers, which cost 1,200 EUR and 300 EUR. The box shows
1,500 EUR.

Good to know:

- each currency has its own amount: nothing is converted nor added together;
- a shared item counts in full in each process: do not add the processes together;
- if some months have no imported cost, the box says how many months have one;
- the box does not appear without any cost, without FinOps or without the right to read it. The amounts are not copied
  into GRC Manager, and the criticality is never changed.
