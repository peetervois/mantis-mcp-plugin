"""Check the local-file -> MCP payload contract without network access."""

import base64
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location("prepare_attachment", ROOT / "scripts/prepare-attachment.py")
PREPARE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(PREPARE)
SAMPLE_PNG = ROOT / "tests/fixtures/attachment.png"


class PrepareAttachmentTests(unittest.TestCase):
    def test_manifest_hashes_large_original_without_an_independent_total_size_cap(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "large.bin"
            with source.open("wb") as stream:
                stream.truncate(6 * 1024 * 1024 + 7)
            result = PREPARE.manifest(source, 123, note_id=456)
            self.assertEqual(result["size"], source.stat().st_size)
            self.assertEqual(result["sha256"], hashlib.sha256(source.read_bytes()).hexdigest())
            self.assertNotIn("content_base64", result)
            self.assertEqual(result["note_id"], 456)
            with self.assertRaises(ValueError):
                PREPARE.manifest(source, 123, max_bytes=524288)

    def test_chunk_payloads_are_bounded_exact_and_resumable_at_any_valid_offset(self):
        upload_id = "a" * 64
        result = PREPARE.chunk(SAMPLE_PNG, upload_id, offset=13, length=1024)
        self.assertEqual(base64.b64decode(result["content_base64"]), SAMPLE_PNG.read_bytes()[13:1037])
        self.assertEqual(result["sha256"], hashlib.sha256(SAMPLE_PNG.read_bytes()[13:1037]).hexdigest())
        for args in ((None, 0, 10), ("../bad", 0, 10), (upload_id, -1, 10), (upload_id, 0, 262145),
                     (upload_id, SAMPLE_PNG.stat().st_size, 10)):
            with self.subTest(args=args), self.assertRaises(ValueError):
                PREPARE.chunk(SAMPLE_PNG, args[0], args[1], args[2])

    @unittest.skipUnless(os.environ.get("MANTISBT_SOURCE"), "Set MANTISBT_SOURCE for streaming PHP contract")
    def test_chunk_helper_streams_a_real_file_through_native_mcp_and_exact_download(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "chunked.bin"
            source.write_bytes(bytes(range(256)) * 8193)
            manifest = PREPARE.manifest(source, 94)
            process = subprocess.Popen(
                [os.environ.get("PHP_BINARY", "php"), "-d", "sys_temp_dir=" + folder,
                 str(ROOT / "tests/import-chunk-upload-fixture.php")],
                stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True,
            )
            def exchange(payload):
                process.stdin.write(json.dumps(payload) + "\n")
                process.stdin.flush()
                line = process.stdout.readline()
                if not line:
                    raise AssertionError("PHP streaming fixture failed: " + process.stderr.read())
                return json.loads(line)
            try:
                state = exchange(manifest)
                offset = 0
                while offset < manifest["size"]:
                    payload = PREPARE.chunk(source, state["upload_id"], offset, state["max_chunk_bytes"])
                    state = exchange(payload)
                    if offset == 0:
                        self.assertEqual(exchange(payload)["next_offset"], state["next_offset"])
                    offset = state["next_offset"]
                receipt = exchange({"finish": True})
                self.assertTrue(receipt["round_trip_verified"])
                self.assertEqual(receipt["size"], manifest["size"])
                self.assertEqual(receipt["sha256"], manifest["sha256"])
                process.stdin.close()
                self.assertEqual(process.wait(timeout=30), 0, process.stderr.read())
            finally:
                if process.poll() is None:
                    process.kill()
                    process.wait()
                for stream in (process.stdin, process.stdout, process.stderr):
                    stream.close()

    def test_original_png_and_hash_are_preserved(self):
        result = PREPARE.prepare(SAMPLE_PNG, 123)
        self.assertEqual(result["issue_id"], 123)
        self.assertEqual(result["filename"], SAMPLE_PNG.name)
        self.assertEqual(result["mime_type"], "image/png")
        self.assertEqual(base64.b64decode(result["content_base64"]), SAMPLE_PNG.read_bytes())
        self.assertEqual(result["sha256"], hashlib.sha256(SAMPLE_PNG.read_bytes()).hexdigest())

    def test_existing_note_target_is_explicit_and_positive(self):
        result = PREPARE.prepare(SAMPLE_PNG, 123, note_id=456)
        self.assertEqual(result["note_id"], 456)
        self.assertEqual(base64.b64decode(result["content_base64"]), SAMPLE_PNG.read_bytes())
        for value in (0, -1, True, "456"):
            with self.subTest(value=value), self.assertRaises(ValueError):
                PREPARE.prepare(SAMPLE_PNG, 123, note_id=value)

    def test_unicode_filename_and_all_binary_values(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "Näide-测试.bin"
            source.write_bytes(bytes(range(256)) * 10)
            payload = PREPARE.prepare(source, 123)
            self.assertEqual(payload["filename"], source.name)
            self.assertEqual(base64.b64decode(payload["content_base64"]), source.read_bytes())

    def test_rejects_empty_oversized_and_unsafe_files(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "file.bin"
            for data in (b"", b"x" * 1025):
                source.write_bytes(data)
                with self.assertRaises(ValueError):
                    PREPARE.prepare(source, 123, max_bytes=1024)
            source = Path(folder) / "bad:name.bin"
            source.write_bytes(b"test")
            with self.assertRaises(ValueError):
                PREPARE.prepare(source, 123)

    def test_rejects_invalid_issue_mime_and_limit(self):
        for kwargs in (dict(issue_id=0), dict(issue_id=True), dict(issue_id=123, mime_type="image/png\nBad"),
                       dict(issue_id=123, max_bytes=0), dict(issue_id=123, max_bytes=True)):
            with self.subTest(kwargs=kwargs), self.assertRaises(ValueError):
                PREPARE.prepare(SAMPLE_PNG, **kwargs)

    def test_private_output_refuses_overwrite(self):
        with tempfile.TemporaryDirectory() as folder:
            target = Path(folder) / "upload.json"
            payload = PREPARE.prepare(SAMPLE_PNG, 123)
            PREPARE.save(payload, target)
            self.assertEqual(json.loads(target.read_text()), payload)
            self.assertEqual(target.stat().st_mode & 0o777, 0o600)
            with self.assertRaises(FileExistsError):
                PREPARE.save(payload, target)

    @unittest.skipUnless(os.environ.get("MANTISBT_SOURCE"), "Set MANTISBT_SOURCE for the PHP MCP contract test")
    def test_prepared_payload_uploads_through_actual_native_php_storage(self):
        with tempfile.TemporaryDirectory() as folder:
            completed = subprocess.run(
                [os.environ.get("PHP_BINARY", "php"), "-d", "sys_temp_dir=" + folder,
                 str(ROOT / "tests/import-upload-fixture.php")],
                input=json.dumps(PREPARE.prepare(SAMPLE_PNG, 94)), text=True, capture_output=True, check=True,
            )
        receipt = json.loads(completed.stdout)
        self.assertEqual(receipt["sha256"], hashlib.sha256(SAMPLE_PNG.read_bytes()).hexdigest())
        self.assertEqual(receipt["size"], SAMPLE_PNG.stat().st_size)
        self.assertEqual(receipt["mime_type"], "image/png")

    @unittest.skipUnless(os.environ.get("MANTISBT_SOURCE"), "Set MANTISBT_SOURCE for PHP file round trips")
    def test_real_zip_text_and_binary_files_round_trip_through_native_storage(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            text = root / "trace.LOG"
            text.write_text("Example application log\nEvent completed.\n", encoding="utf-8")
            archive = root / "report.zip"
            with zipfile.ZipFile(archive, "w", compression=zipfile.ZIP_DEFLATED) as zipped:
                zipped.writestr("report.txt", "Archive fixture with original UTF-8 text: Näide\n")
            binary = root / "data.bin"
            binary.write_bytes(bytes(range(256)) * 17)
            for source in (text, archive, binary):
                with self.subTest(source=source.name):
                    completed = subprocess.run(
                        [os.environ.get("PHP_BINARY", "php"), "-d", "sys_temp_dir=" + folder,
                         str(ROOT / "tests/import-upload-fixture.php")],
                        input=json.dumps(PREPARE.prepare(source, 94)), text=True, capture_output=True, check=True,
                    )
                    receipt = json.loads(completed.stdout)
                    self.assertEqual(receipt["filename"], source.name)
                    self.assertEqual(receipt["size"], source.stat().st_size)
                    self.assertEqual(receipt["sha256"], hashlib.sha256(source.read_bytes()).hexdigest())


if __name__ == "__main__":
    unittest.main()
