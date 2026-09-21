"""Explicit public-artifact setup only; the inference worker never calls this downloader."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
from pathlib import Path
import urllib.request
import zipfile

from model_spec import MODEL, RUNTIME, RUNTIME_FILES, SOURCES, WEIGHT


def digest(path, git=False):
    checksum = hashlib.sha1() if git else hashlib.sha256()
    if git:
        checksum.update(f"blob {path.stat().st_size}\0".encode())
    with path.open("rb") as stream:
        while chunk := stream.read(1024 * 1024):
            checksum.update(chunk)
    return checksum.hexdigest()


def download(path, url, size, checksum, git=False):
    path.parent.mkdir(parents=True, exist_ok=True)
    if path.is_file() and not path.is_symlink() and path.stat().st_size == size and digest(path, git) == checksum:
        return
    temporary = path.with_name(path.name + ".partial")
    if path.is_symlink() or temporary.is_symlink():
        raise ValueError("Artifact destinations must not be symlinks.")
    request = urllib.request.Request(url, headers={"User-Agent": "ConsultaAI-local-summary-setup"})
    with urllib.request.urlopen(request, timeout=120) as response, temporary.open("wb") as output:
        total = 0
        while chunk := response.read(1024 * 1024):
            total += len(chunk)
            if total > size:
                raise ValueError("Unexpected public artifact size.")
            output.write(chunk)
    if temporary.stat().st_size != size or digest(temporary, git) != checksum:
        raise ValueError("Public artifact checksum mismatch.")
    temporary.replace(path)
    print(json.dumps({"artifact": path.name, "bytes": size}), flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--runtime-directory", required=True)
    args = parser.parse_args()
    root = Path(args.runtime_directory).resolve()
    root.mkdir(parents=True, exist_ok=True)
    archive = root / "setup-sources" / RUNTIME["asset"]
    jobs = [(root / "model.gguf", f"https://huggingface.co/{MODEL['id']}/resolve/{MODEL['revision']}/{WEIGHT['name']}", WEIGHT["size"], WEIGHT["sha256"], False),
            (archive, f"https://github.com/{RUNTIME['id']}/releases/download/{RUNTIME['revision']}/{RUNTIME['asset']}", RUNTIME["size"], RUNTIME["sha256"], False)]
    jobs.extend((root / "licenses" / name, url, size, sha, True) for name, (url, size, sha) in SOURCES.items())
    with ThreadPoolExecutor(max_workers=3) as pool:
        futures = [pool.submit(download, *job) for job in jobs]
        for future in futures:
            future.result()
    runtime_root = root / "runtime"
    runtime_root.mkdir(exist_ok=True)
    if runtime_root.is_symlink() or runtime_root.resolve().parent != root:
        raise ValueError("Runtime directory must remain inside its installation.")
    files = {}
    with zipfile.ZipFile(archive) as package:
        (root / "licenses" / "LICENSE-LLVM-OpenMP").write_bytes(package.read("LICENSE-LLVM-OpenMP"))
        for entry in package.infolist():
            if entry.is_dir():
                continue
            # Only the CLI, token counter and their shared libraries are installed; no server is launched.
            name = Path(entry.filename).name
            if not (name.endswith(".dll") or name in {"llama-cli.exe", "llama-tokenize.exe", "llama-completion.exe"}):
                continue
            target = runtime_root / name
            if target.is_symlink():
                raise ValueError("Runtime destinations must not be symlinks.")
            data = package.read(entry)
            target.write_bytes(data)
            files[f"runtime/{name}"] = {"size": len(data), "sha256": hashlib.sha256(data).hexdigest()}
    if files != RUNTIME_FILES:
        raise ValueError("Runtime files differ from the pinned release inventory.")
    files["model.gguf"] = {"size": WEIGHT["size"], "sha256": WEIGHT["sha256"]}
    manifest = {"schema_version": 1, "model": MODEL, "runtime": RUNTIME, "files": files}
    manifest_path = root / "manifest.json"
    temporary_manifest = root / "manifest.json.partial"
    if manifest_path.is_symlink() or temporary_manifest.is_symlink():
        raise ValueError("Manifest destinations must not be symlinks.")
    temporary_manifest.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
    temporary_manifest.replace(manifest_path)
    print(json.dumps({"installed": True, "runtime_files": list(files), "runtime_directory": str(root)}))


if __name__ == "__main__":
    main()
