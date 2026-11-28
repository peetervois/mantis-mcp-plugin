---
name: mantis-resume-assigned-work
description: Pick up the next assigned MantisBT task or resume one after a handover. Use the agreement, latest notes, dependencies and current assignee to choose an action that can be taken now.
---

# Resume assigned work

1. Start with the issue the user named. For a queue, resolve the requested project and assignee.
   `mantis_get_current_user` identifies the connected account. The `assigned` filter on
   `mantis_list_issues` returns its unresolved assignments. For a different known account or a
   handover that includes resolved work, use `filter_id: "any"` within scope and match
   `handler.id`. Follow pages for the requested scope.
2. For each project you will work in, reuse its guidance map or build it with
   `mantis-find-project-resources`. Read each plausible candidate with `mantis_get_issue`.
   Compare the agreed outcome in its description with the visible notes in time order.
   Find the last completed action, its evidence and the outstanding promise, decision or
   dependency. Check `mantis_get_relationships`
   and the linked issue when its result determines what can happen next.
3. Follow an explicit order or commitment first. Otherwise choose an actionable assignment using
   its recorded priority and any agreed dates. If one item is waiting on someone else, name
   the dependency and continue with another in-scope assignment when the request covers the
   queue. If the request is about one blocked item, identify what would unblock it.
4. Carry out the next action the user authorized. For a handover or a request about what is
   next, report the issue ID, the last confirmed step and the next action with its owner or
   timing when known. Consult `mantis_get_workflow` before an authorized status change.

For example, the title may still say “Send the quotation” while a later note records delivery
and a call agreed for Friday. Pick up at the agreed call. If it is Wednesday and the user
asked for the next available assignment, keep the Friday commitment and select other work
that can proceed today.
