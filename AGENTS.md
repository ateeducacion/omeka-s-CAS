# CAS

This is an Omeka S module: ATE's fork of Biblibre's CAS authentication module.
Supported PHP: `^8.3` (README); Omeka S: `^4.0.0` (`config/module.ini`).
The repository has no Composer manifest and no automated test suite yet; verify with `php -l` and a
disposable Omeka S 4.x instance.

## Working rules

- Keep changes, skills, documentation and PR text in English; preserve existing translations.
- Use English `feature/` or `hotfix/` branches from the updated default branch (`master`).
- Extend Omeka; never patch core. Preserve CAS login/logout, user creation and update, roles,
  session/ticket storage and the database schema unless the change explicitly requires it.
- Authentication code: validate and escape all external input; never log credentials or tickets.
- Use the supported PHP syntax. Translate user-facing strings through the gettext workflow and
  escape output for its context.

## Verification

Run `php -l` on changed PHP files and exercise login and logout in a disposable Omeka S 4.x
instance. There is no PHPUnit suite yet; do not claim tests that were not run.

## Agent skills and automation

Read the matching skill in `.agents/skills/` when its task applies.
Claude Code uses symlinks in `.claude/skills/`, with `CLAUDE.md` pointing here.
External skills are installed from `omeka-s-contrib/omeka-s-skills` at `v0.2.1` with
`gh skills install OWNER/REPO PATH --dir .agents/skills` and refreshed with `gh skills update --all`.
Keep them verbatim, with provenance and licenses. See the
[skill assessment](.agents/references/skill-assessment.md) for the selection rationale.
