# Page Tree V1.5 — Local acceptance

Adds a second-level Page Tree admin entry to the existing V1.4 Website Structure. Uses yws_graph and existing yws_create/nonce/capability checks. No independent page database or prototype snapshot. No automatic publishing. Requires the existing V1.4 MU plugin and YWS_DIR private assets. Install the PHP adapter in mu-plugins and page-tree.html in YWS_DIR; rollback by removing only those two additions.

Acceptance 2026-12-11: PHP and JS lint passed; 20 actual browser checks passed, 2346 live structure nodes including logical/candidate records; temporary draft IDs 3064/3065/3067 and test accounts removed. Existing audit baseline matched after cleanup; audit remained incomplete before and after the tests. Local only. No changes to existing canvas, production, Dev, ads, inquiries or PIM.
