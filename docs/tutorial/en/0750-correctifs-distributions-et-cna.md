### Fewer false positives: Debian and Ubuntu fixes, CVE records (control A.8.8)

NVD describes vulnerabilities by the original version number of the software. Two public sources
refine its results: the fixes of the Debian and Ubuntu distributions, and the CVE records published
by the organization that assigned the CVE (CNA). NVD enrichment must be enabled, and you need the
"Sensitive registers" right of the plugin.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab, **Sources that refine the fleet
   vulnerabilities** block. Both switches are on by default. Nothing from the inventory is sent:
   the records are downloaded, then compared on the GLPI server.
2. The "parkvulnerabilitysync" automatic action reads, for each CVE already found in the fleet, the
   version fixed by Debian (Debian 12, 13...) and by Ubuntu (22.04, 24.04...). Versions are compared
   as dpkg does: `3.0.15-1~deb12u1` is newer than `3.0.14-1~deb12u2`.
3. Open Assets > Asset security > **Fleet vulnerabilities**. A CVE fixed by the package installed
   on every machine concerned is no longer counted: it appears in the **Set aside: fixed by the
   Linux distribution** frame, with the reason, for instance "Fixed by Debian 12 in
   3.0.15-1~deb12u1". If a single machine runs another system, or if the distribution has not
   published a fix yet, the CVE is still reported.
4. For 7-Zip, Notepad++, VLC, PuTTY, WinSCP, FileZilla, Wireshark, OpenVPN, TeamViewer, AnyDesk and
   curl, a CVE that NVD has not analyzed yet is read from the CVE record (affected versions given by
   the CNA, or by CISA). It carries the **CVE record** badge, which opens the record on cve.org. A
   version written as free text ("2.6.9 and earlier") is never interpreted: the CVE is then not
   reported on that basis.
