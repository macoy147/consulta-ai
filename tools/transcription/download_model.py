"""Explicit setup for fixed public weights. Runtime inference never downloads."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import sys
from urllib.request import Request, urlopen
import uuid

from worker import MODEL, REVISION, REQUIRED_FILES, WorkerError, validate_model

ROOT = Path(__file__).resolve().parent
APP_ROOT = ROOT.parents[1]
BUNDLED_MANIFEST = ROOT / "model-manifest.json"


class SetupError(Exception):
    pass


def load_manifest(path=None):
    path = path or BUNDLED_MANIFEST
    try:
        if path.stat().st_size > 20000:
            raise ValueError()
        result = json.loads(path.read_text(encoding="utf-8"))
        if not isinstance(result, dict) or result.get("model_id") != MODEL or result.get("revision") != REVISION:
            raise ValueError()
        files = result.get("files")
        if not isinstance(files, list) or len(files) != len(REQUIRED_FILES):
            raise ValueError()
        names, total = [], 0
        for item in files:
            if not isinstance(item, dict) or item.get("name") not in REQUIRED_FILES or item["name"] in names:
                raise ValueError()
            if type(item.get("bytes")) is not int or not 0 < item["bytes"] <= 400_000_000:
                raise ValueError()
            if not isinstance(item.get("sha256"), str) or not re.fullmatch(r"[a-f0-9]{64}", item["sha256"]):
                raise ValueError()
            names.append(item["name"])
            total += item["bytes"]
        if set(names) != set(REQUIRED_FILES) or total > 400_000_000:
            raise ValueError()
        return result
    except (OSError, ValueError, TypeError, KeyError):
        raise SetupError("The bundled model manifest is invalid.") from None


def matches(path, entry):
    try:
        if not path.is_file() or path.stat().st_size != entry["bytes"]:
            return False
        with path.open("rb") as source:
            return hashlib.file_digest(source, "sha256").hexdigest() == entry["sha256"]
    except OSError:
        return False


def bounded_child(directory, name):
    target = directory / name
    if not target.resolve().is_relative_to(directory.resolve()):
        raise SetupError("A model destination resolves outside the selected directory.")
    return target


def fetch_file(directory, entry, opener=urlopen):
    """Verify downloaded bytes before atomically replacing one named model file."""
    target = bounded_child(directory, entry["name"])
    if matches(target, entry):
        return False
    temporary = bounded_child(directory, "." + entry["name"] + "." + uuid.uuid4().hex + ".partial")
    url = "https://huggingface.co/" + MODEL + "/resolve/" + REVISION + "/" + entry["name"]
    request = Request(url, headers={"User-Agent": "ConsultaAI-local-model-setup", "Accept-Encoding": "identity"})
    try:
        digest, size = hashlib.sha256(), 0
        with opener(request, timeout=60) as response, temporary.open("xb") as out:
            if not response.geturl().startswith("https://"):
                raise SetupError("The model source did not use HTTPS.")
            while True:
                block = response.read(min(1024 * 1024, entry["bytes"] - size + 1))
                if not block:
                    break
                size += len(block)
                if size > entry["bytes"]:
                    raise SetupError("A downloaded model file exceeded its pinned size.")
                digest.update(block)
                out.write(block)
        if size != entry["bytes"] or digest.hexdigest() != entry["sha256"]:
            raise SetupError("A downloaded model file did not match its pinned hash and size.")
        # Recheck the destination before replacement in case a local link changed.
        bounded_child(directory, entry["name"])
        temporary.replace(target)
        return True
    except SetupError:
        raise
    except Exception:
        raise SetupError("The model file could not be downloaded or written. Retry explicit setup.") from None
    finally:
        # Remove only this invocation's named partial file, never a directory tree.
        if temporary.exists():
            bounded_child(directory, temporary.name).unlink()


def prepare(directory, manifest_path, check_only=False, opener=urlopen):
    manifest = load_manifest()
    if check_only:
        try:
            validate_model(directory, BUNDLED_MANIFEST)
        except WorkerError:
            raise SetupError("The local files do not match the pinned model manifest.") from None
        return {"ok": True, "model_id": MODEL, "revision": REVISION, "files": len(manifest["files"]),
                "bytes": sum(item["bytes"] for item in manifest["files"]), "downloaded": 0, "check_only": True}
    directory.mkdir(parents=True, exist_ok=True)
    downloaded = sum(fetch_file(directory, item, opener) for item in manifest["files"])
    temp_manifest = None
    try:
        validate_model(directory, BUNDLED_MANIFEST)
        manifest_path.parent.mkdir(parents=True, exist_ok=True)
        temp_manifest = manifest_path.with_name(manifest_path.name + "." + uuid.uuid4().hex + ".partial")
        temp_manifest.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
        temp_manifest.replace(manifest_path)
    except (OSError, WorkerError):
        raise SetupError("The verified runtime model manifest could not be prepared.") from None
    finally:
        if temp_manifest is not None and temp_manifest.exists():
            if temp_manifest.resolve().parent != manifest_path.resolve().parent:
                raise SetupError("The temporary manifest resolves outside the selected directory.")
            temp_manifest.unlink()
    return {"ok": True, "model_id": MODEL, "revision": REVISION, "files": len(manifest["files"]),
            "bytes": sum(item["bytes"] for item in manifest["files"]), "downloaded": downloaded, "check_only": False}


def main(argv=None):
    parser = argparse.ArgumentParser(description="Prepare fixed public Whisper files, or verify an existing local copy without network access.")
    parser.add_argument("--model-dir", type=Path, default=APP_ROOT / "storage/ai/transcription/model")
    parser.add_argument("--manifest", type=Path, default=APP_ROOT / "storage/ai/transcription/model-manifest.json")
    parser.add_argument("--check", action="store_true", help="Check existing bytes against the bundled manifest; do not download or write anything.")
    args = parser.parse_args(argv)
    try:
        print(json.dumps(prepare(args.model_dir.resolve(), args.manifest.resolve(), args.check)), flush=True)
        return 0
    except SetupError as error:
        print(json.dumps({"ok": False, "error": str(error)}), flush=True)
        return 2
    except OSError:
        print(json.dumps({"ok": False, "error": "The model destination is unavailable."}), flush=True)
        return 2


if __name__ == "__main__":
    sys.exit(main())
