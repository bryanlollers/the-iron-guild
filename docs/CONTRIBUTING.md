# Repository workflow

## Branches and pull requests

Use `main` as the single permanent branch. It holds reviewed, tested code and can include work for the next release. Git tags identify the commits that shipped.

| Branch | Use |
| --- | --- |
| `feature/<name>` | A feature or gameplay change |
| `fix/<name>` | A bug fix |
| `docs/<name>` | A documentation change |
| `release/<version>` | Release notes, version bump, and final verification |

Branch from `main`, keep each pull request focused, and run the checks relevant to the change. Add a one-line player-facing summary when applicable. Record any database migration or seeding requirements in the PR. Squash-merge after review and verification, then delete the branch.

If a production hotfix must ship before other work on `main`, branch from the last release tag. Release the fix as a patch, then bring the fix back into `main`.

## Versioning

While the game is in `0.x`, choose the bump based on the largest change in the release.

| Bump | When to use it |
| --- | --- |
| Patch, such as `0.1.0` to `0.1.1` | Bug fixes, documentation, polish, and small balance adjustments |
| Minor, such as `0.1.0` to `0.2.0` | New features or significant changes to combat, progression, or save compatibility |
| `1.0.0` | The first stable public release |

## Cutting a release

1. Review merged pull requests since the last release tag. Use PR descriptions to collect player-facing changes and any deployment requirements.
2. Open a release PR with a new version and release date in [CHANGELOG.md](../CHANGELOG.md). Use **Added**, **Changed**, **Fixed**, and **Removed** where applicable. Releases can include work from multiple days. Releases on the same day each get their own version.
3. Update `package.json` and `package-lock.json` together. The footer reads the package version at build time. Verify the build and relevant tests.
4. Merge the release PR, then tag the exact release commit (for example, `v0.2.0`). Use the changelog entry for the GitHub release notes and include any required migration or seeding steps.
5. Keep published tags and entries fixed. Record subsequent changes in their pull requests and include them in a later release.

