#!/usr/bin/env python3

"""Prepare the public mirror commit for one release.

The plugin is developed, reviewed and tagged in the source repository. The
public repository receives one commit per release: the tree of the release tag
without the paths in EXCLUDED. This script builds that commit in a separate
clone of the public repository, on a new branch, and proves that the result is
the tag's tree. It never pushes; pushing and opening the pull request stay with
the person running it (see utils/RELEASING.md).

    python3 utils/mirror_github.py v3.0.2 ../moodle-availability_proctor

What it does, in order:

1. Checks that the tag exists here and that the target is a clean clone of
   another repository.
2. Creates the branch release/<tag> in the target from its base branch.
3. Replaces every tracked file there with the tag's tree minus EXCLUDED.
4. Refuses to commit if the name of any brand under branding/ appears in a file
   name or in file content, because brand builds are not public.
5. Commits once and compares the committed tree with the expected one.
"""

import argparse
import json
import os
import re
import subprocess
import sys
import tempfile


# Top-level paths that never reach the public repository: the brand overlays,
# and the local assistant tooling.
EXCLUDED = ('branding', '.claude', 'CLAUDE.md')

DEFAULT_BASE = 'master'


class MirrorError(Exception):
    """A condition under which no mirror commit may be made."""


def git(repo, *args, env=None, check=True):
    """Run git in a repository and return its trimmed standard output."""
    process_env = dict(os.environ)
    if env:
        process_env.update(env)
    result = subprocess.run(
        ['git', '-C', repo, *args],
        env=process_env, capture_output=True, text=True,
    )
    if check and result.returncode != 0:
        raise MirrorError(
            'git %s failed in %s:\n%s' % (' '.join(args), repo, result.stderr.strip())
        )
    return result.stdout.strip()


def toplevel(path):
    """The work tree a path belongs to, or an error when it is not in one."""
    if not os.path.isdir(path):
        raise MirrorError('%s is not a directory.' % path)
    return os.path.realpath(git(path, 'rev-parse', '--show-toplevel'))


def brand_names(source, tag):
    """Names that identify a brand build: every word a brand.json introduces.

    Taken from the tag rather than written here, so that this file can be
    public and a brand added later is covered without editing it.
    """
    names = set()
    listing = git(source, 'ls-tree', '-d', '--name-only', tag, 'branding/', check=False)
    for path in filter(None, listing.splitlines()):
        brand = os.path.basename(path.rstrip('/'))
        names.add(brand.lower())
        raw = git(source, 'show', '%s:branding/%s/brand.json' % (tag, brand), check=False)
        if not raw:
            continue
        config = json.loads(raw)
        names.add(str(config.get('frankenstyle', '')).lower())
        for word in re.findall(r'[A-Za-z]+', str(config.get('display_name', ''))):
            names.add(word.lower())
    # The words the default build is made of are not a leak.
    return sorted(names - {'', 'proctor', 'by', 'constructor'})


def release_label(source, tag):
    """'v3.0.2 (2026121600)' from the tag's version.php, or the tag alone."""
    text = git(source, 'show', '%s:version.php' % tag, check=False)
    version = re.search(r"\$plugin->version\s*=\s*(\d+)", text)
    release = re.search(r"\$plugin->release\s*=\s*'([^']+)'", text)
    if version and release:
        return '%s (%s)' % (release.group(1), version.group(1))
    return tag


def export_tree(source, tag, target):
    """Write the tag's tree minus EXCLUDED into the target; return its tree id.

    A private index keeps the source repository's own index and work tree
    untouched. `git archive` is not used: it drops the export-ignore paths
    (tests, build tooling), and those belong in the public repository.
    """
    with tempfile.TemporaryDirectory() as directory:
        env = {'GIT_INDEX_FILE': os.path.join(directory, 'index')}
        git(source, 'read-tree', tag, env=env)
        git(source, 'rm', '-r', '-q', '-f', '--cached', '--ignore-unmatch', '--', *EXCLUDED, env=env)
        expected = git(source, 'write-tree', env=env)
        git(source, '--work-tree', target, 'checkout-index', '--all', '--force', env=env)
    return expected


