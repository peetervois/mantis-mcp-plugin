# Updating the YAML parser

`MantisMcp/lib/yaml` tracks the `5.4` branch of Symfony YAML using
`git subrepo`. The initial import matches tag `v5.4.57`. The exact upstream
revision is recorded in `MantisMcp/lib/yaml/.gitrepo`. A normal Git clone
already contains the parser.

To update the dependency, run these commands from a clean checkout with
`git subrepo` installed:

```sh
git subrepo status MantisMcp/lib/yaml
git subrepo pull MantisMcp/lib/yaml
```

The plugin uses the private namespace `MantisMcp\Vendor\Yaml` for runtime
classes. Review new classes and imports after a pull, including those needed by
`SkillCatalog::loadYaml()`, and update the revision in `MantisMcp/lib/README.md`.
The package includes the runtime classes and their MIT license. Run the package
check and the plugin tests before merging the update.

```sh
python3 -m unittest discover -s tests -p 'test_package.py'
MANTISBT_SOURCE=/path/to/mantisbt composer test
```

[git-subrepo installation](https://github.com/ingydotnet/git-subrepo#installation)
