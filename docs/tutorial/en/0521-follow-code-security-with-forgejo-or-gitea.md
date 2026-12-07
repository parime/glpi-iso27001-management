### Follow the security issues of Forgejo or Gitea repositories (controls A.8.28 and A.8.29)

Forgejo and Gitea, free forges often self-hosted, have no vulnerable dependency, exposed secret or
code analysis alerts in their API. The plugin therefore reads what really exists there: the **open
issues bearing a security label**, **read only** (nothing is changed, no issue is closed).

1. Enter the **code repository** of the application in its **Secure development** tab, for example
   `https://forgejo.example.test/team/portal`.
2. In Forgejo or Gitea, create an access token (**Settings**, **Applications**) with the read scopes
   `read:repository` and `read:issue`.
3. Open Setup > Plugins > GRC Manager, **Connectors** tab, box **Connection to GitHub, GitLab and
   Forgejo / Gitea**, part **Forgejo / Gitea**: paste the token, enter the server address
   (required, there is no default server) and, if needed, the **security labels** of your issues.
   Default: `Kind/Security` ("Advanced" label set shipped with Forgejo and Gitea) and `security`.
   **Save**, then **Test the connection**.
4. On the **Code security** page, click **Read now**. Each open security issue becomes a line of the
   **Security issue** family; a label such as `Priority/High` or `critical` gives its severity
   (otherwise: medium), and its remediation deadline follows the vulnerability policy. The three
   other families stay **Not enabled**: this is true, these analyses do not exist in Forgejo or
   Gitea, and it is a gap to cover with another tool for control A.8.29.
