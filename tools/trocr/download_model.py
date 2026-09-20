"""Explicit setup-only download of the pinned public model. Never called by OCR."""
import argparse
import hashlib
import json
from pathlib import Path
import urllib.request

MODEL = "microsoft/trocr-small-printed"
REVISION = "04e994ab854b0089d4929f48c2b4dbe2ce78a340"
FILES = ("config.json", "generation_config.json", "model.safetensors",
         "preprocessor_config.json", "sentencepiece.bpe.model",
         "special_tokens_map.json", "tokenizer_config.json")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--model-dir", required=True)
    args = parser.parse_args()
    target = Path(args.model_dir).resolve()
    target.mkdir(parents=True, exist_ok=True)
    manifest = {"model": MODEL, "revision": REVISION, "files": {}}
    for name in FILES:
        destination = target / name
        if not destination.exists():
            temporary = target / (name + ".partial")
            with urllib.request.urlopen(
                f"https://huggingface.co/{MODEL}/resolve/{REVISION}/{name}", timeout=120
            ) as response, temporary.open("wb") as output:
                while chunk := response.read(1024 * 1024):
                    output.write(chunk)
            temporary.replace(destination)
        digest = hashlib.sha256(destination.read_bytes()).hexdigest()
        manifest["files"][name] = {"sha256": digest, "bytes": destination.stat().st_size}
        print(json.dumps({"file": name, "bytes": destination.stat().st_size}), flush=True)
    (target / "consulta-model.json").write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
