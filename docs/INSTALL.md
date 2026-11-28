# Installation on Apache/PHP

The plugin runs through the existing MantisBT REST API. It does not require
Node.js, a separate MCP process, Composer on the server, or a proxy port.

## 1. Install the plugin directory

Copy the repository's `MantisMcp` directory into the MantisBT `plugins/` directory.
The installed entry point is `plugins/MantisMcp/MantisMcp.php` relative to the
MantisBT root. For this source-copy method, also copy the contents of
`.agents/skills/` to `plugins/MantisMcp/skills/`. The release ZIP includes the
complete skills directory.

Alternatively, extract `MantisMcp-0.8.2.zip` into `plugins/`. Build the package on
a development machine using `python3 scripts/package.py`, or download it from
the GitHub Actions artifacts for the branch being tested.

The server artifact now contains the installable `MantisMcp/` folder directly;
there is no inner installer ZIP to extract. Preserve hidden files, including
`MantisMcp/.htaccess`, when copying. Replace the plugin directory in the active
MantisBT installation and upgrade in plugin management if offered. Restart the
PHP handler serving MantisBT (for PHP-FPM, typically `systemctl restart php-fpm`)
after deployment so OPcache cannot keep old classes. Verify the displayed plugin
version and discover the tools through the existing MCP connection. If new
tools remain absent after a PHP-FPM restart, reapply the plugin installation
using uninstall/install in MantisBT's plugin manager, then discover them again.
This does not require a new personal API token.
Plugin updates do not require a new API token or a separate browser login.

Log in to MantisBT as an administrator, open **Manage → Manage Plugins**, and
install **Mantis MCP**.

## 2. Connect to the MCP endpoint

Use the public base URL of your own MantisBT installation. For a site under
`/mantis`, the endpoint looks like this.

```text
https://mantis.example.org/mantis/api/rest/plugins/MantisMcp/mcp
```

If URL rewriting is unavailable, include the REST front controller in the path.

```text
https://mantis.example.org/mantis/api/rest/index.php/plugins/MantisMcp/mcp
```

Each user generates a personal token in **My Account → API Tokens**, then supplies
that token through their own MCP client's connection credential settings:

```http
Authorization: Bearer PERSONAL_MANTISBT_API_TOKEN
```

Do not add a user token or shared MCP token to the plugin's server configuration.
The ChatGPT connection configuration is described in [CHATGPT.md](CHATGPT.md).

## 3. Enable writes when needed

The initial installation exposes read tools. To enable issue creation, updates
and notes, add this to the existing PHP block in `config/config_inc.php`:

```php
$g_plugin_MantisMcp_enable_write_tools = ON;
```

The caller's normal MantisBT permissions still apply.

## 4. Verify

Opening the endpoint in a browser is not an MCP test. The endpoint uses
authenticated HTTP POST requests:

- A request without a token receives HTTP **401**, an empty body and a bare
  `WWW-Authenticate: Bearer` challenge.
- Valid token with GET: HTTP **405** and `Allow: POST`.
- Valid token with MCP initialize POST: HTTP **200** with a JSON-RPC response.

Run the read-only `tests/smoke.php` helper as described in the README. Test a second
account separately and check that its visible projects and issues match MantisBT.

If authorization headers are stripped by Apache/FastCGI, restore forwarding in
the same configuration used by the existing REST API. The MCP endpoint follows
the same route and middleware, so a working authenticated REST endpoint is the
appropriate reference.

## Updating from 0.4.0

Version 0.4.1 fixes false failure responses after existing-note uploads and
relationship deletion. On 0.4.0, these writes can already have completed despite
the error. Read the issue and current relationships before retrying. Replace the
plugin with 0.4.1 and restart the PHP handler; no new token or schema change is
required for this patch.

## Updating to 0.5.0

Deploy the replacement plugin directory and follow the tool discovery steps
above to discover mantis_get_attachment_policy.
There are eleven read tools and seven optional writes. Use an accessible issue
to discover the native file-extension policy and separate size limits before
uploading any file type. The improved source-checkout smoke helper validates
capabilities and behavior; a different version label alone is not a failure.

## Updating to 0.6.0

Uploads now inherit the native MantisBT limit instead of a fixed MCP ceiling.
Remove an old explicit `max_upload_bytes` override to inherit it; an existing
positive override remains an intentional cap. Five new session tools support
bounded chunks, status, finalization and cancellation. There are twelve reads
and eleven optional writes. See [chunked uploads](CHUNK-UPLOADS.md) for staging,
permissions, native size checks and restart/multi-worker requirements. Download
limits remain separate. Verify exact bytes on a disposable permitted file before
using the new upload path for real work.

## Updating to 0.7.0

Upload sessions default to a configurable one-day idle timeout. Set
`$g_plugin_MantisMcp_upload_idle_seconds` to a positive number of seconds when
needed. Authenticated MCP interactions reclaim expired staging without cron.
See [session lifecycle](SESSION-LIFECYCLE.md) for deadlines, cleanup and parallel
operations. Existing absolute deadlines remain in effect until a successful
write advances the session.

Downloads have no default MCP total-file cap. Remove an old explicit
`max_download_bytes` override, or set it to `false`, to use that default; a
positive override remains enforced. Chunk size and permissions are unchanged.
The client assembly helper supports streaming JSON Lines with no total cap.
Deploy the replacement directory and restart the PHP handler as above; no new
tool names or token are needed. Verify a large exact download after deployment.

## Updating to 0.7.1

Replace the plugin directory and reload PHP-FPM if the installation uses
OPcache. The existing personal tokens and ChatGPT connection work with this
release. Run the [read-only deployment checks](SMOKE.md) against the public
MCP URL to verify that an unauthenticated client receives an empty denial
through the web server and any reverse proxy.

## Updating to 0.7.2

The plugin's PHP classes now use the `MantisMcp` namespace. If custom PHP code
imports these classes, update its imports when replacing the plugin directory.


## Updating to 0.8.0

The installation includes the server's workflow guides and their supporting
files. Retain `MantisMcp/.htaccess` or equivalent web server access controls
so that the authenticated MCP route is the public entry point. Keep any local
additions to the skills directory when replacing a deployment.

## Updating to 0.8.1

The issue tools now point to guides for writing self-contained issues, resuming assignments
and reviewing completed work for overlooked follow-ups. After installation, call `ai_skills`
with `{}` to see the installed guides.

## Updating to 0.8.2

The server points a fresh conversation to the project resource guide before it starts an
assignment. Put references to the team's existing documentation in the MantisBT project
description. A brief phrase in the project's language can explain what each source covers.
