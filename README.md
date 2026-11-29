# Shajareh Tayyebah — Refactor Worktree

This repository is a controlled refactor of the uploaded Shajareh Tayyebah WordPress plugin.

## Working rules

- The original ZIP remains unchanged.
- Changes are grouped into reviewable commits.
- Database migrations must be additive, reversible where possible, and verified before cutover.
- The official game integration contract is `stp/v2/play-session`.
- Bricks is an optional presentation integration; core features should also be available through shortcodes.

See `CHANGELOG-REFACTOR.md` for the refactor log.
