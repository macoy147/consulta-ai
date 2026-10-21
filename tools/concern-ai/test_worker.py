import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

import worker
from download_models import digest, verified


class InputTests(unittest.TestCase):
    def read(self, value):
        return worker.read_input(io.BytesIO(json.dumps(value).encode()))

    def test_accepts_unicode_and_boundaries(self):
        value = {"title": "é" * 180, "description": "ñ" * 5000}
        self.assertEqual(self.read(value), value)

    def test_title_can_be_blank_but_description_cannot(self):
        self.assertEqual(self.read({"title": "", "description": "Question"})["title"], "")
        with self.assertRaises(worker.InvalidInput):
            self.read({"title": "Question", "description": " \n\t"})

    def test_rejects_oversized_strings(self):
        for value in ({"title": "x" * 181, "description": "ok"}, {"title": "ok", "description": "x" * 5001}):
            with self.subTest(value=len(value["description"])):
                with self.assertRaises(worker.InvalidInput):
                    self.read(value)

    def test_rejects_wrong_fields_and_types(self):
        for value in ([], None, {"title": "x"}, {"title": "x", "description": "x", "engine": "fake"}, {"title": 42, "description": "x"}, {"title": "x", "description": False}):
            with self.subTest(value=value):
                with self.assertRaises(worker.InvalidInput):
                    self.read(value)

    def test_rejects_duplicate_keys(self):
        with self.assertRaises(worker.InvalidInput):
            worker.read_input(io.BytesIO(b'{"title":"a","description":"b","title":"c"}'))

    def test_rejects_invalid_encoding_and_control_characters(self):
        for raw in (b'\xff', b'{"title":"x","description":"\\ud800"}', b'{"title":"x","description":"\\u0000"}'):
            with self.assertRaises(worker.InvalidInput):
                worker.read_input(io.BytesIO(raw))

    def test_rejects_oversized_wire_payload(self):
        with self.assertRaises(worker.InvalidInput):
            worker.read_input(io.BytesIO(b" " * (worker.MAX_INPUT_BYTES + 1)))

    def test_stops_reading_at_wire_bound(self):
        source = io.BytesIO(b" " * (worker.MAX_INPUT_BYTES * 10))
        with self.assertRaises(worker.InvalidInput):
            worker.read_input(source)
        self.assertEqual(source.tell(), worker.MAX_INPUT_BYTES + 1)

    def test_command_failure_does_not_disclose_input_or_model_path(self):
        marker = "fictional-private-marker"
        result = subprocess.run([sys.executable, str(Path(worker.__file__).resolve()), "--model-directory", marker],
            input=json.dumps({"title": marker, "description": "x" * 5001}), text=True, capture_output=True, timeout=10)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(result.stdout, "")
        self.assertEqual(json.loads(result.stderr), {"error": "invalid_input"})
        self.assertNotIn(marker, result.stderr)

    def test_offline_configuration_overrides_inherited_download_settings(self):
        with patch.dict(os.environ, {"HF_HUB_OFFLINE": "0", "TRANSFORMERS_OFFLINE": "0"}):
            worker.configure_offline(2)
            for key in ("HF_HUB_OFFLINE", "TRANSFORMERS_OFFLINE", "HF_HUB_DISABLE_TELEMETRY", "HF_HUB_DISABLE_IMPLICIT_TOKEN"):
                self.assertEqual(os.environ[key], "1")


class ProbabilityTests(unittest.TestCase):
    def test_probabilities_are_finite_and_normalized(self):
        result = worker.probabilities([0.1, 0.2, 0.7], worker.SENTIMENTS)
        self.assertAlmostEqual(sum(result.values()), 1)
        self.assertEqual(max(result, key=result.get), "positive")

    def test_rejects_non_finite_out_of_range_and_zero_scores(self):
        for values in ([float("nan")], [float("inf")], [-0.1], [1.1], [0.0], []):
            with self.assertRaises(ValueError):
                worker.probabilities(values, ["label"])


class ProfileTests(unittest.TestCase):
    def test_routing_profile_preserves_existing_hypotheses(self):
        self.assertEqual(worker.PROFILES["routing-v1"], {
            "subject_consultation": "help with a course assignment or lesson",
            "academic_advising": "choosing courses and planning graduation",
            "policy_exception": "requesting an exception to school policy",
            "student_welfare": "personal welfare or emotional support",
            "general_consultation": "general campus information",
        })

    def test_semantic_profile_has_exact_eight_labels_separate_from_routing_codes(self):
        self.assertEqual(list(worker.PROFILES["semantic-v1"]),
                         ["academic", "attendance", "behavioral", "advising", "performance", "welfare", "referral", "other"])
        self.assertFalse(set(worker.CATEGORIES) & set(worker.SEMANTIC_CATEGORIES))
        self.assertEqual(len(set(worker.SEMANTIC_CATEGORIES.values())), 8)

    def test_invalid_profile_is_rejected_before_model_import(self):
        with self.assertRaises(worker.InvalidInput):
            worker.analyze({"title": "", "description": "Fictional text"}, Path("."), {}, profile="latest")

    def test_cli_defaults_to_routing_and_passes_explicit_semantic_profile(self):
        for arguments, expected in (([], "routing-v1"), (["--profile", "semantic-v1"], "semantic-v1")):
            with self.subTest(profile=expected):
                with patch.object(sys, "argv", ["worker.py", "--model-directory", "fixture", *arguments]), \
                     patch.object(worker, "read_input", return_value={"title": "", "description": "Fictional text"}), \
                     patch.object(worker, "verify_models", return_value=(Path("fixture"), {})), \
                     patch.object(worker, "analyze", return_value={"profile": expected}) as analyze, \
                     patch.object(sys, "stdout", new_callable=io.StringIO) as output:
                    self.assertEqual(worker.main(), 0)
                    self.assertEqual(analyze.call_args.args[-1], expected)
                    self.assertEqual(json.loads(output.getvalue()), {"profile": expected})


