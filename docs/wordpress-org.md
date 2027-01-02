# Publishing ITC Abilities MCP

The public GitHub release is the handoff. Keep the existing reviewed PR, test-site verification and package checks. On the release host run `itc-release abilities --publish` after merging. It creates a draft, uploads the installable ZIP and checksum, checks the upload and publishes the release. GitHub then runs **Actions → WordPress.org release**. No separate SVN checkout or password on a developer machine is needed.

For a manual GitHub release, use a stable tag such as `v1.0.4` on a commit merged into main. Use the reviewed ZIP from the release process. Attach both `itc-abilities-mcp-1.0.4.zip` and its matching `.zip.sha256` before publishing. Replace the version in all three names together. Automatic source archives omit vendor dependencies. Drafts, prereleases and tag pushes alone do not publish. If a future automation creates the GitHub release with GITHUB_TOKEN, GitHub may suppress the follow-up release event. Use the manual run below in that case.

## Checks and recovery

1. Check the Actions run for the release tag. The workflow verifies the GitHub digest, SHA-256 file, tag ancestry, packaged first-party files, runtime layout and version headers. It extracts no credentials from WordPress. Only the commit step receives the WordPress.org SVN password.
2. One SVN commit updates trunk, a new immutable version tag and directory artwork. The workflow reads all three back. A retry of an identical current release makes no commit. Unexpected existing versions or differing files require investigation.
3. If interrupted, inspect the run and SVN tag first. In **Actions → WordPress.org release → Run workflow**, select main and enter the published tag. Leave **Commit** unchecked to rehearse. Select it to finish a verified release. Do not delete tags or reuse a version. Fix a bad release in a higher patch version.
4. Check the [directory listing](https://wordpress.org/plugins/itc-abilities-mcp/) and compare the public download with the tag. Complete any WordPress.org release confirmation if requested. SVN success does not prove that the Directory has finished processing the release.

## Maintainers

The GitHub environment `wordpress-org` allows main and v-prefixed tags. It has variable `SVN_USERNAME` and secret `SVN_PASSWORD`. Generate the dedicated password in [WordPress.org account settings](https://profiles.wordpress.org/me/profile/edit/group/3/?screen=svn-password). Rotation affects other repositories using the same account. Restrict write access and review workflow and publisher changes carefully. No secrets belong in Git, release notes, issues or logs.

The screenshots in `.wordpress-org/` are PNG exports from the Itouchcode setup and permissions guides. The banner and icon sources are in `docs/artwork/`. Keep art separate from the plugin ZIP. Run `bash build/package.sh` in a clean checkout and `python3 -B tests/directory.py` with svn and svnadmin installed. That rehearsal uses a disposable local repository only.

## Playground preview

Run `node playground/preview.mjs` to rebuild the sample. In a prepared Playground lab, copy `playground/preview-test.mjs` beside `site.mjs`, then run it with the blueprint path and the folder containing both official ZIPs. Repeat in a clean process with the final argument `reject`. Verify the public browser opens Requests and offers undo after approval.

For a listing without a blueprint, use the existing WordPress.org workflow on main with the current stable tag and **preview_only**. Rehearse before enabling **publish**. Only a missing blueprint can be added. Existing artwork, trunk and the complete published tag must match. A committer can then use Test Preview and enable public visibility on WordPress.org under Advanced. An SVN receipt alone does not confirm visibility. Later releases include the asset in their regular verification.
