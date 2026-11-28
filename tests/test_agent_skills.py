"""Verify that attachment helpers survive distribution of individual skills."""
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]


class AgentSkillTests(unittest.TestCase):
    def test_standalone_skills_ship_the_current_project_helpers(self):
        helpers = {
            "mantis-upload-attachments": "prepare-attachment.py",
            "mantis-download-attachments": "assemble-attachment.py",
        }
        with tempfile.TemporaryDirectory() as work:
            for skill, filename in helpers.items():
                with self.subTest(skill=skill):
                    folder = Path(work) / skill
                    shutil.copytree(ROOT / ".agents" / "skills" / skill, folder, symlinks=True)
                    helper = folder / "scripts" / filename
                    self.assertEqual(helper.read_bytes(), (ROOT / "scripts" / filename).read_bytes(),
                                     f"Update the bundled {filename} from the project's scripts directory")
                    subprocess.run([sys.executable, str(helper), "--help"], cwd=work,
                                   capture_output=True, check=True)
