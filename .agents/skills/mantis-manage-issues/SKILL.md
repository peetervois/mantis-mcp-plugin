---
name: mantis-manage-issues
description: Find assigned MantisBT work, create or update issues, add notes, and inspect project-specific status transitions through MCP. Use for issue triage and changes to issue fields or status.
---

# Work with MantisBT issues

Use `ai_skills` for a longer task. Select `mantis-write-standalone-issues` to hand work to
someone new, `mantis-resume-assigned-work` to continue from the latest notes, or
`mantis-review-completed-work` to look for observations that still need a decision.

## Find the right issues

Use the connected Mantis MCP account. Resolve a named project with `mantis_list_projects` and
use its returned ID. For “assigned to me”, identify the caller with `mantis_get_current_user`
and list that account's unresolved work with the native `assigned` filter.

```json
{"project_id":12,"filter_id":"assigned","page":1,"page_size":100,"select":"id,summary,status,handler"}
```

Pass this object to `mantis_list_issues`, replacing the example project ID. Follow pages from 1
(maximum 100 rows per page) until the requested scope is covered. For an assignee's work across
*all* statuses, use `filter_id: "any"` and match `handler.id` to the intended account. Read the
selected issue with `mantis_get_issue` for its description, visible notes and attachment IDs.
Before carrying out work, use `mantis-find-project-resources` to map the guidance linked
from the project's description if this conversation has not already done so. Reuse the map
for later issues in that project.
Use `mantis_download_attachment` to inspect a relevant screenshot or document. The
`mantis-download-attachments` skill covers assembly and inspection.

## Create, edit or comment

- For a new issue, read `mantis_get_project` for its categories and `mantis_get_issue_options`
  for project-specific enum IDs. Pass the chosen `project_id`, `category_id`, `summary` and
  `description` to `mantis_create_issue`. Record the returned `issue.id`. After an uncertain
  creation, check recent matching issues before trying again.
- For an edit, pass `issue_id` and a `changes` object to `mantis_update_issue`. Include only the
  requested fields. The tool accepts `handler_id: 0` to unassign. Resolve a named assignee to a
  known account ID before assigning.
- For a text note, call `mantis_add_note` with `issue_id` and `text`. Set `private` to the
  requested visibility or omit it for the native default. For a note that includes a file, the
  `mantis-upload-attachments` skill covers creating the text and file together. After a lost
  response, look for the note on the issue before resubmitting.
- For an explicit request to remove an attachment, identify it on the issue or note first. Pass
  its `issue_id` and `attachment_id` to `mantis_delete_attachment` and reread the issue to
  verify removal. If the request could refer to several files, resolve the ambiguity before the
  permanent deletion.

## Change status

Read `mantis_get_workflow(issue_id)` immediately before a status change. Resolve the target by
name or label in `statuses`, then check `current_status_id` and
`workflow_and_status_access_next_ids`. The `transitions` graph shows possible paths. Only take
intermediate steps when the work justifies each status and the user's request covers those
changes. An available edge can still require fields or permissions under native MantisBT rules.

If already at the requested status, report it. Otherwise submit the permitted change as
`changes.status_id` with any required and authorized fields, then verify by reading the issue.
After an error or timeout, read `mantis_get_issue` first and `mantis_get_workflow` second.
Report the observed status and any blocker. A partial update may have occurred.
