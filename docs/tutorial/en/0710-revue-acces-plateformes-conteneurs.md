### Review the accesses to Portainer and Kubernetes in a campaign

Container platforms have their own accounts and roles, outside the GLPI profiles. With the Docker
Inventory plugin (0.20.0 or later), they join the access review.

1. In the Docker Inventory plugin, run an import of the Portainer and Kubernetes connections, so
   that the reading is recent.
2. Open the Access and accounts section > **Access reviews**, then launch the campaign of the entity. The
   Portainer accounts and Kubernetes subjects of its entities are copied in the
   **Container platform accounts** tab, each with a suggestion: remove (GLPI user disabled) or
   examine (administrator, person without a GLPI user, access to all the environments, serious gap).
3. At the top of the tab, check the date of the last reading of each platform: a warning flags a
   reading older than 7 days at the launch.
4. For each access, click **Keep** or **Remove** (a comment is required to keep an account that the
   rules suggest removing). The plugin changes nothing on the platforms: follow the
   **Act on the platform** link to remove the access in Portainer or Kubernetes.
5. On the record of the controls A.5.18 and A.8.2, the **Review of the container platform accounts**
   frame sums up the last campaign (accounts reviewed, to review, to remove) as evidence.
