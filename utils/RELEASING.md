# Publishing a release

The plugin is developed, reviewed and tagged in the internal GitLab repository.
The public GitHub repository is a mirror of the releases: it receives **one
commit per release**, through a pull request that a code owner approves.

Two rules follow from that:

- Do not author changes on GitHub. A change merged there directly is replaced by
  the next release commit. Changes and fixes go through GitLab first.
- Do not push GitLab branches or tags to GitHub. The two histories are unrelated,
  and the GitLab history contains paths that are not public.

## Steps

1. **Prepare the release change** and get it reviewed and merged to `main`:
   - Set `$plugin->version` in `version.php` by hand (format `YYYYMMDDNN`). It
     must be higher than the previous release; never reuse a version that a
     site has already installed. Set `$plugin->release` to the new `v<release>`.
   - Describe the release in `CHANGELOG.md`.
   - If `amd/src/*.js` changed, rebuild `amd/build` first; `make release` does
     not do it (see "Build and release" in `README.md`).
2. **Tag** the release commit on `main` with an annotated tag `v<release>`, for
   example `v3.0.2`. The tag is the release name, not the version number.
3. **Build** the packages with the tag checked out (`make release` or
   `make release-docker`). The archive is written to
   `releases/constructor-<version>.zip`; the build fails if it contains
   development files. Note the SHA-256 of the ZIP.
4. **Upload** the ZIP as a new version in the Moodle plugins directory and wait
   for its automated check.
5. **Prepare the mirror commit** in a fresh clone of the public repository:

   ```
   git clone <public repository> ../public
   python3 utils/mirror_github.py v<release> ../public
   ```

   The script creates the branch `release/v<release>` there with one commit: the
   tag's tree without the paths listed in `EXCLUDED`. It stops without committing
   if the result is not exactly that tree, or if a brand name is found in it. It
   does not push.
6. **Open the pull request**: push `release/v<release>` from that clone and open
   a pull request to `master`. A code owner other than the author approves it.
   Merge it with *Squash and merge*, so that `master` gains exactly one commit.
7. **Tag and publish on GitHub**: tag the merged commit `v<release>` and create
   a GitHub Release with the ZIP from step 3 attached. The file must be the one
   uploaded in step 4; compare the SHA-256.
8. **Link the version**: in the Moodle plugins directory, set the repository tag
   of the new version to `v<release>`.

## Checks

- `python3 -m unittest tests/mirror_github_test.py tests/release_test.py` covers
  the two scripts used above.
- After step 6, `master` of the public repository and the release tag hold the
  same files apart from the excluded paths. The script prints the tree id it
  committed; `git rev-parse master^{tree}` in the public clone prints the same
  id after the merge.
