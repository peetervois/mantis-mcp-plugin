# Updating the bundled Symfony dependencies

A normal Git clone contains both dependencies. Each directory has a
`.gitrepo` file that records the upstream URL, branch and imported commit.

| Directory | Upstream branch | Initial release |
| --- | --- | --- |
| `MantisMcp/lib/yaml` | `5.4` | `v5.4.57` |
| `MantisMcp/lib/deprecation-contracts` | `2.5` | `v2.5.4` |

Run `git subrepo status` in a clean checkout to inspect both dependencies.
Run the command for the dependency you want to update.

```sh
git subrepo pull MantisMcp/lib/yaml
git subrepo pull MantisMcp/lib/deprecation-contracts
```

The plugin uses the private namespace `MantisMcp\Vendor\Yaml` for the YAML
runtime. After a YAML update, review new classes and imports, including those
needed by `SkillCatalog::loadYaml()`. Deprecation Contracts supplies the global
`trigger_deprecation()` function. The release ZIP includes its upstream
`function.php` and MIT license.

Update the relevant version and commit in `MantisMcp/lib/README.md`, then run
the package check and plugin tests.

```sh
python3 -m unittest discover -s tests -p 'test_package.py'
MANTISBT_SOURCE=/path/to/mantisbt composer test
```

[git-subrepo installation](https://github.com/ingydotnet/git-subrepo#installation)
