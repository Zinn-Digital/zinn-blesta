# Blesta module — Zinn Digital® hosting

A module so a Blesta shop can sell Zinn® hosting.

It does what the [WHMCS](../whmcs/) and [HostBill](../hostbill/) modules do, through the same
endpoints: create a client account and a site on an order, suspend, unsuspend, cancel, sign the
client in to their hosting panel, and a real connection test.

⚠️ Verified against the shape of Blesta's own CyberPanel module and our 14 PHPUnit cases, **not
against a live Blesta install**. Test an order on a staging Blesta before you sell with it.

## Install

1. Copy the `zinn` folder into `components/modules/` in your Blesta root, so the module lands at
   `components/modules/zinn/zinn.php`.
2. In Blesta, go to **Settings → Modules → Available**, install **Zinn Digital**, then **Manage**
   and add a module row:
   - **API address**: `https://api.zinndigital.com`
   - **API key**: your Zinn® API key (stored encrypted).
3. Create a package with this module and set its fields: the **product line** you are selling
   (`GET /v1/reseller/lines` lists yours), the **stack** (defaults to `wordpress`; the platform
   refuses an order that names none) and, optionally, the PHP version.
4. Order one on a staging Blesta first.

## The API key

Exactly **six** permissions, the module's own list in
[`zinn/api-permissions.json`](zinn/api-permissions.json) (every call it makes and what each
needs):

| Permission           | Why                                                    |
| -------------------- | ------------------------------------------------------ |
| `org.create`         | **Create a client account on the first order.**        |
| `sites.create`       | Provision a site.                                      |
| `sites.view`         | Checked by the cancel call, with `sites.delete`.       |
| `sites.delete`       | Cancel.                                                |
| `reseller.view`      | Test connection and read a service's state.            |
| `reseller.provision` | Suspend, release, sign a client in and set their plan. |

⛔ Do not grant `reseller.manage` to an integration; `reseller.provision` is the key that exists
so you do not have to.

## Webhooks + reconcile (P7-222)

Zinn tells Blesta the moment a site changes (suspended, unsuspended, deleted, package changed),
so a hold placed on our side, or a suspend that finishes after the module call returned, reaches
Blesta without waiting for a poll. A cron job corrects anything a delivery missed.

1. Copy `zinn-webhook-config.sample.php` to `zinn-webhook-config.php` in `components/modules/zinn/` and fill in
   your database, the module's API address and key.
2. Subscribe your endpoint once with your reseller key:
   `POST https://api.zinndigital.com/v1/reseller/webhook-subscriptions` with
   `{"endpoint": "https://<your Blesta host>/components/modules/zinn/webhook.php"}`. The answer shows the signing secret
   ONCE: paste it into `secrets` (keep two there while you rotate). The platform sends a
   `reseller.webhook_verify` ping first; `webhook.php` answers it.
3. Every delivery is HMAC-SHA256 signed (`X-Zinn-Timestamp`, `X-Zinn-Signature`). A bad or
   older-than-5-minutes signature is refused with `401` and changes nothing; an event older than
   the last one applied to a service changes nothing.
4. Add the reconcile cron (it reads each Zinn service with
   `GET /v1/reseller/services/<site id>` and prints one line of counts):

   ```
   */15 * * * * php /path/to/blesta/components/modules/zinn/reconcile.php
   ```

## Licence and author

GPL-2.0-or-later. Neil Lock — CEO, Zinn Digital® Ltd. <https://zinndigital.com>