def find_leaks(target, names):
    """Staged files whose name or content mentions a brand name."""
    leaks = []
    if not names:
        return leaks
    pattern = '|'.join(re.escape(name) for name in names)
    for path in git(target, 'ls-files').splitlines():
        if re.search(pattern, path, re.IGNORECASE):
            leaks.append('%s (file name)' % path)
    hits = git(target, 'grep', '--cached', '-I', '-i', '-l', '-E', pattern, check=False)
    leaks.extend('%s (content)' % path for path in filter(None, hits.splitlines()))
    return leaks


def mirror(source, tag, target, base=DEFAULT_BASE, message=None):
    """Build the mirror commit; return a dict describing it."""
    source = toplevel(source)
    target = toplevel(target)
    if source == target:
        raise MirrorError('The target must be a separate clone of the public repository.')

    commit = git(source, 'rev-parse', '--verify', '--quiet', tag + '^{commit}', check=False)
    if not commit:
        raise MirrorError('Tag %s does not exist in %s.' % (tag, source))

    if git(target, 'status', '--porcelain'):
        raise MirrorError('%s has uncommitted changes; start from a clean clone.' % target)
    if not git(target, 'rev-parse', '--verify', '--quiet', base + '^{commit}', check=False):
        raise MirrorError('Branch %s does not exist in %s.' % (base, target))

    branch = 'release/' + tag
    if git(target, 'rev-parse', '--verify', '--quiet', 'refs/heads/' + branch, check=False):
        raise MirrorError('Branch %s already exists in %s.' % (branch, target))

    names = brand_names(source, tag)

    git(target, 'switch', '-q', '-c', branch, base)
    try:
        git(target, 'rm', '-r', '-q', '--ignore-unmatch', '.')
        expected = export_tree(source, tag, target)
        git(target, 'add', '--all')

        leaks = find_leaks(target, names)
        if leaks:
            raise MirrorError(
                'Brand names found; nothing was committed. Branch %s in %s holds the '
                'staged files for inspection:\n  %s' % (branch, target, '\n  '.join(leaks))
            )

        staged = git(target, 'write-tree')
        if staged != expected:
            raise MirrorError(
                'The staged tree %s is not the expected tree %s; nothing was committed.'
                % (staged, expected)
            )
        if staged == git(target, 'rev-parse', base + '^{tree}'):
            raise MirrorError('%s already holds this tree; there is nothing to mirror.' % base)

        label = release_label(source, tag)
        git(target, 'commit', '-q', '-m', message or 'Release %s' % label)

        committed = git(target, 'rev-parse', 'HEAD^{tree}')
        if committed != expected:
            raise MirrorError('The committed tree %s is not the expected tree %s.' % (committed, expected))
    except MirrorError as error:
        raise MirrorError(
            '%s\nThe target clone is left on branch %s. Start again from a fresh clone.'
            % (error, branch)
        ) from None

    return {
        'branch': branch,
        'commit': git(target, 'rev-parse', 'HEAD'),
        'tree': committed,
        'label': label,
        'files': len(git(target, 'ls-files').splitlines()),
        'summary': git(target, 'diff', '--shortstat', base, 'HEAD'),
        'checked_names': len(names),
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('tag', help='release tag in this repository, for example v3.0.2')
    parser.add_argument('target', help='path of a clean clone of the public repository')
    parser.add_argument('--base', default=DEFAULT_BASE,
                        help='branch of the public repository to build on (default: %(default)s)')
    parser.add_argument('--message', help='commit message (default: "Release <release> (<version>)")')
    args = parser.parse_args()

    source = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    try:
        result = mirror(source, args.tag, args.target, args.base, args.message)
    except MirrorError as error:
        print('mirror_github: %s' % error, file=sys.stderr)
        return 1

    print('Mirror commit for %s is ready.' % result['label'])
    print('  branch  %s' % result['branch'])
    print('  commit  %s' % result['commit'])
    print('  tree    %s (equals %s without %s)' % (result['tree'], args.tag, ', '.join(EXCLUDED)))
    print('  files   %d;%s' % (result['files'], ' ' + result['summary'] if result['summary'] else ''))
    print('  checked %d brand name(s): none found' % result['checked_names'])
    print('Nothing was pushed. Next: push the branch and open the pull request (utils/RELEASING.md).')
    return 0


if __name__ == '__main__':
    sys.exit(main())