class ModelTests(unittest.TestCase):
    def setUp(self):
        configured = os.environ.get("CONCERN_TEST_TMP")
        scratch = Path(configured).resolve() if configured else Path(__file__).resolve().parents[2] / "storage" / "ai" / "concern" / "test-tmp"
        scratch.mkdir(parents=True, exist_ok=True)
        self.temporary = tempfile.TemporaryDirectory(dir=scratch)
        self.root = Path(self.temporary.name)
        self.assertTrue(self.root.resolve().is_relative_to(scratch.resolve()))
        self.specs = {}
        self.manifest = {"schema_version": 1, "models": {}}
        for kind in ("classification", "sentiment"):
            directory = self.root / kind
            directory.mkdir()
            (directory / "model.safetensors").write_bytes(b"test tensor fixture")
            (directory / "config.json").write_text('{"fixture":true}')
            files = {name: {"sha256": digest(directory / name), "size": (directory / name).stat().st_size} for name in ("config.json", "model.safetensors")}
            upstream = {name: (meta["size"], "sha256", meta["sha256"]) for name, meta in files.items()}
            self.specs[kind] = {"id": "fixture/" + kind, "revision": "a" * 40, "files": upstream}
            self.manifest["models"][kind] = {"id": "fixture/" + kind, "revision": "a" * 40, "files": files}
        self.specs["sentiment"]["files"]["pytorch_model.bin"] = (1, "sha256", "b" * 64)
        self.manifest["models"]["sentiment"]["conversion"] = {"source_file": "pytorch_model.bin", "source_sha256": "b" * 64, "source_size": 1, "method": "torch.load(weights_only=True) -> safetensors"}
        self.spec_patch = patch.object(worker, "MODELS", self.specs)
        self.files_patch = patch.object(worker, "runtime_files", lambda kind: {"config.json", "model.safetensors"})
        meta = self.manifest["models"]["sentiment"]["files"]["model.safetensors"]
        self.convert_patch = patch.object(worker, "CONVERTED_SENTIMENT", (meta["size"], meta["sha256"]))
        self.spec_patch.start()
        self.files_patch.start()
        self.convert_patch.start()
        self.write_manifest()

    def tearDown(self):
        self.convert_patch.stop()
        self.files_patch.stop()
        self.spec_patch.stop()
        self.temporary.cleanup()

    def write_manifest(self):
        (self.root / "manifest.json").write_text(json.dumps(self.manifest), encoding="utf-8")

    def test_accepts_complete_checked_manifest(self):
        root, identities = worker.verify_models(self.root)
        self.assertEqual(root, self.root)
        self.assertEqual(identities["classification"]["revision"], "a" * 40)

    def test_rejects_missing_or_changed_model_file(self):
        (self.root / "classification" / "model.safetensors").write_bytes(b"changed")
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_rejects_new_model_revision(self):
        self.manifest["models"]["classification"]["revision"] = "d" * 40
        self.write_manifest()
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_rejects_manifest_path_traversal(self):
        self.manifest["models"]["classification"]["files"]["../outside"] = {"sha256": "0" * 64, "size": 1}
        self.write_manifest()
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_rejects_extra_code_or_bin_file(self):
        (self.root / "sentiment" / "pytorch_model.bin").write_bytes(b"bad")
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_rejects_missing_conversion_provenance(self):
        del self.manifest["models"]["sentiment"]["conversion"]
        self.write_manifest()
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_rejects_file_and_manifest_modified_together(self):
        target = self.root / "classification" / "model.safetensors"
        target.write_bytes(b"replacement")
        self.manifest["models"]["classification"]["files"]["model.safetensors"] = {"sha256": digest(target), "size": target.stat().st_size}
        self.write_manifest()
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_rejects_modified_converted_weights_even_with_manifest_update(self):
        target = self.root / "sentiment" / "model.safetensors"
        target.write_bytes(b"another safe tensor")
        meta = {"sha256": digest(target), "size": target.stat().st_size}
        self.manifest["models"]["sentiment"]["files"]["model.safetensors"] = meta
        # Converted weights have no safetensors file in the original upstream repo.
        del self.specs["sentiment"]["files"]["model.safetensors"]
        self.write_manifest()
        with self.assertRaises(worker.InvalidModel):
            worker.verify_models(self.root)

    def test_public_source_checksum_includes_git_object_header(self):
        target = self.root / "source.txt"
        target.write_bytes(b"test\n")
        self.assertTrue(verified(target, (5, "git", "9daeafb9864cf43055ae93beb0afd6c7d144bfa4")))
        self.assertFalse(verified(target, (5, "git", "0" * 40)))


class TokenTests(unittest.TestCase):
    def test_pair_truncation_is_explicit_and_bounded(self):
        calls = []
        def tokenizer(texts, **kwargs):
            calls.append(kwargs)
            return {"input_ids": [[1] * 513]}
        _, truncated = worker.encoded_batch(tokenizer, ["fictional text"], ["hypothesis"])
        self.assertTrue(truncated)
        self.assertEqual(calls[1]["truncation"], "only_first")
        self.assertEqual(calls[1]["max_length"], 512)

    def test_short_text_is_not_reported_as_truncated(self):
        _, truncated = worker.encoded_batch(lambda texts, **kwargs: {"input_ids": [[1] * 10]}, ["short"])
        self.assertFalse(truncated)


if __name__ == "__main__":
    unittest.main()
