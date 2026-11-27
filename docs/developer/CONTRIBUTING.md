# Repository workflow

## Branches and pull requests

Use `develop` to integrate work for the next release and `main` to hold shipped releases. Git tags identify the commits that shipped.

| Branch | Use |
| --- | --- |
| `feature/<name>` | A feature or gameplay change |
| `fix/<name>` | A bug fix |
| `docs/<name>` | A documentation change |
| `release/<version>` | Release notes, version bump, and final verification |

Start every work branch from the latest `develop`. Push feature, fix, and docs branches and open focused pull requests into `develop`. Run the relevant checks, add a one-line player-facing summary when applicable, and record any migration or seeding requirements. Squash-merge through GitHub after review and verification, then delete the merged work branch.

After pushing a work branch, switch back to `develop`. Once `develop` is on GitHub, update it with `git pull --ff-only` before starting the next branch. Push changes on work branches and use pull requests to update `develop` and `main`.

## Versioning

Choose the next version when cutting a release. Review what will ship since the last release tag and base the bump on the most significant change in that batch. Several pull requests can ship under one version. Feature, fix, and documentation PRs leave the package versions alone.

| Bump | When to use it |
| --- | --- |
| Patch, such as `0.1.0` to `0.1.1` | Bug fixes, documentation, polish, and small balance adjustments |
| Minor, such as `0.1.0` to `0.2.0` | New features or significant changes to combat, progression, or save compatibility |
| `1.0.0` | The first stable public release |

For example, after `v0.1.0`, replay fixes and docs updates can ship as `v0.1.1`. If the same release also adds playable Siege mode, ship it as `v0.2.0`.

## Cutting a release

1. Review the changes on `develop` since the last release tag. Agree on the scope and version, and collect player-facing changes and deployment requirements from the merged PRs.
2. Branch from `develop` using a name such as `release/0.1.1` and target `main` with the release PR. Update `package.json` and `package-lock.json` together, and add the version and release date to [CHANGELOG.md](../../CHANGELOG.md). Use **Added**, **Changed**, **Fixed**, and **Removed** where applicable. Releases can cover several days, and releases on the same day each get their own version.
3. Verify the production build and relevant tests, then use a merge commit for the release PR to preserve the history shared with `develop`. Tag the resulting `main` commit (for example, `v0.1.1`). Use the changelog entry for the GitHub release notes and include any required migration or seeding commands.
4. Deploy with the Make target that matches the release. See the [local deployment guide](LOCAL_DEPLOYMENT.md). The footer displays the new package version after the frontend is rebuilt.
5. Merge `main` back into `develop` through a PR using a merge commit so the version and release notes are available for the next development cycle. Keep published tags and entries fixed.

