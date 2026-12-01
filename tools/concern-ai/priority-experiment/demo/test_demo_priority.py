import ast
import contextlib
import hashlib
import io
import json
from pathlib import Path
import shutil
import unittest
import uuid
from unittest.mock import patch

import demo_priority as demo


class DemoTests(unittest.TestCase):
    def test_output_schema_has_only_three_priorities_and_no_entered_text(self):
        for probabilities, expected in (([.8, .1, .1], "Low"), ([.1, .8, .1], "Moderate"), ([.1, .1, .8], "High")):
            result = demo.make_result(probabilities, 20, 14)
            self.assertEqual(result["predicted_priority"], expected)
            self.assertEqual(set(result["probabilities"]), {"Low", "Moderate", "High"})
            self.assertNotIn("Urgent", result["probabilities"])
            self.assertNotIn("text", result)
            self.assertTrue(result["frozen_hashes_matched"])
            self.assertFalse(result["truncated"])
            self.assertTrue(any("human validation" in value for value in result["notices"]))
            self.assertTrue(any("Urgent is outside" in value for value in result["notices"]))

    def test_token_limit_and_invalid_probabilities(self):
        self.assertFalse(demo.make_result([1, 0, 0], 256, 14)["truncated"])
        self.assertTrue(demo.make_result([1, 0, 0], 257, 14)["truncated"])
        for values in ([.5, .5], [.8, .8, .8], [float("nan"), .5, .5]):
            with self.assertRaises(ValueError):
                demo.make_result(values, 20, 14)

    def test_empty_input_never_loads_the_model(self):
        for text in ("", " \n\t"):
            with patch.object(demo, "FrozenPriorityModel", side_effect=AssertionError("No model loading")) as loader, contextlib.redirect_stderr(io.StringIO()):
                self.assertEqual(demo.main(["--text", text]), 2)
                loader.assert_not_called()

    def test_interactive_empty_input_and_exit_without_model_loading(self):
        with patch("builtins.input", side_effect=["", "/quit"]), patch.object(demo, "FrozenPriorityModel") as loader, contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(demo.main([]), 0)
            loader.assert_not_called()

    def test_single_command_outputs_only_result_not_concern_text(self):
        result = demo.make_result([.1, .8, .1], 15, 14)
        result["device"] = "fixture"
        output = io.StringIO()
        with patch.object(demo, "FrozenPriorityModel") as loader, contextlib.redirect_stdout(output):
            loader.return_value.predict.return_value = result
            self.assertEqual(demo.main(["--text", "fictional mechanics fixture", "--json"]), 0)
        self.assertEqual(json.loads(output.getvalue())["predicted_priority"], "Moderate")
        self.assertNotIn("fictional mechanics fixture", output.getvalue())

    def test_reference_and_model_file_tampering_are_refused(self):
        fixtures = (demo.WORKSPACE / ".tmp/priority-demo-tests").resolve()
        root = fixtures / uuid.uuid4().hex
        model = root / ".tmp/priority-model-experiment/baseline/best-checkpoint/adapter_model.safetensors"
        model.parent.mkdir(parents=True)
        try:
            model.write_bytes(b"small synthetic integrity fixture, not a real checkpoint")
            digest = hashlib.sha256(model.read_bytes()).hexdigest()
            reference = {"baseline_id": "stanford-baseline-epoch-2", "model_id": "FacebookAI/xlm-roberta-base",
                "revision": "e73636d4f797dec63c3081bb6ed5c7b0bb3f2089", "max_length": 256,
                "label_mapping": {"0": "Low", "1": "Moderate", "2": "High"},
                "checkpoint_directory": ".tmp/priority-model-experiment/baseline/best-checkpoint",
                "pretrained_directory": ".tmp/priority-model-experiment/pretrained",
                "files": [{"path": model.relative_to(root).as_posix(), "bytes": model.stat().st_size, "sha256": digest}]}
            path = root / "reference.json"
            path.write_text(json.dumps(reference), encoding="utf-8")
            expected = demo.file_sha256(path)
            with patch.object(demo, "ADAPTER_SHA", digest):
                demo.verify_reference(path, root, expected)
                model.write_bytes(b"changed fixture")
                with self.assertRaises(demo.IntegrityError):
                    demo.verify_reference(path, root, expected)
            path.write_text("{}", encoding="utf-8")
            with self.assertRaises(demo.IntegrityError):
                demo.verify_reference(path, root, expected)
        finally:
            resolved = root.resolve()
            self.assertTrue(resolved.is_relative_to(fixtures) and resolved != fixtures and not root.is_symlink())
            shutil.rmtree(resolved)

    def test_no_application_database_or_training_dependency(self):
        tree = ast.parse(Path(demo.__file__).read_text(encoding="utf-8"))
        imports = set()
        for node in ast.walk(tree):
            if isinstance(node, ast.Import):
                imports.update(item.name.split(".")[0] for item in node.names)
            elif isinstance(node, ast.ImportFrom):
                imports.add((node.module or "").split(".")[0])
        self.assertFalse(imports & {"sqlite3", "pymysql", "mysql", "MySQLdb", "dotenv", "app", "train_priority", "validate"})
        self.assertFalse(any(isinstance(node, ast.Attribute) and node.attr in {"backward", "save_pretrained", "train"} for node in ast.walk(tree)))


if __name__ == "__main__":
    unittest.main()
