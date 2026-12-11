# YBY Website Structure V1.4 (Local acceptance snapshot)
Status: partial technical acceptance, not approved for release or merge. Local only.
This source reuses the frozen structure canvas and the existing WordPress/PIM/ACF contracts. It does not import the product catalog, publish SKUs, modify existing advertising landing pages, or change production inquiry handling.
## Local installation and rollback
On a compatible isolated Local WordPress instance, retain the existing PIM and route MU plugins. Back up the current structure MU plugin, canvas, and affected option values first.
Place yby-website-structure-v14.php in wp-content/mu-plugins. Set the yws_runtime_dir_v14 option to a private, non-web-accessible directory containing canvas.html and the approved private seed.json; audit-baseline.json is optional. The seed and audit data must be supplied separately from authorized local assets and must not be committed.
Do not install a second copy of this MU plugin. The local-host check prevents normal execution outside yby-hunter.local. No production deployment is authorized.
Rollback: restore only the pre-change structure MU plugin, canvas and affected structure settings; never replace the whole WordPress database or PIM data. For uninstall remove the structure module after backup; do not delete real WP content or PIM records. Review managed link metadata and route ownership before any data removal.
## Verified acceptance
PHP/JS syntax checks passed. CLI tests passed for real drafts, type and resource creation, SKU validation, route isolation, structure assignment, permissions, actual HTML link creation and verified removal. Actual administrator browser passed sixteen checks, including left/right and vertical layout, fullscreen/Esc, root rule, SKU dual buttons, real draft creation, invalid nonce rejection and orphan filters.
Browser link save remains blocked by server-side HTTP verification in the web request context. No successful browser write claimed. Employee actual-browser canvas and draft creation passed; employee full-site scan and subscriber canvas access were correctly denied. Temporary users and fixtures were removed. Canonical and dynamic-link coverage must be finalized before Owner acceptance.
Only source and this note are archived. No private catalog, live snapshot, credentials, test fixtures or local backups are included. No Dev/WWW release.
