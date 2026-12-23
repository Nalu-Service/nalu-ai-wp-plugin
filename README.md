# Noevora WordPress plugin

Adds a Noevora chatbot to a WordPress site. Setup and user-facing docs are in [readme.txt](readme.txt).

The plugin was called Nalu AI before 2.2.0. The `nalu-ai` folder and file names, the `nalu-ai.zip` release
asset, the `nalu_ai_*` option and function names, and the `[nalu_ai_chatbot]` shortcode keep the old name on
purpose: installed sites find updates, settings, and content by them.

## Releasing a new version

Pushing a version tag publishes the plugin to noevora.ai, and every site running 2.3.0 or later
updates from there (`includes/updater.php`).

1. Bump the version in all three places, which `bin/build-zip.sh` checks:
   - `Version:` in the `nalu-ai.php` header
   - `NALU_AI_VERSION` in `nalu-ai.php`
   - `Stable tag:` in `readme.txt` (and add a changelog entry)
2. Merge to `main`.
3. Tag and push:

   ```bash
   git tag v2.3.0 && git push origin v2.3.0
   ```

The Release workflow builds `nalu-ai.zip` and sends it to `https://noevora.ai/api/v1/wordpress-plugin`.
The changelog entry in `readme.txt` becomes the update's release notes. Sites see the update within
about 12 hours, or right away from **Noevora > Check for updates**.

- Noevora only accepts a version higher than the published one, so fix a bad release with a new version.
- There is no secret to set up. Noevora checks a token GitHub signs for this repository's
  `.github/workflows/release.yml`; renaming that file means changing `src/lib/github-release-token.ts`
  in the Noevora repository first.
- The latest zip, for installing by hand: <https://noevora.ai/api/v1/wordpress-plugin/download>

### Before making this repository private

Versions 2.0.0 to 2.2.1 look for updates in this repository's public GitHub releases, so the workflow
still publishes one. Make the repository private only once every site runs 2.3.0 or later. A site left
on an older version stops seeing updates and has to install the zip above by hand. Then delete the
GitHub release step from the workflow.

To build the zip locally: `bin/build-zip.sh`. It packages the committed `HEAD`, not uncommitted changes.
