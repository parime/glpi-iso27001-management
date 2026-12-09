### Tell the subscribed users when a service changes state

Once the service status is in place ({{step:0800-etat-des-services}}), the users can ask to be
told by e-mail about outages and about the return to normal.

1. In **Setup > Plugins > GRC Manager**, **Risks and incidents** tab, **Service status** block,
   tick **Let the users subscribe to the services**, then **Save**. Check that the GLPI e-mail
   notifications are enabled (**Setup > Notifications**).
2. A user clicks **Notify me of changes** next to a service: in the banner of their home page, on
   the **My service subscriptions** page (link under the banner, or tab of their preferences) or on
   the **Service status** tab. They only see the services of their entities and unsubscribe in one
   click.
3. When you change the state of a service (outage, degraded, maintenance, back to operational), its
   subscribers receive the **Change of state of a service** notification, with the short message.
   The number of subscribers is shown next to each service.
4. To adapt the text of the e-mail, edit the **GRC Manager - Change of state of a service**
   template in **Setup > Notification templates**.
