# Bundled YAML parser

The plugin reads Agent Skills YAML frontmatter with Symfony YAML 5.4.57
(MIT, commit 73f95622dbbab664af9db510424f267807bd1080). The runtime PHP
classes retain their upstream contents with the namespace changed from
`Symfony\Component\Yaml` to `MantisMcp\Vendor\Yaml` to isolate the
parser from other MantisBT plugins. The deprecation function is from Symfony
Deprecation Contracts 2.5.4 (MIT, commit 605389f2a7e5625f273b53960dc46aeaf9c62918).
Both licenses are included alongside the files. The parser uses PHP's ctype
extension, which is already used by the supported MantisBT installations.

[Symfony YAML](https://github.com/symfony/yaml/tree/v5.4.57) ·
[Deprecation Contracts](https://github.com/symfony/deprecation-contracts/tree/v2.5.4)
