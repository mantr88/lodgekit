# The changelog workflow keeps the checkout credentials

Every other workflow checks out with `persist-credentials: false`. `update-changelog` keeps the token because `git-auto-commit-action` pushes the CHANGELOG commit with it, hence the `zizmor: ignore[artipacked]` on that step.
