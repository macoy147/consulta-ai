"""Pinned official public artifacts for the optional local extractive summary reader."""

import json
from pathlib import Path

MODEL = {
    "id": "Qwen/Qwen3-4B-GGUF",
    "revision": "bc640142c66e1fdd12af0bd68f40445458f3869b",
    "quantization": "Q5_K_M",
}
WEIGHT = {"name": "Qwen3-4B-Q5_K_M.gguf", "size": 2889513184,
          "sha256": "aca596860e8cb40af6539e3f2ea40df305f42515deac56d49c08d39a02e6533f"}
RUNTIME = {"id": "ggml-org/llama.cpp", "revision": "b11067", "prerelease": True,
           "asset": "llama-b11067-bin-win-cpu-x64.zip", "size": 18466064,
           "sha256": "dac527ee750d9b21f788c28ecbc11fdac9b172097231e6540253e64dd13d24b5"}
SOURCES = {
    "model-LICENSE": (f"https://huggingface.co/{MODEL['id']}/resolve/{MODEL['revision']}/LICENSE", 11544, "6f9739bb281a3d2ade8fb5f6dd6dde597a739c80"),
    "model-README.md": (f"https://huggingface.co/{MODEL['id']}/resolve/{MODEL['revision']}/README.md", 7576, "e9c4076ccc6f6961ec6bf4123279607a16b3509d"),
    "runtime-LICENSE": ("https://raw.githubusercontent.com/ggml-org/llama.cpp/b11067/LICENSE", 1078, "e7dca554bcb802f98408383a864404e3aa4eacca"),
}

# Populated from the verified release archive; inference checks these independently of its manifest.
RUNTIME_FILES = json.loads(Path(__file__).with_name("runtime-files.json").read_text(encoding="utf-8"))
