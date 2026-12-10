# Skill selection

Reviewed on 2026-12-10. The repository had no agent skills before this change.

## Omeka S community skills (v0.2.1)

Five skills from
[omeka-s-contrib/omeka-s-skills](https://github.com/omeka-s-contrib/omeka-s-skills) (tag
`v0.2.1`, MIT) were installed with
`gh skills install omeka-s-contrib/omeka-s-skills <skill>@v0.2.1 --dir .agents/skills`; each keeps
its upstream `LICENSE.txt` and GitHub provenance for future `gh skills update` runs.

Selected: `omeka-s-router` (orientation), `omeka-s-module-development` (`Module.php` lifecycle,
configuration, entities and views), `omeka-s-testing` (groundwork for the test suite this
repository does not have yet), `omeka-s-security` (CAS authentication, sessions, ticket storage and
user provisioning are the critical surface) and `omeka-s-mutation-testing` (Phase 2; no engine is
installed).

Not installed: `omeka-s-blueprints`, `omeka-s-playground`, `omeka-s-docker`, `omeka-s-linked-data`,
`omeka-s-rest-api`, `omeka-s-theme-development`, `omeka-s-cli` and `omeka-s-cli-extension`, because
the repository has no Blueprint, Playground preview, compose file, RDF metadata, HTTP API client,
theme or CLI commands.

Project rules take precedence; the module targets Omeka S `^4.0.0` and PHP `^8.3`.
