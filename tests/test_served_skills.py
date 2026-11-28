"""Exercise both skill interfaces through the installed ZIP and the native auth fixture."""
import base64
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
from urllib.parse import quote, unquote
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PACKAGE_SPEC = importlib.util.spec_from_file_location("skill_package", ROOT / "scripts/package.py")
PACKAGE = importlib.util.module_from_spec(PACKAGE_SPEC)
PACKAGE_SPEC.loader.exec_module(PACKAGE)

PHP_REQUEST = """
require $argv[1];
reset_state();
$input = json_decode(stream_get_contents(STDIN));
if ($input->method === 'ai_skills') {
    $response = send_request(tool_call('ai_skills', $input->params));
} else {
    $response = modern_request($input->method, (array) $input->params);
}
echo (string) $response->getBody();
"""


@unittest.skipUnless(os.environ.get("MANTISBT_SOURCE"), "requires the MantisBT test fixture")
class InstalledSkillsTest(unittest.TestCase):
    def test_both_interfaces_read_the_same_live_installation(self):
        with tempfile.TemporaryDirectory() as temp:
            dest = Path(temp)
            with zipfile.ZipFile(PACKAGE.build(ROOT, dest / "build")) as archive:
                archive.extractall(dest / "deployed")
            installed = dest / "deployed/MantisMcp"
            php_temp = dest / "php-temp"
            php_temp.mkdir()
            env = {**os.environ, "MANTISMCP_TEST_PLUGIN_ROOT": str(installed)}

            def call(method, **params):
                run = subprocess.run(
                    [env.get("PHP_BINARY", "php"), "-d", f"sys_temp_dir={php_temp}",
                     "-r", PHP_REQUEST, str(ROOT / "tests/bootstrap.php")],
                    input=json.dumps({"method": method, "params": params}), env=env,
                    capture_output=True, text=True, check=True,
                )
                return json.loads(run.stdout)

            def listed():
                catalog = call("ai_skills")["result"]["structuredContent"]["skills"]
                entries = call("skills/list")["result"]["skills"]
                by_id = {unquote(entry["uri"][len("skill://"):-len("/SKILL.md")]): entry for entry in entries}
                self.assertEqual([guide["skill"] for guide in catalog], list(by_id))
                return by_id

            original = listed()
            source = ROOT / ".agents/skills"
            self.assertEqual(set(original), {p.parent.relative_to(source).as_posix() for p in source.rglob("SKILL.md")})
            for name, entry in original.items():
                self.assertEqual(call("skills/get", uri=entry["uri"])["result"]["skill"], entry)
                guide = call("ai_skills", skill=name)["result"]["structuredContent"]
                for file in guide["files"]:
                    path = source / name / file
                    uri = "skill://" + quote(f"{name}/{file}", safe="/")
                    expected = path.read_bytes()
                    content = call("resources/read", uri=uri)["result"]["contents"][0]
                    actual = content["text"].encode() if "text" in content else base64.b64decode(content["blob"], validate=True)
                    self.assertEqual(actual, expected)
                    receipt = next(r for r in entry["resources"] if r["uri"] == uri)
                    self.assertEqual(receipt["size"], len(expected))
                    self.assertEqual(receipt["digest"], "sha256:" + hashlib.sha256(expected).hexdigest())

            folder = installed / "skills/on-demand"
            folder.mkdir()
            body = "---\nname: on-demand\ndescription: >-\n  Inspect a\n  newly installed skill.\nmetadata:\n  tags: [review, read]\n---\n\nGuide.\n"
            guide = folder / "SKILL.md"
            guide.write_bytes(body.encode())
            (folder / "sample data.bin").write_bytes(b"\x00\xff")
            new = listed()["on-demand"]
            self.assertEqual(new["frontmatter"], {
                "name": "on-demand", "description": "Inspect a newly installed skill.",
                "metadata": {"tags": ["review", "read"]},
            })
            self.assertEqual(call("skills/get", uri=new["uri"])["result"]["skill"], new)
            self.assertEqual(call("ai_skills", skill="on-demand")["result"]["structuredContent"]["text"], body)
            self.assertEqual(call("resources/read", uri=new["uri"])["result"]["contents"][0]["text"], body)
            asset = "skill://on-demand/sample%20data.bin"
            self.assertEqual(call("resources/read", uri=asset)["result"]["contents"][0]["blob"], "AP8=")
            self.assertEqual(call("ai_skills", skill="on-demand", file="sample data.bin")["result"]["structuredContent"]["blob"], "AP8=")
            visible = {r["uri"] for r in call("resources/list")["result"]["resources"]}
            self.assertTrue({new["uri"], asset}.issubset(visible))
            guide.write_bytes((body + "Changed.\n").encode())
            self.assertNotEqual(call("skills/get", uri=new["uri"])["result"]["skill"]["resources"], new["resources"])
            guide.unlink()
            self.assertEqual(listed(), original)
            self.assertEqual(call("skills/get", uri=new["uri"])["error"]["code"], -32602)
            self.assertTrue(call("ai_skills", skill="on-demand")["result"]["isError"])
