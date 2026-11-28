---
name: mantis-review-completed-work
description: Revisit the notes after MantisBT work has been completed and checked. Find side effects, promises or observations that still need a decision, and ask whether to create a follow-up or leave them alone.
---

# Review the notes on completed work

1. Read the requested issue with `mantis_get_issue`. For a project review, page through
   `mantis_list_issues` with `filter_id: "any"` and use the project's status and resolution
   labels to identify candidates. Find the evidence that the agreed outcome was checked. If
   confirmation is missing, report that separately from observations about a completed outcome.
2. Read visible notes in time order. For each unexpected observation, deferred decision or
   promise, look for a later answer, an explicit decision to leave it, or another issue that
   already owns it. Read `mantis_get_relationships` and follow relevant issue IDs in the notes.
   A completed main task can still have an open side issue.
3. For each remaining observation, cite the issue and note, state what was seen and why it
   might still matter. Say “no later decision found in the visible notes” when that is the
   extent of the evidence. If every observation was settled or is already tracked, say so.
4. For each open point, ask “Open a follow-up for this, or leave it here?” Wait for the user's
   choice unless they already instructed you what to do with that point. For “leave it here”,
   finish in the reply. When they choose a follow-up, use
   `mantis-write-standalone-issues`, cite the source note and link the new issue to the original
   with **originates from**. Verify the link and report the new ID. Preserve the original
   issue's status and the visibility of its evidence.

For example, a handover note says the spare key arrived without a label. A later note confirms
receipt of the key. Check whether anyone recorded labelling it or opened an issue for that
work. If the label is still unaccounted for, ask whether to track it.
