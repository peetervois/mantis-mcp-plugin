"""Check installation artifact layout, hidden protection file and revision timestamps."""
import importlib.util
from pathlib import Path
import re
import shutil
import tempfile
import unittest
from urllib.parse import urlsplit
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location("package_plugin", ROOT / "scripts/package.py")
PACKAGE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(PACKAGE)


class PackageTests(unittest.TestCase):
    def test_yaml_subrepo_ships_only_the_isolated_runtime_and_license(self):
        prefix = "MantisMcp/lib/yaml/"
        runtime = {
            "Dumper.php", "Escaper.php", "Inline.php", "Parser.php", "ParserState.php", "Unescaper.php",
            "Yaml.php", "Exception/DumpException.php", "Exception/ExceptionInterface.php",
            "Exception/ParseException.php", "Exception/RuntimeException.php", "Tag/TaggedValue.php",
        }
        with tempfile.TemporaryDirectory() as directory:
            with zipfile.ZipFile(PACKAGE.build(ROOT, Path(directory))) as archive:
                shipped = {name[len(prefix):] for name in archive.namelist() if name.startswith(prefix)}
                self.assertEqual(shipped, runtime | {"LICENSE"})
                self.assertEqual(archive.read(prefix + "LICENSE"), (ROOT / prefix / "LICENSE").read_bytes())
                for name in sorted(runtime):
                    with self.subTest(file=name):
                        code = archive.read(prefix + name)
                        namespace = "\\".join(["MantisMcp", "Vendor", "Yaml", *Path(name).parts[:-1]])
                        self.assertIn(f"namespace {namespace};".encode(), code)
                        self.assertNotIn(rb"Symfony\Component\Yaml", code)

    def test_deprecation_contracts_subrepo_ships_the_runtime_function_and_license(self):
        prefix = "MantisMcp/lib/deprecation-contracts/"
        with tempfile.TemporaryDirectory() as directory:
            with zipfile.ZipFile(PACKAGE.build(ROOT, Path(directory))) as archive:
                shipped = {name[len(prefix):] for name in archive.namelist() if name.startswith(prefix)}
                self.assertEqual(shipped, {"function.php", "LICENSE"})
                for name in shipped:
                    self.assertEqual(archive.read(prefix + name), (ROOT / prefix / name).read_bytes())

    def test_packaged_core_classes_use_the_plugin_namespace(self):
        with tempfile.TemporaryDirectory() as directory:
            output = PACKAGE.build(ROOT, Path(directory))
            with zipfile.ZipFile(output) as archive:
                core = [name for name in archive.namelist()
                        if name.startswith("MantisMcp/core/") and name.endswith(".php")]
                self.assertIn("MantisMcp/core/Protocol.php", core)
                for name in core:
                    with self.subTest(file=name):
                        declarations = re.findall(rb"(?m)^namespace\s+([^;{\s]+)\s*[;{]", archive.read(name))
                        self.assertEqual(declarations, [b"MantisMcp"])

    def test_packaged_mcp_endpoint_examples_use_documentation_hosts(self):
        example_domains = ("example.com", "example.net", "example.org", "example", "test", "invalid", "localhost")
        with tempfile.TemporaryDirectory() as directory:
            output = PACKAGE.build(ROOT, Path(directory))
            with zipfile.ZipFile(output) as archive:
                for name in archive.namelist():
                    if not name.endswith(".md"):
                        continue
                    document = archive.read(name).decode("utf-8")
                    for url in re.findall(r"""https?://[^\s`<>"'()]+""", document):
                        if "/plugins/MantisMcp/mcp" not in url:
                            continue
                        address = urlsplit(url.rstrip(".,;]"))
                        if not address.path.rstrip("/").endswith("/plugins/MantisMcp/mcp"):
                            continue
                        with self.subTest(document=name):
                            host = (address.hostname or "").rstrip(".")
                            is_example = any(host == domain or host.endswith("." + domain) for domain in example_domains)
                            self.assertTrue(is_example or host in ("127.0.0.1", "::1"), "Use an example host for MCP URLs")
                            self.assertTrue(address.username is None and address.password is None
                                            and not address.query and not address.fragment,
                                            "MCP examples must omit credentials, query strings and fragments")

    def test_zip_and_artifact_tree_have_identical_installable_bytes(self):
        with tempfile.TemporaryDirectory() as directory:
            output = PACKAGE.build(ROOT, Path(directory), epoch=1795644000)
            with zipfile.ZipFile(output) as archive:
                names = archive.namelist()
                self.assertIn("MantisMcp/.htaccess", names)
                self.assertIn("MantisMcp/MantisMcp.php", names)
                self.assertTrue(all(name.startswith("MantisMcp/") and not name.endswith(".zip") for name in names))
                tree = Path(directory) / "install"
                self.assertEqual(sorted(names), sorted(str(p.relative_to(tree)) for p in tree.rglob("*") if p.is_file()))
                for name in names:
                    self.assertEqual(archive.read(name), (tree / name).read_bytes())

    def test_new_revision_changes_timestamps_and_cleans_obsolete_staging_files(self):
        with tempfile.TemporaryDirectory() as directory:
            output = PACKAGE.build(ROOT, Path(directory), epoch=1795644000)
            with zipfile.ZipFile(output) as archive:
                first = archive.getinfo("MantisMcp/core/Protocol.php").date_time
            (Path(directory) / "install/MantisMcp/obsolete.php").write_text("old")
            PACKAGE.build(ROOT, Path(directory), epoch=1795644060)
            with zipfile.ZipFile(output) as archive:
                self.assertNotEqual(first, archive.getinfo("MantisMcp/core/Protocol.php").date_time)
            self.assertFalse((Path(directory) / "install/MantisMcp/obsolete.php").exists())

    def test_new_skill_and_supporting_files_are_packaged_automatically(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory) / "source"
            shutil.copytree(ROOT / "MantisMcp", root / "MantisMcp")
            for name in ("LICENSE", "README.md"):
                shutil.copyfile(ROOT / name, root / name)
            skill = root / ".agents/skills/new-guide"
            (skill / "scripts").mkdir(parents=True)
            (skill / "SKILL.md").write_text("---\nname: new-guide\ndescription: Example guide\n---\n")
            (skill / "scripts/example.py").write_bytes(b"# example\n")
            (skill / ".private").touch()
            out = Path(directory) / "out"
            with zipfile.ZipFile(PACKAGE.build(root, out, epoch=1795644000)) as archive:
                self.assertEqual(archive.read("MantisMcp/skills/new-guide/SKILL.md"), (skill / "SKILL.md").read_bytes())
                self.assertEqual(archive.read("MantisMcp/skills/new-guide/scripts/example.py"), b"# example\n")
                self.assertNotIn("MantisMcp/skills/new-guide/.private", archive.namelist())
            (skill / "scripts/link").symlink_to(root / "LICENSE")
            with self.assertRaises(ValueError):
                PACKAGE.build(root, out, epoch=1795644000)

    def test_refuses_a_symlink_for_installation_staging(self):
        with tempfile.TemporaryDirectory() as directory:
            out = Path(directory) / "output"
            out.mkdir()
            (out / "install").symlink_to(Path(directory), target_is_directory=True)
            with self.assertRaises(ValueError):
                PACKAGE.build(ROOT, out, epoch=1795644000)
