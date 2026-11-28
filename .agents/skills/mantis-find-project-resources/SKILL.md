---
name: mantis-find-project-resources
description: Use before starting or resuming a MantisBT assignment when this conversation has not mapped the project's guidance. Find procedures in any language behind project references. Also use for project status, wiki and repository lookups.
---

# Find project resources and working procedures

## Read the project record

Use the supplied project ID or the issue's `project.id`. If needed, read
`mantis_get_issue` with `select` set to `id,project`. For a name, match it in
`mantis_list_projects`, including `subProjects`. Resolve ambiguous names by parent or issue.

Reuse the matching project record or call `mantis_get_project`. Find its ID in
`structuredContent.projects` or the JSON text result. Read `description` as free text.
For a status question, give `status.label`, falling back to `status.name` or `status.id`.
The separate `enabled` flag indicates whether the project is enabled. For a location
question, give the recorded references and their roles. Preserve labels, anchors, branches,
SSH clone addresses and bare wiki IDs. Omit embedded secrets. Say when a reference is missing.

## Before carrying out an assignment

1. In a fresh conversation, treat every reference in the project description as a possible
   entry point to working instructions. Open each through an authorized reader for that source.
   Read a document directly. For a collection, inspect its landing page, index and associated
   documentation. Examples include a shared folder's handbook, a portal's procedures, or a
   repository's README and documentation index. For a bare GitHub repository link, also check
   its own Wiki and page index, even if the README omits it.
2. Read `ai_context` or its local equivalent first when available. Use link text, surrounding
   prose, headings and contents in the project's language to identify guidance. Titles such
   as `ti_kontekst`, “tegevusjuhend” and “tööprotsess” are examples. A page called “Delivery”
   can serve the same purpose if it explains who accepts a delivery and what they check.
3. Follow project documentation across the referenced sources. Read every accessible project
   wiki page listed in the index or reached through another page, including further project
   links. On a shared system, stay within the project's area and explicitly referenced
   procedures. Track visited documents by source and ID, read each once, and keep useful section
   anchors. Record remaining references and the reason if coverage is partial.
4. Keep a short map for this project in the conversation. Pair each source with the decisions
   it informs and any material gaps. Reuse it for later assignments, refreshing changed sources
   and continuing unfinished branches as needed. When a decision depends on unavailable or
   conflicting guidance, ask about that point.

Apply the project's procedures within the user's requested scope and permissions. For a
status change, check the project's conditions against the evidence, then use
`mantis_get_workflow` to confirm which transitions the current account can make.
