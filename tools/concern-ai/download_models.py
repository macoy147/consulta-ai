"""Explicit setup downloads; inference never invokes this program."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
from pathlib import Path
import urllib.request

from model_spec import CONVERTED_SENTIMENT, MODELS, runtime_files


def digest(path, algorithm="sha256"):
    hasher = hashlib.sha1() if algorithm == "git" else hashlib.sha256()
    if algorithm == "git":
        hasher.update(f"blob {path.stat().st_size}\0".encode())
    with path.open("rb") as stream:
        while chunk := stream.read(1024 * 1024):
            hasher.update(chunk)
    return hasher.hexdigest()


def verified(path, expected):
    size, algorithm, checksum = expected
    return path.is_file() and not path.is_symlink() and path.stat().st_size == size and digest(path, algorithm) == checksum


def fetch(root, kind, name, spec):
    folder = root / ("setup-sources" if name == "pytorch_model.bin" else kind)
    folder.mkdir(parents=True, exist_ok=True)
    destination = folder / name
    expected = spec["files"][name]
    if not verified(destination, expected):
        partial = destination.with_name(destination.name + ".partial")
        url = f"https://huggingface.co/{spec['id']}/resolve/{spec['revision']}/{name}"
        with urllib.request.urlopen(url, timeout=120) as response, partial.open("wb") as output:
            downloaded = 0
            while chunk := response.read(1024 * 1024):
                output.write(chunk)
                downloaded += len(chunk)
                if downloaded > expected[0]:
                    raise ValueError("Unexpected model file size.")
        if not verified(partial, expected):
            raise ValueError("Public model checksum mismatch.")
        partial.replace(destination)
    print(json.dumps({"model": kind, "file": name, "bytes": destination.stat().st_size}), flush=True)


def convert_sentiment(root):
    import torch
    from safetensors.torch import save_file
    from packaging.version import Version

    if Version(torch.__version__.split("+")[0]) < Version("2.6"):
        raise ValueError("A current restricted weights loader is required.")
    source = root / "setup-sources" / "pytorch_model.bin"
    expected = MODELS["sentiment"]["files"]["pytorch_model.bin"]
    if not verified(source, expected):
        raise ValueError("Public model checksum mismatch.")
    # The pinned upstream checkpoint is restricted to tensors and primitive data.
    # Never disable weights_only or add custom pickle globals to this operation.
    state = torch.load(source, map_location="cpu", weights_only=True)
    if not isinstance(state, dict) or not state or any(not isinstance(key, str) or not isinstance(value, torch.Tensor) for key, value in state.items()):
        raise ValueError("Unexpected public model state.")
    destination = root / "sentiment" / "model.safetensors"
    temporary = destination.with_name("model.safetensors.partial")
    save_file({key: value.contiguous() for key, value in state.items()}, temporary, metadata={"format": "pt"})
    if temporary.stat().st_size != CONVERTED_SENTIMENT[0] or digest(temporary) != CONVERTED_SENTIMENT[1]:
        raise ValueError("Conversion differs from the verified runtime artifact.")
    temporary.replace(destination)
    return {"source_file": "pytorch_model.bin", "source_sha256": expected[2], "source_size": expected[0],
            "method": "torch.load(weights_only=True) -> safetensors", "torch_version": torch.__version__}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--model-directory", required=True)
    args = parser.parse_args()
    root = Path(args.model_directory).resolve()
    root.mkdir(parents=True, exist_ok=True)
    with ThreadPoolExecutor(max_workers=2) as pool:
        futures = [pool.submit(fetch, root, kind, name, spec) for kind, spec in MODELS.items() for name in spec["files"]]
        for future in futures:
            future.result()
    conversion = convert_sentiment(root)
    manifest = {"schema_version": 1, "models": {}}
    for kind, spec in MODELS.items():
        manifest["models"][kind] = {"id": spec["id"], "revision": spec["revision"], "files": {
            name: {"sha256": digest(root / kind / name), "size": (root / kind / name).stat().st_size}
            for name in sorted(runtime_files(kind))}}
    manifest["models"]["sentiment"]["conversion"] = conversion
    temporary = root / "manifest.json.partial"
    temporary.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
    temporary.replace(root / "manifest.json")
    print(json.dumps({"ready": True, "schema_version": 1}), flush=True)


if __name__ == "__main__":
    main()
