# Releasing

For maintainers. One version covers the application, the image and the packages `seatplus/web`, `seatplus/auth` and
`seatplus/eveapi`.

## How a release works

1. When CI passes on `main`, `release-please.yml` opens or updates the pull request `chore(main): release …`. It contains
   the next version and the changelog, both derived from the commit messages.
2. You merge this pull request.
3. When CI passes on the merge commit, `release-please.yml` creates the tag and a **draft** GitHub release. It refuses to
   do so if CI has not passed on exactly this commit.
4. The tag starts `release.yml`: check the version, the branch and CI again → split the modules → build, scan and push the
   image → attach the files for operators → publish the draft.

The GitHub release becomes visible in the last step, so operators never see half a release. The pushed packages and
images are public before that.

Nothing leaves this repository until you create these variables. Delete a variable to switch its part off again.

| Variable | With the value `true` |
|---|---|
| `RELEASE_PLEASE` | maintains the release pull request, creates tags and drafts |
| `PUBLISH_SPLITS` | pushes `main` and release tags to the three repositories |
| `PUBLISH_IMAGES` | pushes images, including nightlies and weekly rebuilds, and publishes the draft |

## Make a release candidate

1. Check the pull request `chore(main): release 5.2.0-rc.N`: version, changelog, and a green `ci`. If GitHub says that the
   branch is out of date, press *Update branch*.
2. Merge it.
3. Watch the run: `gh run list --workflow release.yml`.
4. Test the result as described in [installation.md](installation.md), with the files of this pre-release. Update an
   existing installation with `./seatplus.sh update`, not with a plain `docker compose up -d`: if the database upgrade
   fails, only the script keeps the old version running. Recommend the same to operators.

In the first changelog entry the link of the version does not work, because core has no tag 5.1.1. A change is listed twice
if both the commit and the title of its pull request are conventional (`fix: …`); give a pull request with several commits
a plain title to avoid that.

Every further `fix` or `feat` on `main` proposes the next candidate. A pull request without them proposes nothing.

A candidate never moves the image tags `5`, `5.2` and `latest`. Its `env.example` names the exact version.

## Change the files of operators

The image contains `deploy/compose.yaml` and `deploy/seatplus.sh`, and `./seatplus.sh update` replaces the files on the
server with them. The `seatplus.sh` that is already on the server does this, and it can be several releases old:

- Add the checksum of every changed file to `deploy/known.sha256` and never remove a line. CI prints the missing line.
- Keep the services `migrate`, `web`, `horizon` and `scheduler` in `compose.yaml`.
- Never raise the major version of PostgreSQL there without a way to move the data. The new version cannot read the old
  files.

## Make a stable release

1. Open a pull request that sets `"prerelease": false` in `release-please-config.json`. Its commit message must end with
   the version, because a change of the configuration alone proposes no release:

   ```
   fix: release 5.2 as stable

   Release-As: 5.2.0
   ```

2. Merge it, then check and merge the pull request `chore(main): release 5.2.0`.

The GitHub release lists the changes of all its candidates too. From then on, a `fix` proposes 5.2.1 and a `feat` proposes
5.3.0. To start with candidates for 5.3, set `"prerelease": true` again.

For each new minor or major version, also change these places on `main`, for example to 5.3:

- `branch-alias` in the four `composer.json` files to `5.3.x-dev`
- the constraints of `modules/auth` and `modules/web` on the other Seatplus packages to `^5.3`
- `CHANGELOG.md`: remove the section "Before you install 5.2.0". Write a new one, "Before you install 5.3.0", only if operators
  must do something. It appears in the notes of 5.3.0 and its candidates, not in those of patch releases

## Wrong version

A breaking change (`feat!`) proposes 6.0.0. The check `ci` then fails on the release pull request, because `main` is 5.x.

- To stay on 5.x, add a commit to `main` through a pull request. It can be empty (`git commit --allow-empty`):

  ```
  fix: keep the version on 5.x

  Release-As: 5.2.0-rc.3
  ```

