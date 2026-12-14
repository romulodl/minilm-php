#!/usr/bin/env python3
"""
DEVELOPMENT ONLY: generate reference embeddings with the original Python model.

The PHP package never runs this. It writes tests/fixtures/reference-embeddings.json,
which tests/Accuracy/ReferenceEmbeddingsTest.php and tools/accuracy-report.php
compare the PHP implementation against, dimension by dimension.

Requires:  pip install sentence-transformers
Usage:     python3 tools/generate-reference-embeddings.py [model-dir]
           (default: the Hugging Face id sentence-transformers/all-MiniLM-L6-v2;
            pass models/source/all-MiniLM-L6-v2 to use the downloaded copy)
"""

import json
import pathlib
import sys

import sentence_transformers
import torch
from sentence_transformers import SentenceTransformer

ROOT = pathlib.Path(__file__).resolve().parent.parent
MODEL = sys.argv[1] if len(sys.argv) > 1 else "sentence-transformers/all-MiniLM-L6-v2"
OUT = ROOT / "tests/fixtures/reference-embeddings.json"

# Ordinary sentences plus inputs that stress each pipeline stage.
SENTENCES = [
    "The weather is lovely today.",
    "It's so sunny outside!",
    "He drove to the stadium.",
    "A man is eating food.",
    "A man is eating a piece of bread.",
    "The girl is carrying a baby.",
    "A cheetah is running behind its prey.",
    "Sentence embeddings map text to dense vectors so that similar meanings land close together.",
    "Héllo Wörld, naïve café, Ångström, façade",                       # accents
    "I can't believe it's $5.99! (Really?) [Yes] {no} <tag>",          # punctuation
    "我爱北京天安门 こんにちは世界 안녕하세요",                              # CJK, kana, hangul
    "Привет, мир! Ελληνικά ΣΑΣ",                                         # Cyrillic, Greek
    "emoji 🙂👍🏽 and symbols € £ ¥ ©",                                   # unknown tokens
    "tab\there nbsp​zw",                                        # whitespace/control
    "Hello [SEP] world [MASK]",                                          # literal special tokens
    "",                                                                 # empty
    "word " * 400,                                                      # truncated at 256 tokens
    "The quick brown fox jumps over the lazy dog. " * 12,              # ~120 tokens
]


def main() -> None:
    model = SentenceTransformer(MODEL, device="cpu")
    embeddings = model.encode(SENTENCES, convert_to_tensor=True, normalize_embeddings=False)

    fixture = {
        "model": MODEL,
        "sentence_transformers": sentence_transformers.__version__,
        "torch": torch.__version__,
        "max_seq_length": model.max_seq_length,
        "items": [
            {"text": text, "embedding": [float(x) for x in vector]}
            for text, vector in zip(SENTENCES, embeddings.cpu())
        ],
    }
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps(fixture, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"Wrote {len(SENTENCES)} embeddings to {OUT}")


if __name__ == "__main__":
    main()
