"""Pinned public checkpoint identities and upstream Git/LFS object hashes."""

# Verified deterministic conversion with torch2.8.0+cpu and safetensors0.8.0.
CONVERTED_SENTIMENT = (1112212292, "0c0d65e6a3ff8ee8e54af9be5962ef96e5d2f831b8f851f122aedbfd17433d86")

MODELS = {
    "classification": {
        "id": "MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7",
        "revision": "b5113eb38ab63efdd7f280f8c144ea8b13f978ce",
        "files": {
            "config.json": (1093, "git", "55f2e5c85e7becd0f4214f663141399697b94356"),
            "model.safetensors": (557652046, "sha256", "7c8e29f1115986d032e92b0fbaa0bdef1062a46f658b08705f237c05014a8541"),
            "tokenizer.json": (16316151, "sha256", "e23095eb61ba944c7be3a5d3e8ec19e37ce7ced0daa03550bde03e83c21b3f8a"),
            "tokenizer_config.json": (467, "git", "d50cfcd3b24498d6a2e848017c4cb2cc41299bf3"),
            "special_tokens_map.json": (173, "git", "e5cc7333cad21d1cec0eaded41e64d7eccf8230d"),
            "added_tokens.json": (23, "git", "d8d263667449f525ae294e10a31b032d4b7eaf1b"),
            "spm.model": (4305025, "sha256", "13c8d666d62a7bc4ac8f040aab68e942c861f93303156cc28f5c7e885d86d6e3"),
            "LICENSE": (1035, "git", "6e77f584be4e790780a9f1eeede190ba9fe9f0ec"),
            "README.md": (11885, "git", "fbcb312ec882329443c85fd70e8df592f6c27a39"),
        },
    },
    "sentiment": {
        "id": "cardiffnlp/twitter-xlm-roberta-base-sentiment",
        "revision": "f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8",
        "files": {
            "config.json": (841, "git", "312355cb9d60690ace3ad8fe687a35626399e043"),
            "pytorch_model.bin": (1112271561, "sha256", "93316a86051c359748c5d5453e7660c69a21a57cfb477892f95f539e3e171196"),
            "sentencepiece.bpe.model": (5069051, "sha256", "cfc8146abe2a0488e9e2a0c56de7952f7c11ab059eca145a0a727afce0db2865"),
            "special_tokens_map.json": (150, "git", "6cd1d9021e10d47aed59399af6b0e30312b46ca4"),
            "README.md": (3290, "git", "b37b011294a2b67c03d02d87e9dc7d1b73579e9c"),
        },
    },
}


def runtime_files(kind):
    names = set(MODELS[kind]["files"])
    names.discard("pytorch_model.bin")
    names.add("model.safetensors")
    return names
