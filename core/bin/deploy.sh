#!/usr/bin/env bash
#
# Deploys this server checkout (one per branch). Started two ways:
#   - by the deploy doorbell (POST /_deploy, see core/src/Deploy.php), which GitHub Actions rings after
#     the checks job passed, so a deploy starts within seconds;
#   - by cron every 15 minutes, as a safety net if a ring is lost:
#       */15 * * * * /bin/bash /home/USER/sites/DOMAIN/staging/core/bin/deploy.sh
#
# When the branch this checkout is on has a new commit on GitHub, and GitHub's "checks" job passed
# for that commit (and, on main, the commit is a merged pull request from staging whose result matches
# staging exactly), it:
#   1. backs up the database            (storage/backups/, newest 10 kept)
#   2. runs the new commit's migrations (before the new code goes live; additive migrations only)
#   3. fast-forwards the checkout       (the site now serves the new commit)
#
# It never touches .env, public/uploads/ or storage/ and never force-updates: a diverged history or
# uncommitted changes on the server stop the deploy. Silent when there is nothing to do; prints (so cron
# emails) only when it deploys or fails. Log: storage/logs/deploy.log. The last result is in storage/deploy-status
# (state, commit, message), which the doorbell reports back to the workflow.

main() {
    set -uo pipefail
    local site; site="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
    cd "$site" || exit 1
    export PATH="/usr/local/bin:/usr/bin:/bin:$PATH"

    mkdir -p storage/logs storage/backups
    local log="storage/logs/deploy.log"
    local new=""
    say() { printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" | tee -a "$log"; }
    status() { printf '%s\n%s\n%s\n' "$1" "$new" "${2:-}" > storage/deploy-status; }
    fail() { status failed "$*"; say "FAILED: $*"; exit 1; }

    # One deploy at a time.
    exec 9>storage/deploy.lock
    flock -n 9 || exit 0

    local php="php" ver
    ver="$(sed -n 's/.*"php"[[:space:]]*:[[:space:]]*"\([0-9]*\)\.\([0-9]*\)".*/\1\2/p' site.json)"
    [ -n "$ver" ] && [ -x "/opt/cpanel/ea-php$ver/root/usr/bin/php" ] && php="/opt/cpanel/ea-php$ver/root/usr/bin/php"

    local branch; branch="$(git symbolic-ref --short -q HEAD)" || fail "not on a branch"
    git fetch -q origin "$branch" 2>>"$log" || exit 0          # GitHub unreachable: try again next minute
    local old
    old="$(git rev-parse HEAD)"
    new="$(git rev-parse "origin/$branch")"
    [ "$old" = "$new" ] && { status deployed "up to date"; exit 0; }

    # Problems are reported once (cron emails the output), not every minute.
    #   hold: retried every minute until it clears (uncommitted changes, checks not passed...)
    #   stop: this commit is not retried; push a new commit (failed backup or migration)
    local reported="storage/deploy-reported" stopped="storage/deploy-stopped"
    [ "$(cat "$stopped" 2>/dev/null)" = "$new" ] && { status failed "$(cat storage/deploy-stopped-reason 2>/dev/null)"; exit 1; }
    hold() { status waiting "$*"; local key="$new $*"; [ "$(cat "$reported" 2>/dev/null)" = "$key" ] || { echo "$key" > "$reported"; say "WAITING: $*"; }; exit 1; }
    stop() { echo "$new" > "$stopped"; echo "$*" > storage/deploy-stopped-reason; fail "$*"; }

    git merge-base --is-ancestor "$old" "$new" || hold "origin/$branch (${new:0:7}) is not a fast-forward of ${old:0:7}: history was rewritten. Fix it by hand."
    [ -z "$(git status --porcelain --untracked-files=no)" ] || hold "uncommitted changes in the server checkout. Commit or discard them:
$(git status --short --untracked-files=no)"

    # Only deploy commits that passed GitHub's checks job.
    local repo state
    repo="$(git remote get-url origin | sed -E 's#^(https://github\.com/|git@github\.com:)##; s#\.git$##')"
    # GitHub's public API, read with the curl command (PHP's allow_url_fopen is often off on cPanel servers).
    gh() { curl -sS --fail -m 15 -A site-deploy -H 'Accept: application/vnd.github+json' "https://api.github.com/repos/$repo/$1" 2>>"$log"; }
    state="$(gh "commits/$new/check-runs?check_name=checks" | "$php" -r '
        $runs = json_decode(stream_get_contents(STDIN), true)["check_runs"] ?? null;
        if (!is_array($runs)) { echo "unknown"; exit; }
        if ($runs === []) { echo "missing"; exit; }
        $run = $runs[0];
        echo $run["status"] !== "completed" ? "pending" : (string) $run["conclusion"];
    ')"
    case "$state" in
        success) ;;
        pending) status pending "GitHub checks for ${new:0:7} are still running"; exit 0 ;;
        unknown) status pending "could not read the GitHub checks for ${new:0:7}; will retry (see deploy.log)"; exit 0 ;;
        missing) hold "no \"checks\" result on GitHub for ${new:0:7}; is .github/workflows/ci.yml in the repo?" ;;
        *) hold "GitHub checks did not pass for ${new:0:7} ($state). Not deploying." ;;
    esac

    # main (production) only deploys the merge of a pull request from staging, and only when the merged result is
    # exactly what was on staging, so nothing reaches production without having been on the staging site first.
    if [ "$branch" = "main" ]; then
        local head
        head="$(gh "commits/$new/pulls" | "$php" -r '
            $pulls = json_decode(stream_get_contents(STDIN), true);
            if (!is_array($pulls)) { echo "unknown"; exit; }
            foreach ($pulls as $pr) {
                if (($pr["merged_at"] ?? null) && ($pr["merge_commit_sha"] ?? "") === $argv[2]
                    && ($pr["base"]["ref"] ?? "") === "main" && ($pr["head"]["ref"] ?? "") === "staging"
                    && ($pr["head"]["repo"]["full_name"] ?? "") === $argv[1]) { echo $pr["head"]["sha"]; exit; }
            }
            echo "none";
        ' "$repo" "$new")"
        case "$head" in
            unknown) status pending "could not reach GitHub to verify the pull request"; exit 0 ;;
            none) hold "${new:0:7} on main is not the merge of a pull request from staging. Production only deploys merged staging PRs." ;;
        esac
        git cat-file -e "$head^{commit}" 2>/dev/null || git fetch -q origin "$head" 2>>"$log" || git fetch -q origin staging 2>>"$log"
        git cat-file -e "$head^{commit}" 2>/dev/null || { status pending "could not fetch staging commit ${head:0:7}"; exit 0; }
        [ "$(git rev-parse "$new^{tree}")" = "$(git rev-parse "$head^{tree}")" ] \
            || hold "main at ${new:0:7} does not match staging at ${head:0:7}: main has changes that never went through staging. Merge main into staging, check the staging site, then merge a new pull request."
    fi

    status running "deploying ${old:0:7} -> ${new:0:7}"
    say "Deploying $branch ${old:0:7} -> ${new:0:7}"

    if grep -q '"database"[[:space:]]*:[[:space:]]*true' site.json; then
        "$php" core/bin/backup-db.php "${old:0:7}" >>"$log" 2>&1 || stop "database backup failed (see $log)"

        # Run the NEW commit's migrations from a temporary checkout, against this site's database.
        local tmp="storage/deploy-tmp"
        git worktree remove --force "$tmp" >/dev/null 2>&1; rm -rf "$tmp"
        git worktree add -q --detach "$tmp" "$new" 2>>"$log" || stop "could not check out $new"
        ln -s "$site/.env" "$tmp/.env"
        "$php" "$tmp/core/bin/migrate.php" 2>&1 | tee -a "$log"
        local migrated=${PIPESTATUS[0]}
        git worktree remove --force "$tmp" >/dev/null 2>&1
        [ "$migrated" -eq 0 ] || stop "migration failed; the site is still on ${old:0:7}. Fix the migration and push again."
    fi

    git merge -q --ff-only "$new" 2>>"$log" || stop "fast-forward to $new failed"
    rm -f "$reported" "$stopped"
    status deployed "$(git log -1 --format=%s "$new")"
    say "Deployed $branch ${new:0:7}: $(git log -1 --format=%s "$new")"
}

# Wrapped in a function so bash has read the whole script before the deploy replaces this file.
main "$@"
exit $?
