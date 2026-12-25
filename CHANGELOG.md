# Changelog

Every release is tagged `v<version>` on this repository and published at the same version in
the Zinn catalogue (`GET https://api.zinndigital.com/v1/plugins/zinn-blesta`). The code reports its
own version in `MODULE_VERSION`, stamped from that tag at build time.

Newest first. Dates are UTC.

## 2026-12-25

- Fixed: adding a connection and placing an order failed on Blesta 6 with "no valid callback" (the address and domain checks were wired the wrong way for Blesta's form checker).
- Fixed: the Back link on the add connection page.
- Fixed: the Region tab, the client "Open panel" tab and the service info failed to load on Blesta 6.
- Fixed: "Open my control panel" did nothing when clicked; a refusal is now explained in the client's language.
- Arabic Blesta installs (Blesta's own `ar_xa` pack) now show the module in Arabic.
- Open my control panel now signs your client straight in the first time, even before you have invited them: the module sends the billing client's email and the platform creates their account (owner of that client account only) on that first sign-on, with no email sent. Later sign-ons reuse it. An address that already belongs to another account is refused: invite that person from the dashboard instead.

## 2026-12-24

- Region tab on the service (admin): where the site runs, a Move to list of only the regions that can take it now, and what the move costs you stated before you start it (free, or added to your Zinn statement); your client is never charged.
- Region package field (not on Footprint-Free, which has no region choice): a region code such as `eu-de`; empty is any region.
- CDN network and DNS network package fields for Footprint-Free, by real network name ("Chosen for you" first, never none); an optional CDN tier on other lines. The service info shows whether the CDN is on and, when off, why.

## 2026-12-22

- The module in 60 languages.
- Signed webhook receiver and service reconcile.
- Each release ships this changelog.

## 2026-12-19

- Order SEO extras billed to the reseller.

## 2026-12-18

- The connection test names a missing reseller plan; the User-Agent carries the module release.

## 2026-12-08

- First release.
