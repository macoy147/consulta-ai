# Source byte-format verification

All 20 downloaded Hugging Face CSV files match the GitHub pinned git-blob content exactly after CRLF-to-LF normalization in memory. Their raw byte hashes differ because Hugging Face uses CRLF and GitHub uses LF. No source file was normalized or rewritten on disk. The main audit and source inventory correctly retain the original raw-byte SHA-256 values.

The master differs by 44,551 bytes, train by 35,641 and validation by 8,911, consistent with one row terminator per record plus header. This resolves the raw Git-blob mismatch flags as line-ending differences, not different parsed datasets. README differences also include Hugging Face front matter and were not asserted identical.

Evidence: ignored `.tmp/priority-model-v2/ihec-public-audit/byte-format-verification.json`. No data/proposal counts or audit conclusions changed.