- To really start 6.0, change `branch-alias` and the constraints of the modules as for every new version, see
  [above](#make-a-stable-release).

## When a step fails

Until the last step, the release is a draft, and every step can run again. Use **Re-run failed jobs**, or
`gh run rerun <run-id> --failed`. When the run is older than 30 days, start a new one:
`gh workflow run release.yml --ref 5.2.0-rc.1`.

| Failure | What to do |
|---|---|
| CI fails on the merge commit | There is no tag yet. If the failure was random, run it again. Otherwise see below. |
| Check: the tag is not the version of the manifest | Someone created the tag by hand. Delete it: `git push origin :refs/tags/<tag>`. |
| Split: `5.x … has the commits above` | Someone committed to the old branch. Port the commits to `modules/<name>`, then set `ported_until` in `scripts/split.sh` to the last one. |
| Split: `main … does not continue 5.x` | The branch `main` there is not a split. Rename it. |
| Split: `already has a tag … for another commit` | Never move the tag, because Composer users may have it. Release the next version. |
| Image: a critical finding with a fix | Update the dependency or the base image on `main` and release the next version. |
| GitHub release: nobody can download the image | Make the package public, see [step 5](#5-make-the-image-public). |

If a version that has a tag cannot be finished, leave the tag, delete the draft (`gh release delete <version>`) and
release the next version.

If CI fails for good on the merge commit, the version has no tag yet and can be used again:

1. Replace the label `autorelease: pending` of the merged release pull request with `autorelease: tagged`.
2. Merge a pull request that fixes the problem and reverts the release commit (`git revert -m 1 <merge commit>`).
   release-please then proposes the same version again, with the fix.

## One-time setup

Do the steps in this order. The commands need `gh` with admin rights.

### 1. Make `main` the default branch

GitHub starts `release-please.yml`, the nightlies and the rebuilds only from the default branch.

```bash
gh repo edit seatplus/core --default-branch main
```

### 2. Require CI

Do this before you set `RELEASE_PLEASE`. The rule runs CI on the exact result of a merge, so a release pull request with a
failing check cannot be merged.

```bash
gh api --method POST repos/seatplus/core/rulesets --input - <<'JSON'
{
  "name": "main",
  "target": "branch",
  "enforcement": "active",
  "conditions": { "ref_name": { "include": ["refs/heads/main"], "exclude": [] } },
  "rules": [
    { "type": "deletion" },
    { "type": "non_fast_forward" },
    { "type": "pull_request", "parameters": {
      "required_approving_review_count": 0, "dismiss_stale_reviews_on_push": false, "require_code_owner_review": false,
      "require_last_push_approval": false, "required_review_thread_resolution": false } },
    { "type": "required_status_checks", "parameters": {
      "strict_required_status_checks_policy": true,
      "required_status_checks": [{ "context": "ci", "integration_id": 15368 }] } }
  ]
}
JSON
```

### 3. Check the release app

`release-please.yml` uses the GitHub App that this repository already knows (`vars.RELEASE_APP_ID`,
`secrets.RELEASE_APP_PRIVATE_KEY`), because tags and pull requests created with `GITHUB_TOKEN` start no workflows.

1. Open *seatplus → Settings → Developer settings → GitHub Apps → (the app) → Permissions & events*.
2. Set the repository permissions *Contents*, *Issues* and *Pull requests* to *Read and write*, and save.
3. Open *Install App → seatplus → ⚙*. The app must be installed on `core`. Accept the new permissions there.

Then switch it on. The release pull request appears after the next CI run on `main`, or at once with the second command:

```bash
gh variable set RELEASE_PLEASE --body true --repo seatplus/core
gh workflow run release-please.yml --repo seatplus/core
```

### 4. Allow images

```bash
gh variable set PUBLISH_IMAGES --body true --repo seatplus/core
```

This also starts the nightlies. No secret is needed.

### 5. Make the image public

GHCR creates a package as private. After the first push, open
<https://github.com/orgs/seatplus/packages/container/seatplus/settings> → *Change visibility* → *Public*. If the option is
missing, allow public packages in *seatplus → Settings → Packages*. If the release ran before that, its last job failed:
run it again.

To avoid this, start a nightly first and make the package public then: `gh workflow run nightly.yml --repo seatplus/core`.

### 6. Connect the three repositories

You can do this after the first release candidate, see [below](#the-first-candidate-without-the-three-repositories).

Each repository gets its own deploy key. A key works for one repository only and does not expire. The keys are in the
environment `mirrors`, which only `main` and release tags can use. Pull requests never reach them, neither from forks nor
from branches.

```bash
gh api --method PUT repos/seatplus/core/environments/mirrors --input - <<'JSON'
{ "deployment_branch_policy": { "protected_branches": false, "custom_branch_policies": true } }
JSON
gh api --method POST repos/seatplus/core/environments/mirrors/deployment-branch-policies -f name=main -f type=branch
gh api --method POST repos/seatplus/core/environments/mirrors/deployment-branch-policies -f name='*.*.*' -f type=tag

keys="$(mktemp -d)"
for module in web auth eveapi; do
  ssh-keygen -q -t ed25519 -N '' -C 'seatplus/core split' -f "$keys/$module"
  gh repo deploy-key add "$keys/$module.pub" --repo "seatplus/$module" --title 'seatplus/core split' --allow-write
  gh secret set "SPLIT_KEY_$module" --env mirrors --repo seatplus/core <"$keys/$module"
done
rm -r "${keys:?}"

gh variable set PUBLISH_SPLITS --body true --repo seatplus/core
gh workflow run split.yml --repo seatplus/core --ref main
```

The first run creates the **new branch `main`** in each repository. It continues the last commit of `5.x` and adds the
commits made here since the import. `5.x`, all other branches and all tags stay as they are, and nothing is ever
force-pushed. `scripts/split.test.sh` shows the same with local copies.

### 7. Turn the three repositories into mirrors

After `main` exists there:

1. Move the open issues, then switch issues off:

   ```bash
   for module in web auth eveapi; do
     gh issue list --repo "seatplus/$module" --state open --limit 500 --json number --jq '.[].number' |
       while read -r number; do gh issue transfer "$number" seatplus/core --repo "seatplus/$module" </dev/null; done
     gh issue list --repo "seatplus/$module" --state open
   done
   ```

   If the lists are empty:

   ```bash
   for module in web auth eveapi; do gh repo edit "seatplus/$module" --enable-issues=false; done
   ```

2. Make `main` the default branch. This also activates the workflow that closes pull requests with a pointer to core:

   ```bash
   for module in web auth eveapi; do gh repo edit "seatplus/$module" --default-branch main; done
   ```

3. Close the pull requests that are already open. The workflow sees only new ones:
   `gh pr list --repo seatplus/web`, and the same for `auth` and `eveapi`.
4. Do not archive the repositories, because an archived repository accepts no pushes.

### 8. Check Packagist

The package pages keep their repository URLs. On <https://packagist.org/packages/seatplus/web>, and the same for `auth`,
`eveapi` and `core`:

1. Log in and press *Update*. `dev-main` must appear.
2. If the page warns that the package is not updated automatically, follow its link to set up the GitHub hook.

## The first candidate without the three repositories

Do steps 1 to 5 only and leave `PUBLISH_SPLITS` unset. The release then skips the split and still publishes the image and
the GitHub release. Operators notice no difference, because the image contains the modules. Only Composer cannot find
5.2 of the three packages yet, which affects plugins that run their own tests.

To add the packages of this candidate later, do step 6, then run the split on the tag:

```bash
gh workflow run split.yml --repo seatplus/core --ref 5.2.0-rc.1
```
