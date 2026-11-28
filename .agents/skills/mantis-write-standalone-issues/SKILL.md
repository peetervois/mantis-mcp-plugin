---
name: mantis-write-standalone-issues
description: Draft or create a MantisBT issue from a conversation, a handover, or a note on another issue. Use when someone new must be able to act on the task and tell when it is done.
---

# Write an issue someone else can take over

1. Identify the project that owns the work. The conversation or note where the need surfaced
   may belong to a different project. Read the source issue when one is given. Check related
   issues and the destination project's list for the same outcome, including closed work when
   relevant. If there is a match, show its ID and what it covers before creating a duplicate.
2. Give the issue a short title with an action and its object. In the description, write the
   desired result, the facts the next person needs to start, and what would demonstrate
   completion. Preserve an agreed owner, date or dependency. Identify an open decision as open.
   Split work when the outcomes can be accepted independently and the request covers the split.
3. For a draft, return the title and description. When asked to create the issue, use the
   project's categories from `mantis_get_project`. Resolve any requested visibility or priority
   with `mantis_get_issue_options`. Pass the project, category, summary and description to
   `mantis_create_issue`. Keep the new issue within the audience allowed to see its contents.
   If the response is uncertain, look for the issue before trying again.

**Example sales handover**

> Confirm the delivery window for the buyer's order. The quote offers morning or afternoon
> delivery. The buyer asked us to call on Thursday. Complete when their choice or agreed next
> step is recorded on the order.

## When the source is a note

Record the original issue and note IDs in the description, for example “Originates from issue
#42, note #17.” Include a direct note link if supplied and appropriate for the new audience.
If the destination would expose a private note, settle the audience or wording before filing.

Look up the site's **originates from** type with `mantis_get_relationship_types`. If it is
unavailable or ambiguous, ask which local equivalent to use or whether a text reference is
sufficient. After creation, set `issue_id` to the new issue and `target_issue_id` to the issue
containing the note. Check the pair with `mantis_get_relationships`. Reuse a matching link or
ask before replacing a different one. For a missing link, call `mantis_set_relationship` with
the discovered `type_id` and verify both ends. If creation succeeded but linking failed,
report the new issue ID and the missing link so work can resume on that issue.
