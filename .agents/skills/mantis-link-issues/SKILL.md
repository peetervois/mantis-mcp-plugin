---
name: mantis-link-issues
description: Inspect, create, change or remove relationships between MantisBT issues through MCP. Use for parent/child, duplicate, related or custom links where the direction of the relationship matters.
---

# Link MantisBT issues

Read the source issue's links with `mantis_get_relationships(issue_id)`. Results include only
visible peers. Each row contains a relationship `id`, a `target_issue_id` and a `type` described
from the source issue's perspective. For a question about existing links, this read may be
sufficient.

1. For a change, identify both accessible issues. Call `mantis_get_relationship_types` to
   discover the site's IDs, labels and `complementary_type_id` values. A type ID of zero is
   valid. To make A a child of B, choose the type that describes **A relative to B**. Reading
   from B will show the complementary type.
2. Look for the target in the source issue's current links. If the requested type already
   exists, report it. `mantis_set_relationship` changes an existing link between that pair in
   place. If this would replace a different relationship and the user's intent is unclear,
   clarify the replacement first.
3. To create or change the link, pass `issue_id`, `target_issue_id` and `type_id` to
   `mantis_set_relationship`. To remove a requested link, pass `issue_id` and the link row's own
   `id` as `relationship_id` to `mantis_delete_relationship`. Both issues remain after
   unlinking.
4. Reread `mantis_get_relationships` to verify the result. For a directional link, check the
   complementary type from the peer as well. After an uncertain write, read the current
   relationship before resubmitting it.
