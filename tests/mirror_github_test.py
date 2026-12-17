"""Checks for the script that prepares the public mirror commit."""

import importlib.util
import json
import pathlib
import subprocess
import tempfile
import unittest


def load_script():
    path = pathlib.Path(__file__).resolve().parents[1] / 'utils/mirror_github.py'
    spec = importlib.util.spec_from_file_location('mirror_github', path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


mirror_github = load_script()


def git(repo, *args):
    result = subprocess.run(['git', '-C', str(repo), *args],
                            check=True, capture_output=True, text=True)
    return result.stdout.strip()


def write(root, name, text):
    path = root / name
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text)


def new_repo(root, branch, files):
    root.mkdir()
    git(root, 'init', '-q', '-b', branch)
    git(root, 'config', 'user.name', 'Test')
    git(root, 'config', 'user.email', 'test@example.invalid')
    git(root, 'config', 'commit.gpgsign', 'false')
    for name, text in files.items():
        write(root, name, text)
    git(root, 'add', '--all')
    git(root, 'commit', '-q', '-m', 'initial')
    return root


SOURCE_FILES = {
    'version.php': "<?php\n$plugin->version = 2030010100;\n$plugin->release = 'v9.0.0';\n",
    'lib.php': "<?php\n// New.\n",
    'tests/lib_test.php': "<?php\n// Kept although export-ignored.\n",
    '.gitattributes': "tests/ export-ignore\nbranding/ export-ignore\n",
    'branding/acme/brand.json': json.dumps({
        'frankenstyle': 'acme', 'display_name': 'Proctor by Acme',
        'code_patterns': {}, 'text_patterns': {},
    }),
    'branding/acme/classes/brand.php': "<?php\n// Overlay.\n",
    '.claude/commands/build.md': "Local tooling.\n",
}

TARGET_FILES = {
    'lib.php': "<?php\n// Old.\n",
    'removed.php': "<?php\n// Gone from the release.\n",
}


class MirrorGithubTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = pathlib.Path(directory.name)

    def repos(self, source_files=None):
        source = new_repo(self.root / 'source', 'main', source_files or SOURCE_FILES)
        git(source, 'tag', 'v9.0.0')
        target = new_repo(self.root / 'target', 'master', TARGET_FILES)
        return source, target

    def test_commit_is_the_tag_tree_without_the_excluded_paths(self):
        source, target = self.repos()
        # A later commit in the source must not leak into the mirror of the tag.
        write(source, 'lib.php', "<?php\n// Newer than the tag.\n")
        git(source, 'commit', '-q', '-am', 'after the tag')

        result = mirror_github.mirror(str(source), 'v9.0.0', str(target))

        self.assertEqual('release/v9.0.0', result['branch'])
        self.assertEqual('v9.0.0 (2030010100)', result['label'])
        self.assertEqual('release/v9.0.0', git(target, 'branch', '--show-current'))
        self.assertEqual('1', git(target, 'rev-list', '--count', 'master..HEAD'))
        self.assertEqual('Release v9.0.0 (2030010100)', git(target, 'log', '-1', '--format=%s'))
        self.assertEqual(
            ['.gitattributes', 'lib.php', 'tests/lib_test.php', 'version.php'],
            sorted(git(target, 'ls-files').splitlines()),
        )
        self.assertEqual("<?php\n// New.\n", (target / 'lib.php').read_text())
        self.assertFalse((target / 'removed.php').exists())
        self.assertFalse((target / 'branding').exists())
        self.assertFalse((target / '.claude').exists())
        # Nothing moved in the source repository.
        self.assertEqual('', git(source, 'status', '--porcelain'))
        self.assertEqual('', git(target, 'status', '--porcelain'))

    def test_refuses_to_commit_when_a_brand_name_is_found(self):
        files = dict(SOURCE_FILES)
        files['README.md'] = "Also sold as Proctor by ACME.\n"
        files['classes/acme_helper.php'] = "<?php\n"
        source, target = self.repos(files)

        with self.assertRaises(mirror_github.MirrorError) as raised:
            mirror_github.mirror(str(source), 'v9.0.0', str(target))

        self.assertIn('README.md (content)', str(raised.exception))
        self.assertIn('classes/acme_helper.php (file name)', str(raised.exception))
        self.assertEqual('0', git(target, 'rev-list', '--count', 'master..HEAD'))

    def test_refuses_an_unknown_tag_a_dirty_target_and_the_source_itself(self):
        source, target = self.repos()

        with self.assertRaisesRegex(mirror_github.MirrorError, 'does not exist'):
            mirror_github.mirror(str(source), 'v0.0.0', str(target))
        with self.assertRaisesRegex(mirror_github.MirrorError, 'separate clone'):
            mirror_github.mirror(str(source), 'v9.0.0', str(source))

        write(target, 'lib.php', "<?php\n// Edited.\n")
        with self.assertRaisesRegex(mirror_github.MirrorError, 'uncommitted changes'):
            mirror_github.mirror(str(source), 'v9.0.0', str(target))
        self.assertEqual('master', git(target, 'branch', '--show-current'))


if __name__ == '__main__':
    unittest.main()
