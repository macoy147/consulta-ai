"""Input/segmentation/CLI boundary tests; no model weights or Torch required."""
import contextlib
import io
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from PIL import Image, ImageDraw

import worker


class WorkerTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.root = Path(self.tmp.name)

    def tearDown(self):
        self.tmp.cleanup()

    def test_missing_model_fails_without_loading_image_or_network(self):
        with self.assertRaisesRegex(worker.WorkerError, "local TrOCR"):
            worker.validate_model(self.root)

    def test_wrong_manifest_is_rejected(self):
        (self.root / "consulta-model.json").write_text(json.dumps({"model": worker.MODEL, "revision": "main"}))
        with self.assertRaises(worker.WorkerError):
            worker.validate_model(self.root)

    def test_model_manifest_detects_changed_or_missing_runtime_files(self):
        files = {}
        for name in worker.REQUIRED_FILES:
            value = name.encode('ascii')
            (self.root / name).write_bytes(value)
            files[name] = {'bytes': len(value), 'sha256': hashlib.sha256(value).hexdigest()}
        (self.root / 'consulta-model.json').write_text(json.dumps({'model': worker.MODEL, 'revision': worker.REVISION, 'files': files}))
        self.assertEqual(worker.validate_model(self.root)['revision'], worker.REVISION)
        (self.root / 'model.safetensors').write_bytes(b'x' * files['model.safetensors']['bytes'])
        with self.assertRaises(worker.WorkerError):
            worker.validate_model(self.root)
        (self.root / 'model.safetensors').unlink()
        with self.assertRaises(worker.WorkerError):
            worker.validate_model(self.root)

    def test_generation_must_reach_end_after_decoder_start(self):
        worker.ensure_complete_generation([[2, 15, 20, 2, 1], [2, 17, 2, 1, 1]], 2)
        worker.ensure_complete_generation([[2, 15, 3]], [2, 3])
        with self.assertRaisesRegex(worker.WorkerError, 'recognition limit'):
            worker.ensure_complete_generation([[2, 15, 20], [2, 18, 2]], 2)

    def test_blank_and_rules_only_are_not_hallucinated(self):
        image = Image.new("RGB", (600, 200), "white")
        for add_rule in (False, True):
            if add_rule:
                ImageDraw.Draw(image).line((0, 100, 599, 100), fill="black", width=2)
            with self.assertRaisesRegex(worker.WorkerError, "No readable"):
                worker.segment(image)

    def test_rows_and_separate_table_cells_keep_reading_order(self):
        image = Image.new("RGB", (600, 180), "white")
        draw = ImageDraw.Draw(image)
        for rectangle in ((10, 10, 120, 30), (10, 80, 70, 100), (220, 80, 270, 100)):
            draw.rectangle(rectangle, fill="black")
        regions = worker.segment(image)
        self.assertEqual(len(regions), 3)
        self.assertEqual([r["row"] for r in regions], [0, 1, 1])
        self.assertLess(regions[1]["bbox"][0], regions[2]["bbox"][0])
        for region in regions:
            x, y, width, height = region["bbox"]
            self.assertGreaterEqual(x, 0)
            self.assertLessEqual(x + width, image.width)
            self.assertLessEqual(y + height, image.height)

    def test_region_limit_rejects_excessive_work(self):
        image = Image.new("RGB", (500, 1100), "white")
        draw = ImageDraw.Draw(image)
        for row in range(121):
            draw.rectangle((4, row * 9, 20, row * 9 + 5), fill="black")
        with self.assertRaisesRegex(worker.WorkerError, "too many"):
            worker.segment(image)

    def test_wide_text_splits_at_word_gaps_without_reordering_rows(self):
        image = Image.new('RGB', (640, 80), 'white')
        draw = ImageDraw.Draw(image)
        for left in range(10, 570, 70):
            for glyph in range(left, left + 56, 7):
                draw.rectangle((glyph, 10, glyph + 3, 29), fill='black')
        regions = worker.segment(image)
        self.assertGreater(len(regions), 1)
        self.assertEqual({r['row'] for r in regions}, {0})
        self.assertEqual([r['bbox'][0] for r in regions], sorted(r['bbox'][0] for r in regions))
        self.assertTrue(all(r['bbox'][2] < 300 for r in regions))

    def test_explicit_boxes_are_bounded_and_typed(self):
        image = Image.new("RGB", (100, 100), "white")
        path = self.root / "boxes.json"
        for invalid in ([], [[-1, 0, 10, 10]], [[0, 0, 101, 10]], [[True, 0, 10, 10]], [[0, 0, 10]], [[0, 0, 10, 4]]):
            path.write_text(json.dumps(invalid))
            with self.assertRaises(worker.WorkerError):
                worker.supplied_regions(path, image)
        path.write_text("[[0,0,100,100]]")
        self.assertEqual(worker.supplied_regions(path, image)[0]["bbox"], [0, 0, 100, 100])

    def test_image_format_is_checked_from_bytes(self):
        path = self.root / "fake.png"
        path.write_text("not an image")
        with self.assertRaises(worker.WorkerError):
            worker.load_image(path)
        Image.new("RGB", (100, 100)).save(path, format="BMP")
        with self.assertRaises(worker.WorkerError):
            worker.load_image(path)

    def test_animated_image_rejected(self):
        path = self.root / "animated.png"
        Image.new("RGB", (100, 100), "red").save(path, save_all=True, append_images=[Image.new("RGB", (100, 100), "blue")])
        with self.assertRaises(worker.WorkerError):
            worker.load_image(path)

    def test_pixel_and_file_limits(self):
        path = self.root / "large.png"
        Image.new("RGB", (6000, 4001), "white").save(path)
        with self.assertRaises(worker.WorkerError):
            worker.load_image(path)
        with path.open("wb") as output:
            output.truncate(worker.MAX_BYTES + 1)
        with self.assertRaises(worker.WorkerError):
            worker.load_image(path)

    def test_safe_json_contract_does_not_echo_private_path_or_trace(self):
        output = io.StringIO()
        with contextlib.redirect_stdout(output):
            status = worker.main(["--image", "private-person.png", "--model-dir", str(self.root)])
        self.assertEqual(status, 2)
        self.assertEqual(json.loads(output.getvalue())["error"]["code"], "model_unavailable")
        self.assertNotIn("private-person", output.getvalue())
        self.assertNotIn("Traceback", output.getvalue())

    def test_cli_rejects_missing_or_unbounded_threads(self):
        for args in ([], ["--image", "x", "--model-dir", "x", "--threads", "50"]):
            output = io.StringIO()
            with contextlib.redirect_stdout(output):
                self.assertEqual(worker.main(args), 2)
            self.assertEqual(json.loads(output.getvalue())["error"]["code"], "invalid_arguments")


if __name__ == "__main__":
    unittest.main()
