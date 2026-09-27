# Related-concern retrieval evaluation

Updated September 28, 2026. Related-concern retrieval is **not integrated or enabled**. The first local MiniLM candidate failed its predetermined quality and latency requirements. Existing authorized case browsing and text search remain available.

A separate MiniLM/BM25 hybrid candidate also stopped before quality evaluation because its neutral performance checks exceeded the fixed limit. No development or heldout query ran for that candidate. Its result is separate from the earlier dense model's relevance failure.

## Hybrid performance result

The fixed alternative combined complete MiniLM chunk scores and BM25 ranks with equal-weight reciprocal-rank fusion at60. It retained the same model, full64-concern/512-chunk maximum workload and15-second warm-query gate. All measured profiles exceeded that limit:

| CPU threads / batch | Complete timed query seconds |
| --- | --- |
| 2 /16 | 28.887,28.879,29.116 |
| 2 /32 | 27.624,28.005,30.746 |
| 4 /16 | 21.884; interrupted during the next sample |
| 4 /32 | 20.159,20.957,22.048 |

The original monitor observed the Windows virtual-environment launcher instead of the actual interpreter. That supervision defect was corrected and tested before measuring only the remaining4/32 profile; the seven earlier failed timings were not rerun. The corrected run verified full source ranges and numerical parity, observed a763,826,176-byte actual-worker peak, and closed all owned processes with no cleanup errors. These checks establish execution scope, not relevance quality.

The candidate failed advancement. No20-warm/5-fresh verification or new30-second cold-gate result exists. No threshold was selected, heldout queries remain unused, and no source/schema/feature flag was enabled. The final private manifest binds13 result/source manifests, independently rehashed, at `df8ed914fd2935f3d3dc3315c3fab8c0279f21a95d58c6c32a6801f279242be9`. Evidence remains under workspace-root `.tmp/retrieval-hybrid-20260928/`, including the initial monitoring and setup failures. A future indexing design requires separate review and measurements, including its initial-build cost.

## Scope and model

The partial 2 manuscript proposes embeddings for related-concern search at paragraph anchors 19350–19399. The private design uses only concern titles and descriptions already accessible to the current Faculty or Dean account. It excludes notes, office records, referrals, transcripts and profile information. No working database, schema, index or feature setting changed.

The candidate uses `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2`, pinned at `e8f8c211226b894fcb81acc59f3b34ba3efd5f42`. Ten local files total479,729,010 bytes. Its offline worker uses masked mean pooling, normalized384-dimensional vectors and cosine similarity. Text is divided into complete, contiguous chunks within128 tokens, with at most eight chunks per concern and64 concerns per search. Unsupported or oversized text is excluded as a whole; it is not silently truncated. A result's score is its best chunk score.

The independently prepared fictional evaluation has28 development concerns and24 development queries, followed by52 heldout concerns and48 heldout queries. English, Filipino, Cebuano and mixed-language examples include nearby but different intents, no-answer queries and long records. Labels were frozen before model inference. These synthetic examples have not received independent fluent-speaker or institutional validation.

## Actual development result

| Measure | Result | Predetermined requirement |
| --- | --- | --- |
| Relevant concern in top five |16/16 positive queries |At least85% |
| nDCG@5 |0.981863 |At least0.75 |
| Relevant intent ranked above paired contrast |7/8,87.5% |At least90% |
| No-answer abstention at diagnostic cutoff0.46 |7/8 |At least7/8, together with every other requirement |
| Approved threshold |None |All quality requirements pass together |
| Maximum-size supervised search |35.826 seconds |At most30 seconds cold |

A Cebuano prerequisite-equivalence request ranked a retake concern above the intended equivalence concern. A Filipino household-water query returned an unrelated presentation-language concern. A score cutoff cannot reverse the first error. The diagnostic cutoff is not an approved runtime threshold, and the requirements were not relaxed after observing results.

**No heldout query was evaluated.** The scorer, labels and candidate remained frozen after development inference. The candidate is retained as a failed experiment; any different ranking design needs a separately reviewed evaluation protocol. Model names and multilingual training claims do not establish local-language accuracy.

## Implementation evidence and limits

The private worker passed18 boundary checks and three actual command-line checks. The result validator passed36 checks for source coverage, exact model identity, IDs, bounded scores, ordering and character ranges. The private access package passed26 isolated SQLite tests with367 assertions, including permission filtering, whole-corpus changes and audit rollback. These checks do not establish retrieval usefulness or actual native database concurrency behavior. None of that private package has been added to the application.

Local evidence is retained under the workspace's ignored `.tmp/retrieval-20260924` directory, including original protocol versions, manifests, all development scores and failures. Frozen candidate package SHA-256: `e8a9908838037cb669f254ad67e6a7cb513a0133b2fdc4257406d404a345b9c6`; reconciled corpus/protocol manifest SHA-256: `089da4ff255b834639d430cba4a43537ddcdacfd4e30c06a90e0e3955cf68e8b`. No private case material was used in this evaluation.
