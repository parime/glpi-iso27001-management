### Describe the VPN and their cryptography in the network flow matrix

Follow-up of {{step:0150-maintain-network-flow-matrix}}: the network flow matrix also describes the
VPN (site-to-site tunnels, tunnels to a partner, remote access of mobile users) and compares their
algorithms with a cryptography policy.

1. An administrator checks the policy in Setup > Plugins > GRC Manager, **Fleet** tab, block **VPN
   cryptography policy**. The default values follow the public ANSSI recommendations for IPsec and
   TLS (links in the block): AES-128 or AES-256, SHA-2, Diffie-Hellman groups of at least 2048 bits
   or elliptic curves of at least 256 bits, IKEv2, TLS 1.2 and 1.3, phase 2 keys renewed every hour.
   Adapt them if needed; **Restore the ANSSI values** puts them back.
2. Open Assets > Asset security > **Network flow matrix** and create a flow of type **Remote access
   VPN**: population (GLPI group), authentication, and **Multi-factor authentication (MFA)** set to
   **Yes** when a second factor is required from every user.
3. On the form of a tunnel or of a remote access VPN, fill in the **VPN** block: technology, IKE
   version, encryption, integrity, Diffie-Hellman groups, PFS and lifetimes for IPsec; TLS versions
   and cipher suites for OpenVPN and SSL VPN. WireGuard has no parameter to choose.
4. An imported pfSense backup fills in these parameters for each IPsec tunnel and creates a remote
   access VPN for the mobile clients; MFA remains to be declared on the form.
5. The gaps appear in the **Checks** column: **User VPN without MFA**, **Shared key on a remote access
   VPN**, **Weak or obsolete VPN algorithm**, **VPN parameter outside the cryptography policy**,
   **IKEv1 aggressive mode**, **No perfect forward secrecy (PFS)**, **VPN key lifetime too long**.
   Nothing is changed on the equipment: fix the configuration, then the form.
6. The form of controls A.8.24 and A.8.21 (GRC > Security controls (SoA)) shows the **VPN cryptography**
   frame, evidence to show the auditor.
