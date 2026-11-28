---
name: mantis-download-attachments
description: Retrieve an original MantisBT issue or note attachment through MCP. Use to inspect screenshots, read attached logs or documents, or save a verified binary file from download chunks.
---

# Retrieve and inspect a MantisBT attachment

1. Read `mantis_get_issue` through the user's connected account. Look in both the issue's
   attachments and the visible notes' attachments. Select the requested `attachment_id` and
   retain its `issue_id`. For an ambiguous filename, use its note and metadata to identify the
   intended file.
2. Call `mantis_download_attachment` with those two IDs and `offset: 0`. Read the successful
   result's `structuredContent` in code. The text summary contains metadata only. If the client
   cannot access `content_base64`, report that limitation. Keep the file within the user's
   authorized connection.
3. Save each structured chunk object as one JSON line in a private working directory. Verify
   that the issue and attachment IDs match the request and the offset matches the requested
   position. Remember the first chunk's `sha256`. If verifying an upload, compare it with the
   upload receipt. While `complete` is false, request the returned `next_offset` and pass that
   first hash as `expected_sha256`. The offset counts decoded bytes. Stop on an error, a
   non-advancing offset or a change of identity. Keep partial captures separate from completed
   files.
4. Run the [assembly helper](scripts/assemble-attachment.py) from this skill's directory. Set
   `work` to the directory holding `chunks.jsonl` and create a fresh directory for the verified
   file.

   ```sh
   mkdir "$work/files"
   python3 scripts/assemble-attachment.py "$work/chunks.jsonl" \
     --json-lines --output-dir "$work/files"
   ```

   The helper streams the capture, verifies chunk order, decoded lengths, total size and
   SHA-256, then prints the saved path. It refuses to overwrite an existing file. If the client
   truncated a response, discard the incomplete capture and retry with a smaller positive
   `length`. If access is denied, report it.

5. For a screenshot, open the verified file with a vision-capable viewer before describing what
   is visible. For a log or document, read the relevant contents using a reader for that format.
   When the user asked for the original, hand back the verified file. Keep base64 and partial
   captures out of the conversation.
