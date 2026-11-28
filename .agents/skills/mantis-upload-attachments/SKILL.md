---
name: mantis-upload-attachments
description: Upload an original file to a MantisBT issue, a new note or an existing note through MCP. Use for inline attachments, chunked transfers and resuming an interrupted upload.
---

# Upload a MantisBT attachment

Use the user's connected Mantis MCP tools for all remote calls. Read the selected original file
on the client. If the original is unavailable, ask for the file. Prepare the JSON with Python 3
and pass it to MCP in code. Keep encoded bytes out of the conversation.
[Preparation helper](scripts/prepare-attachment.py)

## Choose the destination and transport

Read the issue with `mantis_get_issue` and call `mantis_get_attachment_policy` with its
`issue_id`. Match the extension against `policy.allowed_files` and `policy.disallowed_files`.
Deny entries take precedence. An available, empty allowlist permits other extensions subject
to exclusions. An unavailable setting leaves that part of the policy unknown. These rules
apply to documents, archives, logs and images alike.

Use a staged upload when the base64 and JSON envelope may exceed `limits.mcp_request_bytes`
or the client's request budget, or when resumability matters. When the policy returns
`limits.decoded_upload_upper_bound_bytes`, compare it to the original file size. Native
MantisBT, PHP and configured plugin limits also apply to the assembled file. Use the write
tools available on the connection.

| Destination | Single request | Staged upload |
| --- | --- | --- |
| Issue itself | `mantis_upload_attachment` with the prepared object | Omit both note fields from the manifest |
| Existing editable note on this issue | Prepare with `--note-id` and call `mantis_upload_attachment` | Prepare the manifest with `--note-id` |
| New note with a file | Call `mantis_add_note` with `issue_id`, `text` and an `attachment` containing only `filename`, `mime_type`, `content_base64` and `sha256` | Add `new_note` with `text` to the manifest before calling begin |

For a new private note, pass `private: true` alongside `text` in `mantis_add_note`, or add
`"new_note": {"text": "Log from the failed run", "private": true}` to the begin arguments.
For an existing note, supply `note_id` and omit `new_note`. Omit `private` to use the native
default for a new note. Preserve the requested note destination if a write is denied.

## Send the original in chunks

Run the examples from this skill's directory. Set `source` to the absolute path of the original
and `issue_id` to the selected issue. Each helper output requires a fresh path.

```sh
work=$(mktemp -d)
python3 scripts/prepare-attachment.py "$source" --issue-id "$issue_id" \
  --manifest --output "$work/manifest.json"
```

1. Read the manifest JSON in code, add the chosen note fields, and pass the object to
   `mantis_begin_attachment_upload`. Retain the returned `upload_id`, `next_offset` and
   `max_chunk_bytes`. Keep the source file unchanged for the session.
2. Set `offset` to the server's `next_offset` and `length` to its `max_chunk_bytes` or a smaller
   positive byte count. Prepare the bytes at that offset.

   ```sh
   python3 scripts/prepare-attachment.py "$source" --upload-id "$upload_id" \
     --offset "$offset" --length "$length" --output "$work/chunk-$offset.json"
   ```

3. Pass that JSON object to `mantis_upload_attachment_chunk`, then use its acknowledged
   `next_offset`. Advance sequentially until `received_bytes` equals the manifest's `size`. An
   exact retry may reuse the existing chunk JSON.
4. Call `mantis_finish_attachment_upload` with `upload_id`. Compare the receipt's `size` and
   whole-file `sha256` with the manifest. Read the issue back and verify the returned
   `attachment_id` under the intended issue or note. An issue-level receipt has `note_id: 0`.
   MantisBT may rename a duplicate filename.

For an inline upload, omit `--manifest` from the first command and use the matching
single-request tool in the table. Check the receipt against the original size and hash and
verify the destination as above. A new note created inline returns the receipt in `attachment`
and the note ID in `note.id`.

## Recover an interrupted transfer

Inspect a known session with `mantis_get_attachment_upload` using the same account. For
`uploading`, resume at its reported byte offset. For `complete`, use the existing receipt. For
`finalizing`, `unconfirmed`, or a lost or expired session, inspect the issue and its notes
before considering a fresh session. A native write may already have succeeded. Apply the same
readback after an ambiguous inline upload or note creation. Use
`mantis_cancel_attachment_upload` to discard an unwanted staging session. Cancellation acts on
temporary data only.
