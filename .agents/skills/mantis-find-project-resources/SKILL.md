---
name: mantis-find-project-resources
description: Read a MantisBT project's status and description through MCP. Use to find wiki pages, documentation or Git repositories recorded for a named project or for the project that owns an issue.
---

# Find a project's status, wiki and source repositories

## Identify the project

| Starting point | How to obtain the project ID |
| --- | --- |
| Project ID | Use the supplied project ID directly. |
| Issue ID | Call `mantis_get_issue` with `issue_id` and `select` set to `id,project`. Match the issue in `structuredContent.issues` and take its `project.id`. |
| Project name | Call `mantis_list_projects` and match the name in `projects`, including visible `subProjects`. If the name matches several distinct IDs, use the issue or parent project to disambiguate, or ask which project was meant. |

Call `mantis_get_project` with that `project_id`. In a successful response, select the entry
in `structuredContent.projects` whose `id` matches. A client that presents only MCP text can
read the same `projects` array from the JSON text block. Reuse a complete matching project
record already retrieved for the current task. If the project is inaccessible, report that
its details could not be read.

## Read the record

- For the project status, use `status.label`, falling back to `status.name` or `status.id`.
  The separate `enabled` flag answers whether the project is enabled.
- Read `description` as free text. When the user asks what the project does, summarize the
  relevant prose. For wiki pages and Git repositories, extract the references actually
  recorded there, including labeled links, wiki page IDs, plain URLs and SSH clone addresses.
  Preserve labels, page paths, branches and anchors. If the description gives a wiki page ID
  such as `docs:release:start` without a base URL, report the page ID as written. Omit
  embedded secrets from displayed links.
- If several resources are listed, report them with their stated roles. If the requested
  resource is missing or the description is empty, say what is missing from the project
  record. A project name alone is insufficient to infer a repository or wiki address.
- For a location question, return the listed references. When the task also needs their
  contents, open the relevant resource through the user's authorized wiki or Git connection.
