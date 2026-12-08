### Application protocols, encryption and sites of the flows

Follow-up of {{step:0760-vpn-matrice-des-flux}}: each flow states its application protocol, whether
it is encrypted and between which sites it travels.

1. Open Assets > Asset security > **Network flow matrix**, then a flow. The **Application protocol
   and sites** block suggests the protocol from the port (443: HTTPS, 23: Telnet...); leave it empty
   to keep this suggestion or choose another protocol.
2. **Encryption**: when empty, it is deduced from the protocol when this one always encrypts (HTTPS,
   SSH) or never does (HTTP, Telnet). For a protocol whose encryption is an option (LDAP, SMTP,
   databases), choose **Encrypted** or **Not encrypted**: otherwise no check applies.
3. **Source site** and **Destination site**: GLPI locations. When empty, they are the locations of
   the assets linked to the flow. Two different sites show the **Inter-site flow** badge.
4. Gaps appear in the **Checks** column: **Unencrypted protocol exposed on the Internet** and
   **Unencrypted administration protocol**. Replace the protocol (HTTPS, SSH, SNMPv3...) then update
   the flow.
5. **Zone matrix** button, **Site × site (GLPI location)** grouping: the matrix places each flow by
   site; the site filter keeps only the flows touching this site or its sub-locations. Click a cell
   to list its flows and see the inter-site flows.
6. Import: a CSV may carry the app_protocol, encrypted, source_site and destination_site columns; a
   pfSense backup also creates a flow for each enabled OpenVPN server, with its algorithms (the
   minimum TLS version remains to be filled in on the flow).
