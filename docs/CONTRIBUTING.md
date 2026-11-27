# Repository workflow

## Branches and pull requests

Use `main` as the single permanent branch. It holds reviewed, tested code and can include work for the next release. Git tags identify the commits that shipped.

| Branch | Use |
| --- | --- |
| `feature/<name>` | A feature or gameplay change |
| `fix/<name>` | A bug fix |
| `docs/<name>` | A documentation change |
| `release/<version>` | Release notes, version bump, and final verification |

Start each change from the latest `origin/main`. Push the work branch and open a focused pull request into `main` for every change, including docs, fixes, and release preparation. Run the checks relevant to the change, add a one-line player-facing summary when applicable, and record any migration or seeding requirements. Squash-merge through GitHub after review and verification, then delete the work branch.

If a production hotfix must ship before other work on `main`, branch from the last release tag. Release the fix as a patch, then bring the fix back into `main`.

## Versioning

Choose the next version when cutting a release. Review what will ship since the last release tag and base the bump on the most significant change in that batch. Several pull requests can ship under one version. Feature, fix, and documentation PRs leave the package versions alone.

| Bump | When to use it |
| --- | --- |
| Patch, such as `0.1.0` to `0.1.1` | Bug fixes, documentation, polish, and small balance adjustments |
| Minor, such as `0.1.0` to `0.2.0` | New features or significant changes to combat, progression, or save compatibility |
| `1.0.0` | The first stable public release |

For example, after `v0.1.0`, replay fixes and docs updates can ship as `v0.1.1`. If the same release also adds playable Siege mode, ship it as `v0.2.0`.

## Cutting a release

1. Review the merged PRs since the last release tag. Agree on the scope and version, and collect player-facing changes and deployment requirements from those PRs.
2. Open a release PR from a branch such as `release/0.1.1`. Update `package.json` and `package-lock.json` together, and add the version and release date to [CHANGELOG.md](../CHANGELOG.md). Use **Added**, **Changed**, **Fixed**, and **Removed** where applicable. Releases can cover several days, and releases on the same day each get their own version.
3. Verify the production build and relevant tests, then squash-merge the release PR through GitHub. Tag the resulting `main` commit (for example, `v0.1.1`). Use the changelog entry for the GitHub release notes and include any required migration or seeding commands.
4. Deploy with the Make target that matches the release. See the [local deployment guide](LOCAL_DEPLOYMENT.md). The footer displays the new package version after the frontend is rebuilt.
5. Keep published tags and entries fixed. Record subsequent changes in their pull requests for a later release.

