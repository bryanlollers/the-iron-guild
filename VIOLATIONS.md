# Governance Violation Record

This document maintains a cumulative record of confirmed violations of project governance, engineering standards, and approved architectural decisions.

Entries must be preserved throughout development, including after their resolution.

## Severity Classification

- **Critical:** Security, data integrity, destructive operations, or unauthorized modification of governing instructions.
- **High:** Architectural violations, unauthorized scope expansion, or significant correctness issues.
- **Medium:** Engineering standard violations, improper framework usage, or maintainability issues.
- **Low:** Minor convention or implementation practice violations.

## Status Definitions

- **Open:** Confirmed and unresolved.
- **Deferred:** Resolution explicitly deferred by the project owner.
- **Resolved:** Corrected and appropriately verified.
- **Accepted Exception:** Explicitly authorized by the project owner within a defined scope.
- **Invalidated:** Subsequent evidence establishes that the original finding was incorrect.

## Violation Records

<!-- Append new violation records below. Preserve all historical entries. -->

### V-001 — Unchecked scripted write emptied a source file

- **Date:** 2026-12-02
- **Severity:** Low
- **Rule:** BEST_PRACTICES.md §1 and agent practice: look at the target before overwriting; verify scripted edits.
- **What happened:** During REVIEW-001, a `php -r` one-liner wrote the result of a failed `preg_replace` (null) back to `routes/web.php`, emptying the file.
- **Impact:** Only the agent's own uncommitted edits to that file were lost; no user changes (the tree was clean at session start).
- **Correction:** File restored from `HEAD` and the intended edits reapplied with a checked replacement script (fails without writing if the target text is not found once). Diff reviewed.
- **Status:** Resolved (routes verified by the full PHPUnit suite under VERIFY-001)
