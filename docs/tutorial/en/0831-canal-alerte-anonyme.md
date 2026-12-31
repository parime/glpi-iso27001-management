### Open an anonymous alert channel (A.6.8, Directive (EU) 2019/1937)

A person who notices a data leak, fraud or harassment must be able to report it without fearing to be
recognised. The anonymous alert channel is a page served by GLPI, without an account: it keeps
neither IP address, nor browser, nor name. It stays closed until an administrator opens it.

1. An administrator opens **Setup > Plugins > GRC Manager**, **General** tab, **Anonymous alert
   channel** block. They read the box about anonymity, choose the **entity that receives the
   reports**, write a welcome text if needed (who handles the reports, protection of the authors,
   external channels of the authorities), tick **Open the anonymous alert channel** and save.
2. On the web server, disable the access log for the address of the page, or keep it as short as
   possible: it is the only place where the IP address of a visitor can remain. The plugin keeps only
   the **day** of the report and of the author's messages, never the time: an exact time would be
   enough to find the visit in these logs.
3. In **Administration > Profiles**, **GRC Manager** tab, give the right **Alert channel reports**
   only to the people in charge of handling them (read, update, purge). No profile has it by
   default, not even Super-Admin.
4. Publish the **address to share** on your intranet, with the rules of the channel.
5. A person opens this address, chooses the subject, writes what happened and sends. They receive a
   **follow-up code** to write down: it is shown only once and nobody can give it to them again.
6. The handlers receive every morning, from 8 am, an internal email that gives only the number of new
   reports and new messages of the previous day and a link to the list. An immediate email would leave
   the exact time of each report in the mail queue of GLPI. The automatic action **whistleblowdigest**
   must be enabled (**Setup > Automatic actions**); a notice, in the settings and on the list, tells when
   it has not run for a day. In **GRC > ISMS organisation > Alert reports**, they see the deadline badges: **acknowledgement of receipt within
   7 days**, **feedback within 3 months**.
7. On the report, **Acknowledge receipt**, then **Answer the author** (tick the box when the message
   informs them of the action taken) and **Close the report** with its outcome. The author reads
   everything with their code, without seeing your name.
8. If the report concerns security, **Create a security incident** or **Create a risk**: check the
   text and remove any detail that could identify the author before creating.

**When many reports arrive.** The channel stays open: above 60 reports in an hour, the next ones are
accepted and carry the **To moderate** badge (filter at the top of the list, **Mark as checked** button
on the report); the email of the next day says so once. A report is refused only above 10 reports per
hour from the same address, or 1,000 per hour in total.

**Server behind a reverse proxy.** The limit per address counts the address that the web server gives to
PHP. If it is the address of the proxy, all visitors share the same limit. Set the real address in the
web server, trusting only your own proxy: `mod_remoteip` for Apache (`RemoteIPHeader X-Forwarded-For`
and `RemoteIPInternalProxy <address of the proxy>`), `ngx_http_realip_module` for nginx
(`set_real_ip_from <address of the proxy>` and `real_ip_header X-Forwarded-For`). GRC Manager never
reads this header itself: any visitor can write it.

Each consultation and each action is written in the audit log, in the name of the handler. Delete a
closed report as soon as it no longer needs to be kept.
