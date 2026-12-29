---
status: deprecated
---

# The changelog workflow keeps the checkout credentials

Every other workflow checks out with `persist-credentials: false`. `update-changelog` keeps the token because `git-auto-commit-action` pushes the CHANGELOG commit with it, hence the `zizmor: ignore[artipacked]` on that step.

Deprecated on 2026-12-29: the `update-changelog` workflow is removed. The release notes are written in `CHANGELOG.md` by hand before the tag, so the workflow would have repeated them under a second heading, and its commit came after the tag, too late for the release itself. No workflow keeps the checkout credentials any more.
