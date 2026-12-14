#!/usr/bin/env python3
"""
DEVELOPMENT ONLY: generate reference token ids with Hugging Face's own tokenizer.

The PHP package never runs this. It produces tests/fixtures/tokenizer-reference.json,
which tests/Tokenizer/ReferenceFixtureTest.php compares the PHP tokenizer against.

Requires:  pip install tokenizers
Usage:     python3 tools/generate-tokenizer-fixtures.py [model-dir]
           (default model-dir: models/source/all-MiniLM-L6-v2)
"""

import json
import pathlib
import sys

from tokenizers import Tokenizer

ROOT = pathlib.Path(__file__).resolve().parent.parent
MODEL_DIR = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT / "models/source/all-MiniLM-L6-v2"
OUT = ROOT / "tests/fixtures/tokenizer-reference.json"

# Each case targets one rule of the pipeline; the long ones exercise truncation.
CASES = [
    "Hello, world!",
    "unaffable",
    "The quick brown fox jumps over the lazy dog.",
    "Héllo Wörld, naïve café, Ångström, façade, résumé",
    "I can't believe it's $5.99! (Really?) [Yes] {no} <tag> a+b=c ^_^ `x` |y| ~z~ @me #1 %50 &co *",
    "我爱北京天安门",
    "こんにちは世界",
    "안녕하세요 세계",
    "Привет, мир! Ελληνικά ΣΑΣ ΟΔΟΣ",
    "İstanbul Straße ǅemal ﬁne",
    "ＦＵＬＬ ｗｉｄｔｈ １２３",
    "tab\there nbsp​zw\u0000nul\u007fdel\u000bvt ls　ideo",
    "emoji 🙂👍🏽 and symbols € £ ¥ © ® ™ ° ± × ÷",
    "«quotes» “curly” ‘single’ — dash – en … ellipsis ¿qué? ¡sí!",
    "Hello [SEP] world [CLS] [cls] [MASK]x",
    "e-mail: someone@example.com, url: https://example.com/a?b=c&d=e#f",
    "numbers 3.14159 1,000,000 2nd 10% -5 1e-9",
    "x" * 150,
    "supercalifragilisticexpialidocious antidisestablishmentarianism",
    "",
    "   ",
    " ".join(["hello world"] * 200),
    "Sentence embeddings map text to dense vectors. " * 40,
]


def main() -> None:
    tok = Tokenizer.from_file(str(MODEL_DIR / "tokenizer.json"))
    # sentence-transformers uses max_seq_length = 256 and no padding for a single text.
    tok.enable_truncation(max_length=256)
    tok.no_padding()

    fixtures = []
    for text in CASES:
        enc = tok.encode(text)
        fixtures.append({"text": text, "ids": enc.ids, "tokens": enc.tokens})

    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps(fixtures, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
    print(f"Wrote {len(fixtures)} cases to {OUT}")


if __name__ == "__main__":
    main()
