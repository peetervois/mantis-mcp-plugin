# Connect ChatGPT to MantisBT

Install the server plugin and enable the MantisBT REST API. The plugin exposes
a Streamable HTTP endpoint under the site's REST base URL. [Installation guide](INSTALL.md)

## Set up a remote connection

1. In the intended ChatGPT workspace, choose a custom remote MCP connection
   that supports a personal API key for each user.
2. Enter the HTTPS endpoint for your MantisBT installation. If your web server
   uses the REST front controller directly, use the URL containing `index.php`.
   [Endpoint examples](INSTALL.md#2-connect-to-the-mcp-endpoint)
3. Choose **API key** authentication with the **Bearer** scheme in the
   `Authorization` header.
4. Each user generates a personal token in **My Account → API Tokens** in
   MantisBT and enters it in their own connection's credential field.

Keep site-specific client manifests and branding in private deployment
configuration. Store personal tokens in each user's credential settings.

## Verify the connection

Run `mantis_get_current_user` and check that the returned identity matches the
MantisBT account that issued the token. Run `mantis_list_projects` and compare
the result with the projects visible to that account. To verify access to
specific issues, use the [read-only deployment checks](SMOKE.md).


## Server-supplied workflow guides

Discover `ai_skills` in the authenticated tool list. With empty arguments it
returns the current guide IDs and descriptions. Use an ID from that response
to fetch the guide and its file names. To retrieve a helper, supply the same
ID and its listed relative file name. The server returns the file as data.

To check guide selection, start a fresh conversation and ask the client to
inspect a screenshot attached to an accessible issue note. Look for the
guide read followed by the issue and attachment reads. Model selection
depends on the client and the request.
